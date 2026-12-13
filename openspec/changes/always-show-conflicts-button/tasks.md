# Tasks

## 1. Pill badge with state

- [ ] 1.1 In `BadgeLinkButtonTest`, expect `<span class="badge badge-pill badge-warning">3</span>` for count 3 and add a loop case for count 0 expecting `badge badge-pill badge-default`; verify the unit test fails
- [ ] 1.2 Render the badge classes from the count in `BadgeLinkButton`; verify `.Build/bin/phpunit -c Build/UnitTests.xml` passes

## 2. Button in every workspace

- [ ] 2.1 In `WorkspacesModuleTest`, flip the workspace-2 assertion to expect one conflicts button with the neutral `0` badge, and update the workspace-1 badge assertion to the warning pill; keep the live assertion; verify the functional test fails
- [ ] 2.2 Replace the `count === 0` early return in `AddConflictsButton` with a live check on the backend user's workspace; verify `.Build/bin/phpunit -c Build/FunctionalTests.xml --filter WorkspacesModuleTest` passes and the functional test count is unchanged
- [ ] 2.3 Update README "Resolving conflicts" so the button is described as shown in every workspace with its count; verify the text matches the spec scenarios

## 3. Integration

- [ ] 3.1 Run the full unit and functional suites and `openspec validate always-show-conflicts-button --strict`; verify all pass
- [ ] 3.2 Open Web > Workspaces in a workspace with and without conflicts and in live; verify the grey `0` pill, the warning pill with the count, and no button in live
