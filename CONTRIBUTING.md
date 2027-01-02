# Contributing to refit

Thanks for helping rescue Laravel applications. This document is short on
purpose — the [README](README.md) explains the architecture and design
principles; this covers what a maintainer needs from a pull request.

## Setup

```bash
composer install
vendor/bin/pest          # test suite
vendor/bin/pint --test   # style check
```

Both must be green before a PR is reviewed.

## The conventions that matter

- **Fixture apps are intentionally sloppy.** `tests/Fixtures/Apps/*`
  contains bad code on purpose — it is test input, not source. It is
  excluded from Pint and PSR-4 autoloading. Do not "fix" fixture code;
  add a new fixture app when you need a new slop pattern.
- **Detect aggressively, modify conservatively.** New rules should flag
  confidently at appropriate confidence levels; new fixers must only do
  mechanical, reversible work. Anything judgment-shaped belongs behind
  the `agent` fixer, not in a deterministic fixer.
- **Every step declares its blast radius.** Repair steps list
  `declaredFiles` and `verifyWith`; `PatchValidator` and the verifier
  enforce them. If your fixer writes a file the rule didn't declare,
  add it to the finding's `declared_files` metadata.
- **Artifacts, not memory.** Every stage persists under `.refit/`. New
  stage outputs should be inspectable JSON, not just console text.
- **Noise is a bug.** Every rule ships with an honest confidence level,
  and findings must be actionable in bulk: if a rule fires hundreds of
  times on a well-built app, its heuristics need work — not more
  documentation. Baseline suppression exists for accepted risk, not as
  an excuse for false positives.
- **Batching is for mechanical work only.** A fixer may join
  `FixStage::BATCHABLE_FIXERS` (one shared branch per fixer) only if its
  repairs are deterministic and reversible. Judgment fixers always get
  individual PRs.

## Where contributions land

| What | Where |
|---|---|
| Detection rule | `src/Analysis/Rules/<Category>/` + a rule test |
| Mechanical fixer | `src/Execution/Fixers/` + a fixture exercising it |
| Verification check | `src/Verification/Checks/` + check test |
| Collector | `src/Discovery/Collectors/` + fixture data |
| Tool adapter | `src/Analysis/Adapters/` + contract test with a fake binary |

Findings route to fixers through `metadata['fixer']` — wire your new
rule to your new fixer there. Third-party extensions can also tag
services from their own provider (`refit.rules`, `refit.fixers`,
`refit.checks`, `refit.collectors`) without touching this repo.

## Testing expectations

- Unit tests for rule/fixer logic against fixture apps.
- A real git-loop test (`tests/Feature/GuardedFixLoopTest.php` style)
  if your change touches branching, revert, or patch validation.
- For anything that shells out, test with a fake binary — never a real
  tool dependency.
- `bin/e2e-realapp.sh` runs the full loop against a fresh
  `laravel/laravel` app; run it before submitting changes to the
  discovery, verification, or fix stages. For rule heuristic changes,
  also run the audit against at least one real application and compare
  severity counts before and after — the fixture apps cannot reproduce
  real-world middleware nesting or framework conventions.

## Pull requests

- One logical change per PR, described in terms of *why*.
- Keep commits clean of `.refit/` artifacts and local env files.
- If you add a rule or fixer, update the README's detection table.
