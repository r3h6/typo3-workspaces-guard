<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Whether a user may see a workspace version and its values: access to the
 * version's workspace, select access to the table, access to the record's
 * language and show access to the page the record is on. Records on the
 * root level need a table that ignores the root level restriction, as in
 * DataHandler. Exclude fields need explicit access.
 */
final readonly class VersionReadAccess
{
    public function __construct(private TcaSchemaFactory $tcaSchemaFactory) {}

    /**
     * @param array<string, mixed> $version pid, t3ver_oid, t3ver_wsid and the language field of the version
     */
    public function maySeeVersion(BackendUserAuthentication $user, string $table, array $version): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($user->checkWorkspace((int)$version['t3ver_wsid']) === false || !$user->check('tables_select', $table)) {
            return false;
        }
        $schema = $this->tcaSchemaFactory->get($table);
        if ($schema->isLanguageAware() && !$user->checkLanguageAccess((int)$version[$this->languageField($table)])) {
            return false;
        }
        if ($table !== 'pages' && (int)$version['pid'] === 0) {
            return $schema->getCapability(TcaSchemaCapability::RestrictionRootLevel)->shallIgnoreRootLevelRestriction();
        }
        $pageId = $table === 'pages' ? (int)$version['t3ver_oid'] : (int)$version['pid'];
        $page = BackendUtility::getRecord('pages', $pageId);
        return $page !== null
            && $user->isInWebMount($pageId) !== null
            && $user->doesUserHaveAccess($page, Permission::PAGE_SHOW);
    }

    public function mayReadField(BackendUserAuthentication $user, string $table, string $field): bool
    {
        $schema = $this->tcaSchemaFactory->get($table);
        return !$schema->hasField($field)
            || !$schema->getField($field)->supportsAccessControl()
            || $user->check('non_exclude_fields', $table . ':' . $field);
    }

    /**
     * The fields of a version that maySeeVersion() needs.
     *
     * @return list<string>
     */
    public function fieldsToCheck(string $table): array
    {
        $fields = ['pid', 't3ver_oid', 't3ver_wsid'];
        if ($this->tcaSchemaFactory->get($table)->isLanguageAware()) {
            $fields[] = $this->languageField($table);
        }
        return $fields;
    }

    private function languageField(string $table): string
    {
        return $this->tcaSchemaFactory->get($table)->getCapability(TcaSchemaCapability::Language)->getLanguageField()->getName();
    }
}
