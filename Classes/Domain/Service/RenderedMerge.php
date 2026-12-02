<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\MergeChunk;
use R3H6\WorkspacesGuard\Domain\Model\MergeResult;
use TYPO3\CMS\Core\Html\SanitizerBuilderFactory;

/**
 * Builds the HTML of a merged rich-text field to render: each side and the
 * result as a whole, with the text a side changed in <mark>. Only text
 * tokens are marked, never a tag or a token with "<" or ">", so the markup
 * keeps its structure.
 */
final readonly class RenderedMerge
{
    /**
     * Stands in for an undecided conflict chunk in the rendered result.
     */
    public const PLACEHOLDER = '<span class="workspacesguard-placeholder">?</span>';

    private const SANITIZER_PRESET = 'default';

    public function __construct(
        private TextTokenizer $tokenizer,
        private SanitizerBuilderFactory $sanitizerBuilderFactory,
    ) {}

    public function workspace(MergeResult $merge): string
    {
        return implode('', array_map(fn(MergeChunk $chunk): string => $this->marked($chunk->workspace, $chunk->isWorkspaceChanged()), $merge->chunks));
    }

    public function live(MergeResult $merge): string
    {
        return implode('', array_map(fn(MergeChunk $chunk): string => $this->marked($chunk->live, $chunk->isLiveChanged()), $merge->chunks));
    }

    /**
     * The merge result with a placeholder for each conflict chunk.
     */
    public function result(MergeResult $merge): string
    {
        return implode('', array_column($this->chunks($merge), 'result'));
    }

    /**
     * The marked HTML of each chunk's result, a placeholder for a conflict
     * chunk, which comes with the marked HTML of both sides to fill in a
     * decision.
     *
     * @return list<array{conflict: bool, result: string, workspace: ?string, live: ?string}>
     */
    public function chunks(MergeResult $merge): array
    {
        return array_map(fn(MergeChunk $chunk): array => $chunk->isConflict()
            ? ['conflict' => true, 'result' => self::PLACEHOLDER, 'workspace' => $this->marked($chunk->workspace, true), 'live' => $this->marked($chunk->live, true)]
            : ['conflict' => false, 'result' => $this->marked((string)$chunk->result, $chunk->isWorkspaceChanged() || $chunk->isLiveChanged()), 'workspace' => null, 'live' => null], $merge->chunks);
    }

    /**
     * Everything the merge view renders. The whole documents are sanitized;
     * the chunks are not, as a chunk alone is no valid HTML.
     *
     * @return array{workspace: string, result: string, live: string, chunks: list<array{conflict: bool, result: string, workspace: ?string, live: ?string}>, undecided: int}
     */
    public function preview(MergeResult $merge): array
    {
        $sanitizer = $this->sanitizerBuilderFactory->build(self::SANITIZER_PRESET)->build();
        $chunks = $this->chunks($merge);
        return [
            'workspace' => $sanitizer->sanitize($this->workspace($merge)),
            'result' => $sanitizer->sanitize($this->result($merge)),
            'live' => $sanitizer->sanitize($this->live($merge)),
            'chunks' => $chunks,
            'undecided' => count(array_filter($chunks, static fn(array $chunk): bool => $chunk['conflict'])),
        ];
    }

    private function marked(string $html, bool $changed): string
    {
        if (!$changed) {
            return $html;
        }
        return implode('', array_map(
            static fn(string $token): string => self::isText($token) ? '<mark>' . $token . '</mark>' : $token,
            $this->tokenizer->tokenize($html)
        ));
    }

    /**
     * A token with "<" or ">" is never marked: it is a tag or part of one.
     */
    private static function isText(string $token): bool
    {
        return trim($token) !== '' && strpbrk($token, '<>') === false;
    }
}
