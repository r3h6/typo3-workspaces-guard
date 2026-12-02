<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\MergeChunk;
use R3H6\WorkspacesGuard\Domain\Model\MergeChunkKind;
use R3H6\WorkspacesGuard\Domain\Model\MergeResult;

/**
 * Merges the workspace and the live value of a text field token by token.
 * With the original value it is a three-way merge (diff3): changes of one
 * side are taken, changes of both sides to the same part are conflicts.
 * Without the original value every difference is a conflict.
 */
final readonly class TextMerge
{
    public function __construct(
        private TextTokenizer $tokenizer,
        private TokenDiff $tokenDiff,
    ) {}

    public function merge(?string $original, string $workspace, string $live): MergeResult
    {
        $workspaceTokens = $this->tokenizer->tokenize($workspace);
        $liveTokens = $this->tokenizer->tokenize($live);
        if ($original === null) {
            return new MergeResult($this->mergeTwoWay($workspaceTokens, $liveTokens));
        }
        return new MergeResult($this->mergeThreeWay($this->tokenizer->tokenize($original), $workspaceTokens, $liveTokens));
    }

    /**
     * Walks the original tokens; a token kept by both sides at the current
     * position is unchanged, everything up to the next token kept by both
     * sides is a changed region.
     *
     * @param list<string> $original
     * @param list<string> $workspace
     * @param list<string> $live
     * @return list<MergeChunk>
     */
    private function mergeThreeWay(array $original, array $workspace, array $live): array
    {
        $toWorkspace = $this->matchesByOriginalIndex($original, $workspace);
        $toLive = $this->matchesByOriginalIndex($original, $live);
        $chunks = [];
        $o = $w = $l = 0;
        while ($o < count($original) || $w < count($workspace) || $l < count($live)) {
            if (($toWorkspace[$o] ?? null) === $w && ($toLive[$o] ?? null) === $l) {
                $chunks = $this->append($chunks, new MergeChunk(MergeChunkKind::Unchanged, $original[$o], $original[$o], $original[$o]));
                $o++;
                $w++;
                $l++;
                continue;
            }
            $anchor = $o;
            while ($anchor < count($original) && !(isset($toWorkspace[$anchor]) && isset($toLive[$anchor]))) {
                $anchor++;
            }
            $workspaceEnd = $toWorkspace[$anchor] ?? count($workspace);
            $liveEnd = $toLive[$anchor] ?? count($live);
            $chunks = $this->append($chunks, $this->changedRegion(
                implode('', array_slice($original, $o, $anchor - $o)),
                implode('', array_slice($workspace, $w, $workspaceEnd - $w)),
                implode('', array_slice($live, $l, $liveEnd - $l)),
            ));
            $o = $anchor;
            $w = $workspaceEnd;
            $l = $liveEnd;
        }
        return $chunks;
    }

    /**
     * @param list<string> $workspace
     * @param list<string> $live
     * @return list<MergeChunk>
     */
    private function mergeTwoWay(array $workspace, array $live): array
    {
        $chunks = [];
        $w = $l = 0;
        foreach ([...$this->tokenDiff->matches($workspace, $live), [count($workspace), count($live)]] as [$matchW, $matchL]) {
            if ($matchW > $w || $matchL > $l) {
                $chunks[] = new MergeChunk(
                    MergeChunkKind::Conflict,
                    '',
                    implode('', array_slice($workspace, $w, $matchW - $w)),
                    implode('', array_slice($live, $l, $matchL - $l)),
                );
            }
            if ($matchW < count($workspace)) {
                $chunks = $this->append($chunks, new MergeChunk(MergeChunkKind::Unchanged, $workspace[$matchW], $workspace[$matchW], $workspace[$matchW]));
            }
            $w = $matchW + 1;
            $l = $matchL + 1;
        }
        return $chunks;
    }

    private function changedRegion(string $original, string $workspace, string $live): MergeChunk
    {
        $kind = match (true) {
            $workspace === $original && $live === $original => MergeChunkKind::Unchanged,
            $workspace === $original => MergeChunkKind::Live,
            $live === $original => MergeChunkKind::Workspace,
            $workspace === $live => MergeChunkKind::Same,
            default => MergeChunkKind::Conflict,
        };
        return new MergeChunk($kind, $original, $workspace, $live);
    }

    /**
     * Joins a chunk into the previous one of the same kind; conflicts stay
     * separate so each can be decided on its own.
     *
     * @param list<MergeChunk> $chunks
     * @return list<MergeChunk>
     */
    private function append(array $chunks, MergeChunk $chunk): array
    {
        $previous = $chunks === [] ? null : $chunks[array_key_last($chunks)];
        if ($previous === null || $previous->kind !== $chunk->kind || $chunk->isConflict()) {
            $chunks[] = $chunk;
            return $chunks;
        }
        $chunks[array_key_last($chunks)] = new MergeChunk(
            $chunk->kind,
            $previous->original . $chunk->original,
            $previous->workspace . $chunk->workspace,
            $previous->live . $chunk->live,
        );
        return $chunks;
    }

    /**
     * @param list<string> $original
     * @param list<string> $changed
     * @return array<int, int> index in the original => index in the changed tokens
     */
    private function matchesByOriginalIndex(array $original, array $changed): array
    {
        $matches = [];
        foreach ($this->tokenDiff->matches($original, $changed) as [$o, $c]) {
            $matches[$o] = $c;
        }
        return $matches;
    }
}
