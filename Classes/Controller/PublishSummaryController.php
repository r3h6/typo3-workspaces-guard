<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use R3H6\WorkspacesGuard\Domain\Model\PublishOutcome;
use R3H6\WorkspacesGuard\Domain\Model\PublishSummary;
use R3H6\WorkspacesGuard\EventListener\AddConflictsRoute;
use R3H6\WorkspacesGuard\Messaging\PublishOutcomeNotifier;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Returns the summary of the publish outcomes collected in the session since
 * the last call, and clears them; null when there are none.
 */
#[AsController]
final readonly class PublishSummaryController
{
    private const LABELS = 'LLL:EXT:workspaces_guard/Resources/Private/Language/locallang.xlf:';

    public function __construct(private UriBuilder $uriBuilder) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $backendUser = $this->getBackendUser();
        $outcomes = $backendUser->getSessionData(PublishOutcomeNotifier::SESSION_KEY) ?: [];
        if ($outcomes === []) {
            $response = new JsonResponse(null);
            $response->getBody()->write('null');
            return $response;
        }
        $backendUser->setAndSaveSessionData(PublishOutcomeNotifier::SESSION_KEY, null);
        $summary = new PublishSummary(array_map(PublishOutcome::fromArray(...), $outcomes));
        $hasNotPublished = $summary->hasNotPublished();
        return new JsonResponse([
            'severity' => $hasNotPublished ? 'error' : 'warning',
            'title' => $this->label($hasNotPublished ? 'publishSummary.title.notPublished' : 'publishSummary.title.overridden'),
            'message' => $this->message($summary),
            'conflictsUrl' => $hasNotPublished
                ? (string)$this->uriBuilder->buildUriFromRoute(AddConflictsRoute::route(), ['id' => (int)($request->getQueryParams()['id'] ?? 0)])
                : null,
            'conflictsLabel' => $this->label('overview.title'),
        ]);
    }

    private function message(PublishSummary $summary): string
    {
        $sentences = [];
        foreach (array_keys($summary->groups) as $group) {
            $records = array_map($this->record(...), $summary->listed($group));
            if ($summary->unlisted($group) > 0) {
                $records[] = sprintf($this->label('publishSummary.more'), $summary->unlisted($group));
            }
            $workspaces = implode(', ', array_map(static fn(string $workspace): string => '"' . $workspace . '"', $summary->workspaces($group)));
            $sentences[] = sprintf($this->label('publishSummary.' . $group), $workspaces, implode(', ', $records));
        }
        return implode(' ', $sentences);
    }

    private function record(PublishOutcome $outcome): string
    {
        $detail = match (true) {
            $outcome->blockedBy !== '' => sprintf($this->label('publishSummary.dependent'), $outcome->blockedBy),
            $outcome->kind === PublishOutcome::BLOCKED && $outcome->unverifiable => $this->label('publishSummary.unverifiable'),
            default => implode(', ', $outcome->fields),
        };
        return $detail === '' ? sprintf('"%s"', $outcome->record) : sprintf('"%s" (%s)', $outcome->record, $detail);
    }

    private function label(string $key): string
    {
        return $this->getLanguageService()->sL(self::LABELS . $key);
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
