# Workspaces Guard

[![TYPO3 V13](https://img.shields.io/badge/TYPO3-13-orange.svg)](https://get.typo3.org/version/13)
[![TYPO3 V14](https://img.shields.io/badge/TYPO3-14-orange.svg)](https://get.typo3.org/version/14)
[![CI](https://github.com/r3h6/typo3-workspaces-guard/actions/workflows/ci.yml/badge.svg)](https://github.com/r3h6/typo3-workspaces-guard/actions/workflows/ci.yml)

When you publish a workspace version in TYPO3, the whole record is copied to
live. Any change made in live after the version was created is lost, even in
fields the workspace never touched. Nobody gets a warning.

This extension stops that:

- It remembers which fields each workspace version changed.
- On publish, fields the workspace did not change keep their live value.
- A version is not published when live changed the same field. You get a
  message instead.
- Editors fix the conflict field by field, then publish again.

## Install

Needs PHP 8.2 to 8.5 and TYPO3 13.4 or 14.3 with the `workspaces` system
extension.

```bash
composer require r3h6/workspaces-guard
vendor/bin/typo3 extension:setup
vendor/bin/typo3 workspace:guard:recompute
```

Run the recompute command right after installing. It reads the record
history of existing workspace versions, and TYPO3 deletes old history after
30 days.

Then add a scheduler task "Execute console commands" for
`workspace:guard:recompute` (hourly is fine). It finds live changes made
without the DataHandler, for example by imports or plain SQL.

## How it works

Publish as usual in **Web > Workspaces**. If a record is blocked, a message
tells you which record and which fields.

![Message after publishing: not everything was published](Documentation/Images/publish-summary.png)

Click **Conflicts** to see all blocked records, then **Resolve**. You can
also open the dialog from the record's context menu or from the button next
to a conflicting field in the record form.

![Resolve dialog with the workspace value, the merge result and the live value](Documentation/Images/resolve-dialog.png)

For each field, choose:

- **Keep workspace:** publish the workspace value.
- **Take live:** use the live value in the workspace version.
- **Use merge result:** combine both changes (text fields).
- **Decide later:** leave the conflict for now.

Taking the live value or the merge result moves the version back to the
editing stage, so it is reviewed again. Images and other inline fields only
offer "Keep workspace" and a link to edit the record.

### Publish anyway

A workspace can turn on **Allow publishing over conflicts** (tab
"Publishing"). Then nothing is blocked: the workspace value wins in
conflicting fields, untouched fields still keep their live value, and each
case is logged as a warning.

## Limitations

- Changes in a workspace made without the DataHandler are not seen. Such
  fields count as unchanged and get the live value on publish.
- Deleting an inline child without saving its parent is not seen as a
  change of the parent.

## Development

```bash
composer check            # style, PHPStan, Rector, Composer, XLIFF, YAML, ESLint
composer fix              # fix what can be fixed automatically
composer test:unit        # unit tests
composer test:functional  # functional tests (SQLite, parallel)
```

- Tests run on TYPO3 14.3. For 13.4:
  `composer update -W --with typo3/cms-core:^13.4`.
- The version number lives in `composer.json` and `ext_emconf.php`. Change
  both.
