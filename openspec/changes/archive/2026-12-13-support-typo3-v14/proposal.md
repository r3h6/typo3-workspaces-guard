# Proposal

## Why

TYPO3 v14.3 is the current LTS. The extension declares `^13.4` only, so
projects on v14 cannot install it. A trial install against v14.3.13 shows
that the domain already runs there; what breaks are a renamed workspaces
module, one deprecated access check and a few test entry points core
removed. Supporting both LTS versions from one code base now is cheap,
whereas each further v13-only change makes it more expensive.

## What Changes

- Declare support for TYPO3 v13.4 and v14.3 in `composer.json` and
  `ext_emconf.php`.
- Declare the extension version and `providesPackages` in `composer.json`,
  so v14 reads its metadata from there and does not deprecate the
  `ext_emconf.php` that v13 still needs.
- Add the conflicts route to the core workspaces module under its v14
  identifier `workspaces_publish` as well as its v13 identifier
  `workspaces_admin`. The conflicts button, the publish summary and the
  back button work in either version.
- Check record edit access with the core API of the running version, so
  resolving triggers no deprecation on v14.
- Run the tests in CI against v13.4 and v14.3.
- TYPO3 v12 stays unsupported: the extension is built on the TCA Schema
  API (`TcaSchemaFactory`, since 13.2), `#[AsEventListener]`, `IconSize`
  and testing-framework 9, none of which exist for v12. Supporting it
  would take a second TCA access layer.

No behavior changes on v13; nothing is breaking.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

None. The specified behavior is the same on both versions; the change
opts out of specs (`skip_specs: true`).

## Impact

- `composer.json`, `ext_emconf.php`, `.github/workflows/ci.yml`, README.
- `Classes/EventListener/AddConflictsRoute.php` and its users
  (`AddConflictsButton`, `LoadPublishSummary`, `OverviewController`,
  `PublishSummaryController`).
- `Classes/Domain/Service/ConflictResolver.php` (edit access check).
- Tests that use core internals changed in v14:
  `Tests/Functional/Backend/WorkspacesModuleTest.php`,
  `Tests/Functional/Hook/PublishGuardTest.php`,
  `Tests/Functional/Controller/ResolveControllerTest.php`,
  `Tests/Unit/Domain/Service/FieldPreviewTest.php`.
