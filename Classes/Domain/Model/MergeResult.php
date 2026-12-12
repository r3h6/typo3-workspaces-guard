<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * The merge of the workspace and live value of a text or list field, as
 * chunks in value order. The text is the merged value, the non-empty chunk
 * results joined with the separator ("" for text, "," for lists); null
 * while a conflict chunk is undecided.
 */
final readonly class MergeResult
{
    public ?string $text;

    /**
     * @param list<MergeChunk> $chunks
     */
    public function __construct(
        public array $chunks,
        public string $separator = '',
    ) {
        $results = array_map(static fn(MergeChunk $chunk): string => (string)$chunk->result, $chunks);
        $this->text = $this->hasConflicts() ? null : implode($separator, array_filter($results, static fn(string $result): bool => $result !== ''));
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
