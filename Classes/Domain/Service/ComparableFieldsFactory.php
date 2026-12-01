<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\ComparableFields;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;
use TYPO3\CMS\Core\Schema\TcaSchema;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\DataHandling\TableColumnType;

final readonly class ComparableFieldsFactory
{
    /**
     * Bookkeeping fields core writes without TCA ctrl configuration.
     */
    private const SYSTEM_FIELDS = ['uid', 'pid', 'l10n_state'];

    private const FIELD_CAPABILITIES = [
        TcaSchemaCapability::CreatedAt,
        TcaSchemaCapability::UpdatedAt,
        TcaSchemaCapability::SortByField,
        TcaSchemaCapability::EditLock,
    ];

    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
        private ConnectionPool $connectionPool,
    ) {}

    public function forTable(string $table): ComparableFields
    {
        $schema = $this->tcaSchemaFactory->get($table);
        $excluded = $this->excludedFieldNames($schema);
        // TCA fields such as type "none" have no database column.
        $columns = $this->connectionPool->getConnectionForTable($table)->getSchemaInformation()->listTableColumnNames($table);
        $names = [];
        $relations = [];
        foreach ($schema->getFields() as $field) {
            $name = $field->getName();
            if (!in_array($name, $columns, true) || in_array($name, $excluded, true) || str_starts_with($name, 't3ver_') || $this->isKeptFromLiveOnPublish($field)) {
                continue;
            }
            $names[] = $name;
            if ($this->isRelation($field)) {
                $relations[] = $name;
            }
        }
        return new ComparableFields($names, $relations);
    }

    /**
     * @return list<string>
     */
    private function excludedFieldNames(TcaSchema $schema): array
    {
        $excluded = self::SYSTEM_FIELDS;
        foreach (self::FIELD_CAPABILITIES as $capability) {
            if ($schema->hasCapability($capability)) {
                $excluded[] = $schema->getCapability($capability)->getFieldName();
            }
        }
        if ($schema->isLanguageAware()) {
            $language = $schema->getCapability(TcaSchemaCapability::Language);
            $excluded[] = $language->getTranslationOriginPointerField()->getName();
            if ($language->hasTranslationSourceField()) {
                $excluded[] = $language->getTranslationSourceField()->getName();
            }
            if ($language->hasDiffSourceField()) {
                $excluded[] = $language->getDiffSourceField()->getName();
            }
        }
        return $excluded;
    }

    /**
     * Mirrors the fields ext:workspaces keeps from live when publishing.
     */
    private function isKeptFromLiveOnPublish(FieldTypeInterface $field): bool
    {
        if ($field->isType(TableColumnType::UUID)) {
            return true;
        }
        if (!$field->isType(TableColumnType::INPUT, TableColumnType::EMAIL)) {
            return false;
        }
        $eval = GeneralUtility::trimExplode(',', $field->getConfiguration()['eval'] ?? '', true);
        return in_array('unique', $eval, true) || in_array('uniqueInPid', $eval, true);
    }

    private function isRelation(FieldTypeInterface $field): bool
    {
        return $field->isType(TableColumnType::INLINE, TableColumnType::FILE)
            || isset($field->getConfiguration()['MM']);
    }
}
