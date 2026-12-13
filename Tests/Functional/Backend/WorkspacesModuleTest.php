<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Functional\Backend;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use R3H6\WorkspacesGuard\Backend\Button\BadgeLinkButton;
use R3H6\WorkspacesGuard\Controller\OverviewController;
use R3H6\WorkspacesGuard\EventListener\AddConflictsRoute;
use TYPO3\CMS\Backend\Module\ModuleRegistry;
use TYPO3\CMS\Backend\Routing\Router;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class WorkspacesModuleTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['r3h6/workspaces-guard'];

    #[Test]
    public function offersTheConflictsOfTheCurrentWorkspaceInTheWorkspacesModule(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Scenario.csv');
        $admin = $this->enterWorkspace(1, 0);
        foreach ([1 => 10, 2 => 11] as $workspace => $uid) {
            $admin->setWorkspace($workspace);
            $this->process($admin, ['tt_content' => [$uid => ['header' => 'WS ' . $workspace]]]);
            $admin->setWorkspace(0);
            $this->process($admin, ['tt_content' => [$uid => ['header' => 'Live ' . $workspace]]]);
        }

        $module = AddConflictsRoute::module();
        $conflictsRoute = AddConflictsRoute::route();
        $route = $this->get(Router::class)->getRoute($conflictsRoute);
        self::assertNotNull($route, 'router has the route ' . $conflictsRoute);
        self::assertSame($module, $route->getOption('module')?->getIdentifier(), 'route ' . $conflictsRoute . ' belongs to the module ' . $module);
        self::assertFalse($this->get(ModuleRegistry::class)->hasModule('web_workspacesguard'), 'module registry has no own conflicts module');

        $this->enterWorkspace(1, 1);
        $request = $this->request($conflictsRoute, ['id' => 1]);
        $body = (string)$this->get(OverviewController::class)->handleRequest($request)->getBody();
        self::assertStringContainsString('data-workspacesguard-resolve="WS 1"', $body, 'conflicts view in workspace 1 lists the version of workspace 1');
        self::assertStringNotContainsString('data-workspacesguard-resolve="WS 2"', $body, 'conflicts view in workspace 1 does not list the version of workspace 2');
        $backUrl = (string)$this->get(UriBuilder::class)->buildUriFromRoute($module, ['id' => 1]);
        self::assertStringContainsString('href="' . htmlspecialchars($backUrl) . '"', $body, 'conflicts view links back to the workspaces module on page 1');

        $this->request($module, ['id' => 1]);
        self::assertTrue($this->loadsPublishSummary(), 'workspaces module in workspace 1 loads the publish summary');
        $buttons = $this->conflictsButtons();
        self::assertCount(1, $buttons, 'workspaces module in workspace 1 shows the conflicts button');
        $conflictsUrl = (string)$this->get(UriBuilder::class)->buildUriFromRoute($conflictsRoute, ['id' => 1]);
        self::assertStringStartsWith('<a href="' . htmlspecialchars($conflictsUrl) . '"', $buttons[0]->render(), 'conflicts button links to the conflicts view on page 1');
        self::assertStringContainsString('<span class="badge badge-pill badge-warning">1</span>', $buttons[0]->render(), 'conflicts button counts the one version of workspace 1 as a warning');

        $this->request($conflictsRoute, ['id' => 1]);
        self::assertSame([], $this->conflictsButtons(), 'conflicts view itself shows no conflicts button');
        self::assertFalse($this->loadsPublishSummary(), 'conflicts view does not load the publish summary');
        $this->request('web_layout', ['id' => 1]);
        self::assertSame([], $this->conflictsButtons(), 'another module shows no conflicts button');
        self::assertFalse($this->loadsPublishSummary(), 'another module does not load the publish summary');
        unset($GLOBALS['TYPO3_REQUEST']);
        self::assertSame([], $this->conflictsButtons(), 'no conflicts button without a request');

        $this->enterWorkspace(1, 0);
        $this->request($module, ['id' => 1]);
        self::assertSame([], $this->conflictsButtons(), 'workspaces module in live shows no conflicts button');
        self::assertFalse($this->loadsPublishSummary(), 'workspaces module in live does not load the publish summary');
        $this->enterWorkspace(1, 0)->workspace = -99;
        $this->request($module, ['id' => 1]);
        self::assertSame([], $this->conflictsButtons(), 'workspaces module without access to live or any workspace (-99) shows no conflicts button');

        $admin = $this->enterWorkspace(1, 2);
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], ['tt_content' => [11 => ['delete' => 1]]], $admin);
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog, 'DataHandler errors deleting tt_content:11 in workspace 2');
        $this->request($module, ['id' => 1]);
        $buttons = $this->conflictsButtons();
        self::assertCount(1, $buttons, 'workspaces module in workspace 2 without conflicts shows the conflicts button');
        self::assertStringContainsString('<span class="badge badge-pill badge-default">0</span>', $buttons[0]->render(), 'conflicts button in workspace 2 without conflicts shows a neutral 0');
    }

    /**
     * Whether building the docheader buttons loads the publish summary module.
     */
    private function loadsPublishSummary(): bool
    {
        $before = $this->publishSummaryInstructions();
        GeneralUtility::makeInstance(ButtonBar::class)->getButtons($GLOBALS['TYPO3_REQUEST'] ?? new ServerRequest());
        return $this->publishSummaryInstructions() > $before;
    }

    private function publishSummaryInstructions(): int
    {
        $instructions = array_filter(
            $this->get(PageRenderer::class)->getJavaScriptRenderer()->toArray(),
            static fn(array $item): bool => $item['payload'] instanceof JavaScriptModuleInstruction
                && $item['payload']->getName() === '@r3h6/workspaces-guard/publish-summary.js'
        );
        return count($instructions);
    }

    /**
     * @return list<BadgeLinkButton>
     */
    private function conflictsButtons(): array
    {
        $found = [];
        $buttons = GeneralUtility::makeInstance(ButtonBar::class)->getButtons($GLOBALS['TYPO3_REQUEST'] ?? new ServerRequest());
        array_walk_recursive(
            $buttons,
            static function (mixed $button) use (&$found): void {
                if ($button instanceof BadgeLinkButton) {
                    $found[] = $button;
                }
            }
        );
        return $found;
    }

    private function enterWorkspace(int $userUid, int $workspace): BackendUserAuthentication
    {
        $user = $this->setUpBackendUser($userUid);
        $user->setWorkspace($workspace);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);
        return $user;
    }

    /**
     * A backend request to a route as the router would match it, set as the global request.
     *
     * @param array<string, mixed> $query
     */
    private function request(string $routeIdentifier, array $query): ServerRequestInterface
    {
        $route = clone $this->get(Router::class)->getRoute($routeIdentifier);
        $route->setOption('_identifier', $routeIdentifier);
        $request = (new ServerRequest('https://localhost/typo3' . $route->getPath(), 'GET'))
            ->withQueryParams($query)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', $route);
        $module = $route->getOption('module');
        if ($module !== null) {
            $request = $request->withAttribute('module', $module);
        }
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;
        return $request;
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function process(BackendUserAuthentication $user, array $data): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, [], $user);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog, 'DataHandler errors');
    }
}
