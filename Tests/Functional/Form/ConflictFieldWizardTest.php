<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use TYPO3\CMS\Backend\Form\NodeFactory;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class ConflictFieldWizardTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function wizardMarksConflictingFieldsOnly(): void
    {
        foreach (['tt_content' => ['header', 'bodytext', 'image'], 'pages' => ['title']] as $table => $fields) {
            foreach ($fields as $field) {
                self::assertSame(
                    'workspacesGuardConflict',
                    $GLOBALS['TCA'][$table]['columns'][$field]['config']['fieldWizard']['workspacesGuardConflict']['renderType'] ?? null,
                    $table . '.' . $field . ' has the conflict field wizard'
                );
            }
        }
        self::assertArrayNotHasKey('workspacesGuardConflict', $GLOBALS['TCA']['be_groups']['columns']['title']['config']['fieldWizard'] ?? [], 'be_groups.title has no conflict field wizard');

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        $state = new VersionState(['header' => 'a', 'bodytext' => 'b'], ['header'], false, 1);
        $versionRow = ['uid' => 12, 't3ver_oid' => 10, VersionStateRepository::COLUMN => json_encode($state->toArray())];

        $html = $this->renderWizard('header', $versionRow);
        self::assertStringContainsString('data-workspacesguard-field-control', $html, 'conflicting header shows the field control');
        self::assertStringContainsString('field=header', $html, 'control opens the dialog for header only');
        self::assertStringContainsString('uid=12', $html, 'control opens the dialog for version tt_content:12');
        self::assertSame('', $this->renderWizard('bodytext', $versionRow), 'changed field without conflict shows no control');
        self::assertSame('', $this->renderWizard('header', ['uid' => 10, 't3ver_oid' => 0, VersionStateRepository::COLUMN => null]), 'live row shows no control');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function renderWizard(string $field, array $row): string
    {
        return $this->get(NodeFactory::class)->create([
            'renderType' => 'workspacesGuardConflict',
            'tableName' => 'tt_content',
            'fieldName' => $field,
            'databaseRow' => $row,
        ])->render()['html'];
    }
}
