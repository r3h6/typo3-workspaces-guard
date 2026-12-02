<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * The merge of the workspace and live value of a text field, as chunks in
 * text order. The text is the merged text; null while a conflict chunk is
 * undecided.
 */
final readonly class MergeResult
{
    public ?string $text;

    /**
     * @param list<MergeChunk> $chunks
     */
    public function __construct(
        public array $chunks,
    ) {
        $this->text = $this->hasConflicts() ? null : implode('', array_map(static fn(MergeChunk $chunk): string => (string)$chunk->result, $chunks));
    }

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
