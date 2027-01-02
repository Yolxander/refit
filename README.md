# refit

[![CI](https://github.com/Yolxander/refit/actions/workflows/ci.yml/badge.svg)](https://github.com/Yolxander/refit/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/Yolxander/refit)](https://github.com/Yolxander/refit/releases)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A rescue harness for AI-built Laravel applications. `refit` audits an
application for the predictable ways generated code fails, sequences the
repairs into a safe order, applies the mechanical fixes itself, and proves
after every change that the app still works.

It is deliberately **not** a code generator. It is the verification,
triage, and repair layer between a linter and a rewrite.

## Install

```bash
composer require --dev refit/refit
php artisan vendor:publish --tag=refit-config
```

## Usage

The easiest way in is the guided session — it audits once, then lets you
drill into findings, preview and apply repair steps one screen at a time,
run verification, and export the report:

```bash
php artisan refit                        # interactive guided session
```

For scripting and CI, the individual commands do one job each:

```bash
php artisan refit:audit                  # compact findings summary
php artisan refit:audit --format=json    # machine-readable, complete
php artisan refit:audit --save-baseline  # accept current findings; audits then only show new ones
php artisan refit:plan                   # the sequenced repair plan
php artisan refit:fix --dry-run          # preview the first step
php artisan refit:fix --batch --yes      # mechanical fixes, one branch per fixer
php artisan refit:fix --all --yes        # run the guarded queue, one branch per file
php artisan refit:verify                 # re-run the check suite
php artisan refit:verify --save-baseline # record the pre-rescue state
php artisan refit:report --client="Acme" # client-ready markdown
php artisan refit:mcp                    # MCP stdio server for agents
```

Two workflow features matter on large codebases:

- **Baselines.** `refit:audit --save-baseline` accepts everything currently
  reported (PHPStan-style). Future audits only surface *new* findings;
  suppression keys are line-agnostic, so edits that shift positions do not
  resurrect accepted findings. `--no-baseline` shows the full list again.
- **Batching.** `--batch` collapses mechanical repairs (Pint, fillable
  guards, generated policies…) onto one branch per fixer instead of one
  branch per file — hundreds of files become a handful of PRs. Every step
  is still validated, verified, and individually reverted inside the batch;
  judgment repairs (`agent`, `manual`) always stay individual.

Console output is deliberately compact: counts and grouped rules first,
the worst few findings, and a pointer to the wizard or the machine-readable
exports for the rest. When `refit` runs non-interactively (CI, pipes) it
prints the summary and the scriptable commands instead of opening a menu.

Every command accepts `--path=` to point at an application other than the
current one — useful for triaging a project you just inherited.

All stages write artifacts under `.refit/` (`audit.json`, `plan.json`,
`steps/*.json`, `verification.json`), so runs are inspectable, resumable,
and uploadable as CI artifacts.

## What it detects

| Category | Rules |
|---|---|
| Security | missing authorization on mutating routes (middleware/`can:`/`authorize()` aware, group-nesting aware) · mass assignment (`$guarded = []`, `$request->all()`) · raw SQL with interpolation |
| Database | N+1 relationship access in loops · migrations that can't roll back · destructive migration ops |
| Architecture | data-layer logic in Blade · fat controllers · duplicated CRUD surfaces |
| Reliability | synchronous mail/HTTP in controllers · leftover `dd()`/`dump()`/`ray()` |
| Testing | controllers and models no test references |
| Hygiene | routes to missing controllers/methods · unused dependencies (heuristic, low confidence) |

## The guarded fix loop

`refit:fix` treats the plan as a queue, not a script. For every step:

1. **Guard** — refuses a dirty tree (`.refit/` artifacts excluded).
2. **Branch** — `refit/step-N-<slug>`, one step per branch per PR.
3. **Fix** — the fixer that claims the step: `pint`, `rector`,
   `fillable-guard`, `policy-generator`, `composer`, `agent`, or `manual`.
4. **Validate** — the diff may only touch declared files, never
   `protected_paths` (`.env`, `config/`, `database/migrations`), never a
   secret-shaped string.
5. **Verify** — the step's declared checks re-run: tests, Larastan, Pint,
   composer audit, route compilation, migration form.
6. **Commit or revert** — a failed step is reverted, recorded, and the
   queue stops for human review.

Judgment-heavy repairs route to the `agent` fixer, which is off by
default (`refit.agent.enabled`). When enabled it shells to a configured
agent binary; its output still goes through the same validation and
verification — the agent is a fixer, not a trusted party.

## Extending

Tag additional rules, collectors, checks, or fixers from any service
provider:

```php
$this->app->tag([MyCompanyRule::class], 'refit.rules');
$this->app->tag([MyCustomCheck::class], 'refit.checks');
$this->app->tag([MyCodemod::class], 'refit.fixers');
```

Disable rules or rescope severity in `config/refit.php`:

```php
'rules' => [
    'disabled' => ['hygiene.unused-dependency'],
    'severity_overrides' => ['architecture.fat-controller' => 'critical'],
],
```

## Design principles

- **Detect aggressively, modify conservatively.** The audit flags hard;
  fixers only do mechanical work or generate deny-by-default scaffolds.
- **Dependencies, not competitors.** Larastan, Pint, Rector, and
  `composer audit` run under the harness through adapters; the product is
  the workflow around them.
- **Deterministic first.** Every stage works offline without an LLM; the
  agent bridge is an optional extra behind a config flag.
- **Boot-free analysis.** The audit parses source instead of calling
  artisan, because rescued applications frequently cannot boot — which
  is exactly when the audit is needed most.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for setup, the conventions that
matter (fixtures are intentionally sloppy — don't fix them), and where
rules, fixers, and adapters land. Security reports go through
[SECURITY.md](SECURITY.md), not public issues.

## Development

```bash
composer install
vendor/bin/pest
```

Fixtures under `tests/Fixtures/Apps/` are minimal app skeletons each
exhibiting specific slop patterns; rules and fixers are tested against
them end to end.

### Real-app end-to-end validation

`bin/e2e-realapp.sh` creates a fresh `laravel/laravel` application in a
temp dir, installs refit through composer path-repo discovery, injects
slop, and validates the full loop — package discovery, audit, nested
test-suite verification, guarded fix on independent branches, and the
revert path — against real artisan, Pint, and PHPUnit. Requires network
access for `composer create-project`:

```bash
bin/e2e-realapp.sh
```
