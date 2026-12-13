# Design

## Context

See proposal.md - Why. The DDEV web container defaults to PHP 8.4, and it
also ships `/usr/bin/php8.5` with intl, pdo_sqlite and zip, so 8.5 can run
without changing the DDEV config. `composer.lock` is not committed. Each run
resolves dependencies for the PHP binary that runs Composer. Both PHPUnit
configs set `failOnDeprecation`, `failOnNotice` and `failOnWarning`, so a
green run on 8.5 proves the code runs there cleanly.

## Goals / Non-Goals

**Goals:**

- Green unit and functional suites on PHP 8.5 with TYPO3 v14.3 and with
  v13.4.
- CI keeps proving PHP 8.5.

**Non-Goals:**

- PHP 8.5-only syntax or features, because 8.2 stays the minimum.
- Changing the DDEV default PHP version.
- Working around deprecations raised inside TYPO3 core or dev tools.

## Decisions

### Run 8.5 through the versioned binary in a worktree

Prefix each command with `php8.5`, for example
`php8.5 $(which composer) update -W` and
`php8.5 .Build/bin/paratest -c Build/FunctionalTests.xml`. Run them in
the worktree `.worktrees/support-php-8-5` for v14.3, and in a throwaway copy
updated with `--with typo3/cms-core:^13.4` for v13.4. This is the same split
as support-typo3-v14.

Alternative considered: switching `.ddev/config.yaml` to 8.5. Rejected,
because it needs a `ddev restart` from the host and changes the
environment for every other branch.

### Only one new CI row

Add `php: '8.5'`, dependencies `highest`, with no Composer options. The
8.2 lowest row and the 8.4 v13 row already cover the version extremes, so
the matrix grows by one job. Do not add an 8.5 + v13 row. The local v13
run on 8.5 is enough to catch a v13-only problem when this change is made.

The static job moves to PHP 8.5 only if `composer check` passes there. The
lint, style and analysis results do not depend on the runtime version,
because Rector and PHPStan target 8.2 through their configs. If a tool
breaks on 8.5, the static job stays on 8.4, and a `TODO.md` entry records
the tool and the error.

### Upstream deprecations go to `TODO.md`

If the 8.5 run fails only on a deprecation raised in `vendor/`, do not
work around it in the extension, and do not ignore it in the PHPUnit
config. Weakening `failOnDeprecation` would hide our own regressions.
Leave the affected CI row out until the issue is fixed upstream, and
record it in `TODO.md`.

## Risks / Trade-offs

- [The 8.5 run finds deprecations in our code that the read-only grep
  missed, such as a null array offset that happens only at runtime] →
  tasks 2.x cover them. Fix each one minimally, with one atomic commit per
  kind of issue.
- [TYPO3 v13.4 is not deprecation-free on 8.5] → keep the v13 CI row on
  8.4, and record the core issue in `TODO.md`.
