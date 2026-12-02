<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * The merge of the workspace and live value of a text field, as chunks in
 * text order.
 */
final readonly class MergeResult
{
    /**
     * @param list<MergeChunk> $chunks
     */
    public function __construct(
        public array $chunks,
    ) {}

    public function hasConflicts(): bool
    {
        foreach ($this->chunks as $chunk) {
            if ($chunk->isConflict()) {
                return true;
            }
        }
        return false;
    }
}
