# Changelog

All notable changes to refit are documented here. The format is based
on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/).

## [v1.2.0] — 2027-01-01

### Added

- Baseline suppression: `refit:audit --save-baseline` accepts current
  findings; audits then surface only new ones. Line-agnostic keys survive
  edits that shift positions. `--no-baseline` and `baseline.enabled` opt out.
- Batch mode: `refit:fix --batch` and the wizard's "Apply mechanical fixes"
  run mechanical repairs on one shared branch per fixer instead of one
  branch per file — every step still validated, verified, and individually
  reverted inside the batch.
- Routes inherit middleware from enclosing `Route::middleware(...)->group()`
  blocks, including nested groups.

### Changed

- `security.missing-policy` is now authorization-aware: routes behind `can:`
  middleware or `authorize()` calls are suppressed as before, routes behind
  authentication but without object-level checks are downgraded to medium /
  low-confidence IDOR-risk findings, and only fully unprotected mutations
  stay high. On a real 730-route application this reduced high-severity
  findings from 390 to 48.

## [v1.1.0] — 2027-01-01

### Added

- Interactive guided session: `php artisan refit` audits once, then
  walks findings, repair steps (preview/apply/skip), verification, and
  report export one screen at a time. Laravel Prompts UI with a Symfony
  console fallback and a non-interactive summary mode for pipes/CI.
- Compact console output: severity counts, findings grouped by rule,
  worst-first capped list. `refit:plan` no longer reprints the audit.

### Fixed

- Piped stdin (CI) no longer spins the wizard menu on EOF.

## [v1.0.0] — 2026-12-31

### Added

- Analysis adapters: `PintAdapter` and `LarastanAdapter` ingest the
  project's own tools as findings — dependencies, not competitors.
- Baseline-aware `TestSuiteCheck`: a suite failing at its recorded
  baseline level no longer blocks repairs; only regressions do.
- Real git guarded-loop regression tests and MCP server end-to-end tests.
- `bin/e2e-realapp.sh`: full-loop validation against a real
  `laravel/laravel` application.

### Fixed

- Revert scope now covers files written outside the declared scope;
  `git restore` no longer aborts on untracked pathspecs.
- `.refit/` artifacts excluded from the dirty-tree guard.
- Laravel 13 support: `#[Fillable]`/`#[Hidden]` attributes, method-based
  `casts()`, widened illuminate/symfony/testbench constraints.
- `SESSION_DRIVER`-style `.env` leakage into nested test runs: checks
  now scrub the variables `phpunit.xml` declares.
- Provider packages (composer auto-discovery) no longer flagged unused.
- `ProcessAgent` reads real changes from git; configurable timeout.

## [v0.1.0] — 2026-12-30

### Added

- Initial release: boot-free inventory (10 collectors), 12 analysis
  rules across security/database/architecture/reliability/testing/
  hygiene, prioritized repair planning, the guarded fix loop (one step
  per branch/PR), custom codemods (`fillable-guard`, `policy-generator`),
  optional agent fixer, MCP stdio server, and console/JSON/Markdown/
  SARIF reporters.

[v1.2.0]: https://github.com/Yolxander/refit/releases/tag/v1.2.0
[v1.1.0]: https://github.com/Yolxander/refit/releases/tag/v1.1.0
[v1.0.0]: https://github.com/Yolxander/refit/releases/tag/v1.0.0
[v0.1.0]: https://github.com/Yolxander/refit/releases/tag/v0.1.0
