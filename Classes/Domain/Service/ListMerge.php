<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\MergeChunk;
use R3H6\WorkspacesGuard\Domain\Model\MergeChunkKind;
use R3H6\WorkspacesGuard\Domain\Model\MergeResult;

/**
 * Merges the workspace and the live value of a list field (uids or item
 * values, comma-separated) item by item. With the original list an item one
 * side added or removed is taken over; without it every item in only one
 * side is a conflict. One chunk per item: live's items in live's order,
 * then the other workspace items in workspace order, then the items both
 * sides removed. A side without the item has an empty text.
 */
final readonly class ListMerge
{
    public const SEPARATOR = ',';

    public function merge(?string $original, string $workspace, string $live): MergeResult
    {
        $originalItems = $original === null ? null : self::items($original);
        $workspaceItems = self::items($workspace);
        $liveItems = self::items($live);
        $items = array_values(array_unique([...$liveItems, ...$workspaceItems, ...($originalItems ?? [])]));
        $chunks = array_map(
            fn(string $item): MergeChunk => $this->chunk($item, $originalItems, in_array($item, $workspaceItems, true), in_array($item, $liveItems, true)),
            $items
        );
        return new MergeResult($chunks, self::SEPARATOR);
    }

    /**
     * @param list<string>|null $originalItems
     */
    private function chunk(string $item, ?array $originalItems, bool $inWorkspace, bool $inLive): MergeChunk
    {
        $workspace = $inWorkspace ? $item : '';
        $live = $inLive ? $item : '';
        if ($originalItems === null) {
            return new MergeChunk($inWorkspace && $inLive ? MergeChunkKind::Unchanged : MergeChunkKind::Conflict, $inWorkspace && $inLive ? $item : '', $workspace, $live);
        }
        $inOriginal = in_array($item, $originalItems, true);
        $kind = match (true) {
            $inWorkspace === $inOriginal && $inLive === $inOriginal => MergeChunkKind::Unchanged,
            $inWorkspace === $inOriginal => MergeChunkKind::Live,
            $inLive === $inOriginal => MergeChunkKind::Workspace,
            default => MergeChunkKind::Same,
        };
        return new MergeChunk($kind, $inOriginal ? $item : '', $workspace, $live);
    }

    /**
     * @return list<string>
     */
    private static function items(string $list): array
    {
        return array_values(array_filter(explode(self::SEPARATOR, $list), static fn(string $item): bool => $item !== ''));
    }
}
