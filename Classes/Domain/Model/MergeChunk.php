<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * A part of a merged text with the text of each side. The result is the
 * merged text of the part; null for a conflict the user has to decide.
 */
final readonly class MergeChunk
{
    public ?string $result;

    public function __construct(
        public MergeChunkKind $kind,
        public string $original,
        public string $workspace,
        public string $live,
    ) {
        $this->result = match ($kind) {
            MergeChunkKind::Unchanged => $original,
            MergeChunkKind::Workspace => $workspace,
            MergeChunkKind::Live, MergeChunkKind::Same => $live,
            MergeChunkKind::Conflict => null,
        };
    }

    public function isConflict(): bool
    {
        return $this->kind === MergeChunkKind::Conflict;
    }

    public function isWorkspaceChanged(): bool
    {
        return in_array($this->kind, [MergeChunkKind::Workspace, MergeChunkKind::Same, MergeChunkKind::Conflict], true);
    }

    public function isLiveChanged(): bool
    {
        return in_array($this->kind, [MergeChunkKind::Live, MergeChunkKind::Same, MergeChunkKind::Conflict], true);
    }
}
