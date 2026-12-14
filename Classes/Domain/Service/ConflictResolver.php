<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\AccessProblem;
use R3H6\WorkspacesGuard\Domain\Model\FieldDecision;
use R3H6\WorkspacesGuard\Domain\Model\FieldKind;
use R3H6\WorkspacesGuard\Domain\Model\MergeResult;
use R3H6\WorkspacesGuard\Domain\Model\Resolution;
use R3H6\WorkspacesGuard\Domain\Model\ResolvableField;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\RecordValues;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\Field\RelationalFieldTypeInterface;
use TYPO3\CMS\Core\Schema\Field\TextFieldType;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Resolves conflicts of a version field by field. Content changes are saved
 * as a regular edit in the workspace (history, permissions, stage reset);
 * afterwards every resolved field is rebased on the current live value. A
 * decision made on a live value that has changed since is rejected.
 */
final readonly class ConflictResolver
{
    private const MULTIPLE_SELECT_RENDER_TYPES = ['selectMultipleSideBySide', 'selectCheckBox', 'selectTree'];

    public function __construct(
        private VersionStateService $versionStateService,
        private ComparableFieldsFactory $comparableFieldsFactory,
        private RecordValues $recordValues,
        private TcaSchemaFactory $tcaSchemaFactory,
        private TextMerge $textMerge,
        private ListMerge $listMerge,
    ) {}

    /**
     * The fields the user has to decide: the conflicting fields, or every
     * field that differs from live if the changes of the version are unknown.
     *
     * @return list<string>
     */
    public function fieldsToResolve(string $table, int $versionUid): array
    {
        $state = $this->versionStateService->recompute($table, $versionUid);
        if ($state === null || !$state->unverifiable) {
            return $state->conflicts ?? [];
        }
        $fields = $this->comparableFieldsFactory->forTable($table);
        $versionValues = $this->recordValues->of($table, $versionUid, $fields);
        $liveValues = $this->recordValues->of($table, $this->liveUid($table, $versionUid), $fields);
        return array_keys(array_diff_assoc(array_map(serialize(...), $versionValues), array_map(serialize(...), $liveValues)));
    }

    /**
     * @return list<ResolvableField>
     */
    public function resolvableFields(string $table, int $versionUid): array
    {
        $fieldNames = $this->fieldsToResolve($table, $versionUid);
        $fields = $this->comparableFieldsFactory->forTable($table);
        $versionValues = $this->recordValues->of($table, $versionUid, $fields);
        $liveValues = $this->recordValues->of($table, $this->liveUid($table, $versionUid), $fields);
        $changed = $this->versionStateService->recompute($table, $versionUid)?->changed;
        $schema = $this->recordTypeSchema($table, $versionUid);
        return array_map(
            function (string $field) use ($table, $changed, $fields, $liveValues, $versionValues, $schema): ResolvableField {
                $originalKnown = $changed !== null && array_key_exists($field, $changed);
                $original = $changed[$field] ?? null;
                if ($changed !== null && !$originalKnown && $fields->isRelation($field)) {
                    // The workspace did not change the relation field, so its value is the original
                    $originalKnown = true;
                    $original = $versionValues[$field];
                }
                $kind = $this->fieldKind($table, $schema, $field);
                return new ResolvableField(
                    $field,
                    $originalKnown,
                    $original,
                    $liveValues[$field],
                    $versionValues[$field],
                    $this->isInlineField($table, $field),
                    $this->merge($kind, $originalKnown ? (string)$original : null, $versionValues[$field], $liveValues[$field]),
                    $kind,
                );
            },
            $fieldNames
        );
    }

    /**
     * The schema of the version's record type, which carries the
     * columnsOverrides of the type, resolved as FormEngine does; the main
     * schema for tables without types.
     */
    private function recordTypeSchema(string $table, int $versionUid): TcaSchema
    {
        $schema = $this->tcaSchemaFactory->get($table);
        $version = BackendUtility::getRecord($table, $versionUid, '*', '', false) ?? [];
        $type = BackendUtility::getTCAtypeValue($table, $version);
        return $schema->hasSubSchema($type) ? $schema->getSubSchema($type) : $schema;
    }

    /**
     * The kind of a field as the record type configures it. A relation
     * that holds one item (maxitems 1, oneToOne or manyToOne) is a value.
     */
    private function fieldKind(string $table, TcaSchema $schema, string $field): FieldKind
    {
        $fieldType = $schema->hasField($field) ? $schema->getField($field) : $this->tcaSchemaFactory->get($table)->getField($field);
        $config = $fieldType->getConfiguration();
        $holdsOneItem = (int)($config['maxitems'] ?? 0) === 1
            || ($fieldType instanceof RelationalFieldTypeInterface && $fieldType->getRelationshipType()->hasOne());
        $isMultipleSelect = $fieldType->isType(TableColumnType::SELECT)
            && ((int)($config['maxitems'] ?? 1) > 1 || in_array($config['renderType'] ?? '', self::MULTIPLE_SELECT_RENDER_TYPES, true));
        $isList = !$holdsOneItem && ($fieldType->isType(TableColumnType::CATEGORY, TableColumnType::GROUP) || $isMultipleSelect);
        return match (true) {
            $fieldType instanceof TextFieldType && $fieldType->isRichText() => FieldKind::RichText,
            $fieldType->isType(TableColumnType::TEXT) => FieldKind::MultiLineText,
            $fieldType->isType(TableColumnType::INPUT) => FieldKind::SingleLineText,
            $fieldType->isType(TableColumnType::INLINE, TableColumnType::FILE) => FieldKind::Child,
            $isList => FieldKind::List,
            default => FieldKind::Value,
        };
    }

    /**
     * Text and list fields are merged; a NULL original value counts as
     * empty, an unknown one makes the merge two-way. Text that is not valid
     * UTF-8 is not merged, as the merge view cannot encode it.
     */
    private function merge(FieldKind $kind, ?string $original, ?string $workspace, ?string $live): ?MergeResult
    {
        if ($kind === FieldKind::List) {
            return $this->listMerge->merge($original, (string)$workspace, (string)$live);
        }
        if (!$kind->isText() || $workspace === null || $live === null) {
            return null;
        }
        if (!mb_check_encoding([$original ?? '', $workspace, $live], 'UTF-8')) {
            return null;
        }
        return $this->textMerge->merge($original, $workspace, $live);
    }

    /**
     * Resolving needs the version's workspace as current workspace and edit
     * access to the record. An unverifiable version needs a decision for
     * every differing field, so access to all of them; null means the user
     * may resolve.
     */
    public function accessProblem(string $table, int $versionUid, BackendUserAuthentication $user): ?AccessProblem
    {
        $version = BackendUtility::getRecord($table, $versionUid, '*', '', false);
        if ($version === null || $user->workspace !== (int)$version['t3ver_wsid']) {
            return AccessProblem::OtherWorkspace;
        }
        $mayEdit = $user->check('tables_modify', $table)
            && $this->mayEditRecord($table, $version, $user)
            && $this->mayEditOnPage($table, $version, $user);
        if (!$mayEdit) {
            return AccessProblem::NoEditAccess;
        }
        if ($this->versionStateService->recompute($table, $versionUid)?->unverifiable) {
            foreach ($this->fieldsToResolve($table, $versionUid) as $field) {
                if (!$this->mayEditField($table, $field, $user)) {
                    return AccessProblem::NoFieldAccess;
                }
            }
        }
        return null;
    }

    /**
     * Edit permission on the record's page; on the root level the table must
     * ignore the root level restriction, as in DataHandler.
     *
     * @param array<string, mixed> $version
     */
    private function mayEditOnPage(string $table, array $version, BackendUserAuthentication $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($table !== 'pages' && (int)$version['pid'] === 0) {
            return $this->tcaSchemaFactory->get($table)->getCapability(TcaSchemaCapability::RestrictionRootLevel)->shallIgnoreRootLevelRestriction();
        }
        $page = $table === 'pages' ? $version : BackendUtility::getRecord('pages', (int)$version['pid']);
        $permission = $table === 'pages' ? Permission::PAGE_EDIT : Permission::CONTENT_EDIT;
        return $page !== null
            && $user->isInWebMount($page) !== null
            && ($user->calcPerms($page) & $permission) === $permission;
    }

    /**
     * @param list<FieldDecision> $decisions
     */
    public function resolve(string $table, int $versionUid, array $decisions, BackendUserAuthentication $user): ?VersionState
    {
        $accessProblem = $this->accessProblem($table, $versionUid, $user);
        if ($accessProblem !== null) {
            throw new AccessDeniedException($accessProblem, sprintf('User %d cannot resolve %s:%d', (int)$user->getUserId(), $table, $versionUid));
        }
        foreach ($decisions as $decision) {
            if (!$this->mayEditField($table, $decision->field, $user)) {
                throw new AccessDeniedException(AccessProblem::NoFieldAccess, sprintf('User %d cannot edit field %s.%s', (int)$user->getUserId(), $table, $decision->field));
            }
        }
        $liveUid = $this->liveUid($table, $versionUid);
        $fields = $this->comparableFieldsFactory->forTable($table);
        $liveValues = $this->recordValues->of($table, $liveUid, $fields);
        if ($this->versionStateService->recompute($table, $versionUid)?->unverifiable) {
            $undecided = array_diff($this->fieldsToResolve($table, $versionUid), array_map(static fn(FieldDecision $decision): string => $decision->field, $decisions));
            if ($undecided !== []) {
                throw new \InvalidArgumentException(sprintf('Unverifiable version %s:%d needs a decision for %s', $table, $versionUid, implode(', ', $undecided)), 1764500008);
            }
        }

        $data = [];
        foreach ($decisions as $decision) {
            if (!in_array($decision->field, $fields->names(), true)) {
                throw new \InvalidArgumentException(sprintf('Field %s.%s cannot be resolved', $table, $decision->field), 1764500004);
            }
            if ($decision->resolution !== Resolution::KeepWorkspace && $this->isInlineField($table, $decision->field)) {
                throw new \InvalidArgumentException(sprintf('Inline field %s.%s can only keep the workspace value', $table, $decision->field), 1764500005);
            }
            if ($decision->liveFingerprint !== null && $decision->liveFingerprint !== ResolvableField::fingerprint($liveValues[$decision->field])) {
                throw new LiveChangedException(sprintf('The live value of %s.%s changed while deciding; decide the field again', $table, $decision->field), 1764500010);
            }
            $value = match ($decision->resolution) {
                Resolution::TakeLive => $liveValues[$decision->field],
                Resolution::Merge => $decision->mergedValue,
                Resolution::KeepWorkspace => null,
            };
            if ($decision->resolution !== Resolution::KeepWorkspace) {
                $data[$decision->field] = $value;
            }
        }
        if ($data !== []) {
            $this->saveInWorkspace($table, $versionUid, $data, $user);
        }

        $originals = [];
        foreach ($decisions as $decision) {
            $originals[$decision->field] = $liveValues[$decision->field];
        }
        return $this->versionStateService->rebase($table, $versionUid, $originals);
    }

    /**
     * @param array<string, string|null> $data NULL for a nullable field whose live value is NULL
     */
    private function saveInWorkspace(string $table, int $versionUid, array $data, BackendUserAuthentication $user): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([$table => [$versionUid => $data]], [], $user);
        $dataHandler->process_datamap();
        if ($dataHandler->errorLog !== []) {
            throw new \RuntimeException(implode(PHP_EOL, $dataHandler->errorLog), 1764500006);
        }
    }

    /**
     * Record level edit access (language, edit lock, field values), through
     * the API of the running TYPO3 version.
     *
     * @param array<string, mixed> $record
     */
    private function mayEditRecord(string $table, array $record, BackendUserAuthentication $user): bool
    {
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            return $user->checkRecordEditAccess($table, $record)->isAllowed;
        }
        return $user->recordEditAccessInternals($table, $record);
    }

    /**
     * "Keep workspace" writes no content, so DataHandler does not check the
     * field access; check it here for every decided field.
     */
    private function mayEditField(string $table, string $field, BackendUserAuthentication $user): bool
    {
        $schema = $this->tcaSchemaFactory->get($table);
        return !$schema->hasField($field)
            || !$schema->getField($field)->supportsAccessControl()
            || $user->check('non_exclude_fields', $table . ':' . $field);
    }

    private function isInlineField(string $table, string $field): bool
    {
        return $this->tcaSchemaFactory->get($table)->getField($field)->isType(TableColumnType::INLINE, TableColumnType::FILE);
    }

    private function liveUid(string $table, int $versionUid): int
    {
        $liveUid = (int)(BackendUtility::getRecord($table, $versionUid, 't3ver_oid', '', false)['t3ver_oid'] ?? 0);
        if ($liveUid === 0) {
            throw new \InvalidArgumentException(sprintf('Record %s:%d is no version of an existing record', $table, $versionUid), 1764500007);
        }
        return $liveUid;
    }
}
