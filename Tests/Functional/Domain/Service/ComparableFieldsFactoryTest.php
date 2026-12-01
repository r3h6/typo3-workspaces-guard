<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Domain\Service;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Service\ComparableFieldsFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ComparableFieldsFactoryTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function selectsComparableFieldsFromCoreTca(): void
    {
        $factory = $this->get(ComparableFieldsFactory::class);
        $cases = [
            'tt_content' => [
                'compared' => ['header', 'bodytext', 'hidden', 'starttime', 'fe_group', 'pages', 'records'],
                'relations' => ['image', 'assets', 'media', 'categories'],
                'excluded' => ['uid', 'pid', 'sorting', 'tstamp', 'crdate', 'editlock', 'l18n_parent', 'l10n_source', 'l18n_diffsource', 'l10n_state', 't3ver_oid', 't3ver_wsid', 't3ver_state', 't3ver_stage', 'tx_workspacesguard_state'],
            ],
            'pages' => [
                'compared' => ['title', 'slug', 'nav_title', 'hidden'],
                'relations' => ['media', 'categories'],
                'excluded' => ['uid', 'pid', 'sorting', 'tstamp', 'crdate', 'editlock', 'l10n_parent', 'l10n_source', 'l10n_diffsource', 't3ver_oid'],
            ],
            'sys_file_metadata' => [
                'compared' => ['title', 'alternative'],
                'relations' => [],
                'excluded' => ['fileinfo'],
            ],
        ];

        foreach ($cases as $table => $expected) {
            $fields = $factory->forTable($table);
            foreach ($expected['compared'] as $field) {
                self::assertContains($field, $fields->names(), $table . '.' . $field . ' is compared');
                self::assertFalse($fields->isRelation($field), $table . '.' . $field . ' is no relation');
            }
            foreach ($expected['relations'] as $field) {
                self::assertContains($field, $fields->names(), $table . '.' . $field . ' is compared');
                self::assertTrue($fields->isRelation($field), $table . '.' . $field . ' is a relation');
            }
            foreach ($expected['excluded'] as $field) {
                self::assertNotContains($field, $fields->names(), $table . '.' . $field . ' is excluded');
            }
        }

        // Fields core keeps from live on publish; TCA is changed last.
        $GLOBALS['TCA']['tt_content']['columns']['header']['config']['eval'] = 'trim,unique';
        $GLOBALS['TCA']['tt_content']['columns']['subheader']['config'] = ['type' => 'uuid'];
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $names = $factory->forTable('tt_content')->names();

        self::assertNotContains('header', $names, 'unique input field is excluded');
        self::assertNotContains('subheader', $names, 'uuid field is excluded');
    }
}
