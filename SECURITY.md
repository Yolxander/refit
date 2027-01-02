# Security Policy

## Supported versions

| Version | Supported |
|---|---|
| 1.x (latest) | yes |
| < 1.0 | no |

## Reporting a vulnerability

Please do **not** open a public issue. Report privately via
[GitHub Security Advisories](https://github.com/Yolxander/refit/security/advisories/new)
or by emailing the maintainer listed in `composer.json`.

Include: the refit version, Laravel/PHP versions, and enough detail to
reproduce. You will get an acknowledgement within a few days.

## Scope notes

refit executes external binaries (Pint, Larastan, git, an optional agent
CLI) inside the target project and shells out deliberately — that is
the product. In-scope reports are issues where refit *itself* creates
risk, e.g.: the patch validator letting a fixer escape `protected_paths`,
the guardrail on `declaredFiles` being bypassable, prompt-injection paths
that turn the agent fixer into an unsandboxed writer, or artifact files
leaking secrets into reports.
