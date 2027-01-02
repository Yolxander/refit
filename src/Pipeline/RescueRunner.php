<?php

namespace Refit\Pipeline;

use Illuminate\Support\Collection;
use Refit\Ai\AgentBridge;
use Refit\Ai\NullAgent;
use Refit\Ai\ProcessAgent;
use Refit\Ai\PromptBuilder;
use Refit\Analysis\RuleRegistry;
use Refit\Discovery\InventoryBuilder;
use Refit\Domain\AuditResult;
use Refit\Execution\FixContext;
use Refit\Execution\FixerManager;
use Refit\Planning\Planner;
use Refit\Planning\ValueObjects\RepairPlan;
use Refit\Planning\ValueObjects\RepairStep;
use Refit\Reporting\ConsoleReporter;
use Refit\Reporting\JsonReporter;
use Refit\Reporting\MarkdownReporter;
use Refit\Reporting\ReportManager;
use Refit\Reporting\SarifReporter;
use Refit\Support\ArtifactStore;
use Refit\Support\ProcessRunner;
use Refit\Verification\CheckRegistry;
use Refit\Verification\VerificationResult;
use Refit\Verification\Verifier;

/**
 * The pipeline facade: audit → plan → fix → verify. Each stage reads
 * artifacts from the previous stage and writes its own under .refit/.
 */
final class RescueRunner
{
    private function __construct(
        public readonly string $appPath,
        public readonly array $config,
        private readonly AuditStage $auditStage,
        private readonly PlanStage $planStage,
        private readonly FixStage $fixStage,
        private readonly VerifyStage $verifyStage,
        private readonly ReportManager $reports,
        private readonly ArtifactStore $artifacts,
        private readonly ?AgentBridge $agent,
    ) {}

    public static function make(
        string $appPath,
        array $config,
        array $collectors,
        array $rules,
        array $checks,
        array $fixers,
    ): self {
        $agent = match ($config['agent']['driver'] ?? 'null') {
            'process' => new ProcessAgent($config['agent']['binary'] ?? 'claude', new PromptBuilder),
            default => new NullAgent,
        };

        return new self(
            appPath: $appPath,
            config: $config,
            auditStage: new AuditStage(new InventoryBuilder($collectors), new RuleRegistry($rules)),
            planStage: new PlanStage(new Planner),
            fixStage: new FixStage(new FixerManager($fixers), new Verifier(new CheckRegistry($checks))),
            verifyStage: new VerifyStage(new Verifier(new CheckRegistry($checks))),
            reports: new ReportManager([
                new ConsoleReporter, new JsonReporter, new SarifReporter, new MarkdownReporter($config),
            ], $config),
            artifacts: ArtifactStore::for($appPath, $config),
            agent: $agent,
        );
    }

    public function audit(): AuditResult
    {
        return $this->auditStage->run($this->appPath, $this->config, $this->artifacts);
    }

    public function plan(?AuditResult $audit = null): RepairPlan
    {
        return $this->planStage->run($audit ?? $this->audit(), $this->config, $this->artifacts);
    }

    /**
     * Run one repair step through the guarded loop.
     */
    public function fix(
        RepairStep $step,
        Collection $findings,
        bool $dryRun = false,
        bool $noGit = false,
        bool $allowDirty = false,
    ): StepOutcome {
        $context = new FixContext(
            appPath: $this->appPath,
            config: $this->config,
            dryRun: $dryRun,
            process: new ProcessRunner,
            findings: $findings,
            agent: $this->agent,
        );

        return $this->fixStage->runStep(
            $step, $this->appPath, $this->config, $context,
            $this->artifacts, $noGit, $allowDirty,
        );
    }

    /**
     * Apply several steps of one mechanical fixer on a shared branch.
     *
     * @param  array<int, RepairStep>  $steps
     * @return array<int, StepOutcome>
     */
    public function fixBatch(array $steps, string $fixer, Collection $findings, bool $allowDirty = false): array
    {
        $context = new FixContext(
            appPath: $this->appPath,
            config: $this->config,
            dryRun: false,
            process: new ProcessRunner,
            findings: $findings,
            agent: $this->agent,
        );

        return $this->fixStage->runBatch(
            $steps, $fixer, $this->appPath, $this->config, $context,
            $this->artifacts, $allowDirty,
        );
    }

    public function verify(?array $only = null, bool $saveBaseline = false): VerificationResult
    {
        return $this->verifyStage->run($this->appPath, $this->config, $only, $this->artifacts, $saveBaseline);
    }

    public function report(AuditResult $result, string $format, ?RepairPlan $plan = null): string
    {
        return $this->reports->render($result, $format, $plan);
    }

    public function artifacts(): ArtifactStore
    {
        return $this->artifacts;
    }
}
