<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\FieldKind;
use R3H6\WorkspacesGuard\Domain\Model\MergeChunk;
use R3H6\WorkspacesGuard\Domain\Model\MergeChunkKind;
use R3H6\WorkspacesGuard\Domain\Model\MergeResult;
use R3H6\WorkspacesGuard\Domain\Model\ResolvableField;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Html\SanitizerBuilderFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Builds the readable preview of a field to decide as HTML: its workspace,
 * live and result column, with what each side changed in a <mark> of the
 * side's class. Plain text is escaped token by token, rich text is kept and
 * the whole columns sanitized; only text tokens are marked, never a tag or a
 * token with "<" or ">", so the markup keeps its structure. Records and
 * items are shown by their labels; an item a side removed is struck through.
 */
final readonly class FieldPreview
{
    public const MARK_WORKSPACE = 'workspacesguard-ws';
    public const MARK_LIVE = 'workspacesguard-live';
    public const MARK_BOTH = 'workspacesguard-both';

    private const SANITIZER_PRESET = 'default';

    private const LIST_SEPARATOR = ', ';

    public function __construct(
        private TextTokenizer $tokenizer,
        private SanitizerBuilderFactory $sanitizerBuilderFactory,
        private TcaSchemaFactory $tcaSchemaFactory,
        private ListMerge $listMerge,
    ) {}

    /**
     * Stands in for the undecided conflict chunk with the given number.
     */
    public static function placeholder(int $number): string
    {
        return '<span class="workspacesguard-placeholder">' . $number . '</span>';
    }

    /**
     * Everything the dialog shows of a field. The result is null for a
     * field without merge, as it has no result before a decision. The chunks
     * carry the HTML of each merge chunk for the browser to follow the
     * decisions; for rich text the whole columns are sanitized, the chunks
     * are not, as a chunk alone is no valid HTML.
     *
     * @return array{original: ?string, workspace: string, result: ?string, live: string, chunks: list<array{conflict: bool, result: string, workspace: ?string, live: ?string}>, undecided: int, separator: string}
     */
    public function preview(string $table, ResolvableField $field): array
    {
        $labels = $this->labels($table, $field);
        $merge = $field->merge ?? ($field->kind === FieldKind::Child ? $this->listMerge->merge($field->originalKnown ? (string)$field->original : null, (string)$field->workspace, (string)$field->live) : null);
        if ($merge === null) {
            return [
                'original' => $field->originalKnown ? $labels($field->original) : null,
                'workspace' => $this->markedWhole($labels($field->workspace), !$field->originalKnown || $field->workspace !== $field->original, self::MARK_WORKSPACE),
                'result' => null,
                'live' => $this->markedWhole($labels($field->live), !$field->originalKnown || $field->live !== $field->original, self::MARK_LIVE),
                'chunks' => [],
                'undecided' => 0,
                'separator' => '',
            ];
        }
        if ($field->kind === FieldKind::List || $field->kind === FieldKind::Child) {
            $chunks = $this->listChunks($merge, $labels);
            return [
                'original' => $field->originalKnown ? implode(self::LIST_SEPARATOR, array_map($labels, self::items((string)$field->original))) : null,
                'workspace' => self::joined(array_map(fn(MergeChunk $chunk): string => $this->listItem($chunk, $chunk->workspace, $chunk->isWorkspaceChanged(), self::workspaceClass($chunk), $labels), $merge->chunks), self::LIST_SEPARATOR),
                'result' => $field->merge === null ? null : self::joined(array_column($chunks, 'result'), self::LIST_SEPARATOR),
                'live' => self::joined(array_map(fn(MergeChunk $chunk): string => $this->listItem($chunk, $chunk->live, $chunk->isLiveChanged(), self::liveClass($chunk), $labels), $merge->chunks), self::LIST_SEPARATOR),
                'chunks' => $field->merge === null ? [] : $chunks,
                'undecided' => self::undecided($chunks),
                'separator' => self::LIST_SEPARATOR,
            ];
        }
        $chunks = $this->chunks($merge, $field->kind);
        $preview = [
            'original' => $field->originalKnown ? $this->originalText($field) : null,
            'workspace' => $this->workspace($merge, $field->kind),
            'result' => $this->result($merge, $field->kind),
            'live' => $this->live($merge, $field->kind),
            'chunks' => $chunks,
            'undecided' => self::undecided($chunks),
            'separator' => '',
        ];
        if ($field->kind === FieldKind::RichText) {
            $sanitizer = $this->sanitizerBuilderFactory->build(self::SANITIZER_PRESET)->build();
            foreach (['workspace', 'result', 'live'] as $column) {
                $preview[$column] = $sanitizer->sanitize($preview[$column]);
            }
        }
        return $preview;
    }

    public function workspace(MergeResult $merge, FieldKind $kind = FieldKind::RichText): string
    {
        return implode('', array_map(fn(MergeChunk $chunk): string => $this->marked($chunk->workspace, self::workspaceClass($chunk), $kind), $merge->chunks));
    }

    public function live(MergeResult $merge, FieldKind $kind = FieldKind::RichText): string
    {
        return implode('', array_map(fn(MergeChunk $chunk): string => $this->marked($chunk->live, self::liveClass($chunk), $kind), $merge->chunks));
    }

    /**
     * The merge result with a numbered placeholder for each conflict chunk.
     */
    public function result(MergeResult $merge, FieldKind $kind = FieldKind::RichText): string
    {
        return implode('', array_column($this->chunks($merge, $kind), 'result'));
    }

    /**
     * The marked HTML of each chunk's result, a placeholder for a conflict
     * chunk, which comes with the marked HTML of both sides to fill in a
     * decision.
     *
     * @return list<array{conflict: bool, result: string, workspace: ?string, live: ?string}>
     */
    public function chunks(MergeResult $merge, FieldKind $kind = FieldKind::RichText): array
    {
        $conflicts = 0;
        return array_map(fn(MergeChunk $chunk): array => $chunk->isConflict()
            ? ['conflict' => true, 'result' => self::placeholder(++$conflicts), 'workspace' => $this->marked($chunk->workspace, self::MARK_WORKSPACE, $kind), 'live' => $this->marked($chunk->live, self::MARK_LIVE, $kind)]
            : ['conflict' => false, 'result' => $this->marked((string)$chunk->result, self::resultClass($chunk), $kind), 'workspace' => null, 'live' => null], $merge->chunks);
    }

    /**
     * @param \Closure(?string): string $labels
     * @return list<array{conflict: bool, result: string, workspace: ?string, live: ?string}>
     */
    private function listChunks(MergeResult $merge, \Closure $labels): array
    {
        $conflicts = 0;
        return array_map(fn(MergeChunk $chunk): array => $chunk->isConflict()
            ? ['conflict' => true, 'result' => self::placeholder(++$conflicts), 'workspace' => $this->listItem($chunk, $chunk->workspace, true, self::MARK_WORKSPACE, $labels), 'live' => $this->listItem($chunk, $chunk->live, true, self::MARK_LIVE, $labels)]
            : ['conflict' => false, 'result' => $this->listItem($chunk, (string)$chunk->result, $chunk->kind !== MergeChunkKind::Unchanged, self::resultClass($chunk), $labels), 'workspace' => null, 'live' => null], $merge->chunks);
    }

    /**
     * The label of a side's item, marked when the side changed it; an
     * original item the side removed is struck through.
     *
     * @param \Closure(?string): string $labels
     */
    private function listItem(MergeChunk $chunk, string $item, bool $changed, ?string $class, \Closure $labels): string
    {
        if ($item !== '') {
            return $changed ? self::mark($labels($item), $class) : $labels($item);
        }
        if ($chunk->original !== '' && $changed) {
            return '<del>' . self::mark($labels($chunk->original), $class) . '</del>';
        }
        return '';
    }

    private function marked(string $text, ?string $class, FieldKind $kind): string
    {
        $plainText = $kind !== FieldKind::RichText;
        return implode('', array_map(
            static function (string $token) use ($class, $plainText): string {
                $isText = trim($token) !== '' && ($plainText || strpbrk($token, '<>') === false);
                $html = $plainText ? self::escape($token) : $token;
                return $class !== null && $isText ? self::mark($html, $class) : $html;
            },
            $this->tokenizer->tokenize($text)
        ));
    }

    /**
     * The original text; of rich text only its text content, as the source
     * is hard to read.
     */
    private function originalText(ResolvableField $field): string
    {
        $original = (string)$field->original;
        return self::escape($field->kind === FieldKind::RichText ? trim(strip_tags($original)) : $original);
    }

    private function markedWhole(string $html, bool $changed, string $class): string
    {
        return $changed && $html !== '' ? self::mark($html, $class) : $html;
    }

    /**
     * The escaped label of a value: the titles of related records, the
     * labels of items as the record form shows them, or the escaped text.
     *
     * @return \Closure(?string): string
     */
    private function labels(string $table, ResolvableField $field): \Closure
    {
        if ($field->kind->isText()) {
            return static fn(?string $value): string => $value === null ? '<em>NULL</em>' : self::escape($value);
        }
        $fieldType = $this->tcaSchemaFactory->get($table)->getField($field->field);
        $config = $fieldType->getConfiguration();
        $isRecordList = $fieldType->isType(TableColumnType::INLINE, TableColumnType::FILE, TableColumnType::CATEGORY) || isset($config['MM']);
        if ($isRecordList) {
            $foreignTable = (string)($config['foreign_table'] ?? $config['allowed'] ?? '');
            return fn(?string $value): string => $value === null
                ? '<em>NULL</em>'
                : implode(self::LIST_SEPARATOR, array_map(fn(string $item): string => $this->recordTitle($foreignTable, $item), self::items($value)));
        }
        $labelItems = $field->kind === FieldKind::List;
        return fn(?string $value): string => match (true) {
            $value === null => '<em>NULL</em>',
            $labelItems => implode(self::LIST_SEPARATOR, array_map(fn(string $item): string => $this->processedValue($table, $field->field, $item), self::items($value))),
            default => $this->processedValue($table, $field->field, $value),
        };
    }

    /**
     * The escaped title of a related record; an item of a relation to
     * several tables is prefixed with its table.
     */
    private function recordTitle(string $foreignTable, string $item): string
    {
        $table = $foreignTable;
        $uid = $item;
        if (preg_match('/^(.+)_(\d+)$/', $item, $matches) === 1) {
            [, $table, $uid] = $matches;
        }
        $record = ctype_digit($uid) && $table !== '' && !str_contains($table, ',') ? BackendUtility::getRecord($table, (int)$uid) : null;
        if ($record === null) {
            return self::escape('[' . $item . ']');
        }
        return self::escape(BackendUtility::getRecordTitle($table, $record));
    }

    private function processedValue(string $table, string $field, string $value): string
    {
        $label = (string)BackendUtility::getProcessedValue($table, $field, $value, 0, false, false, 0, true);
        return self::escape($label !== '' ? $label : $value);
    }

    /**
     * @param list<array{conflict: bool}> $chunks
     */
    private static function undecided(array $chunks): int
    {
        return count(array_filter($chunks, static fn(array $chunk): bool => $chunk['conflict']));
    }

    /**
     * @param list<string> $parts
     */
    private static function joined(array $parts, string $separator): string
    {
        return implode($separator, array_filter($parts, static fn(string $part): bool => $part !== ''));
    }

    /**
     * @return list<string>
     */
    private static function items(string $list): array
    {
        return array_values(array_filter(explode(ListMerge::SEPARATOR, $list), static fn(string $item): bool => $item !== ''));
    }

    private static function workspaceClass(MergeChunk $chunk): ?string
    {
        return match ($chunk->kind) {
            MergeChunkKind::Workspace, MergeChunkKind::Conflict => self::MARK_WORKSPACE,
            MergeChunkKind::Same => self::MARK_BOTH,
            default => null,
        };
    }

    private static function liveClass(MergeChunk $chunk): ?string
    {
        return match ($chunk->kind) {
            MergeChunkKind::Live, MergeChunkKind::Conflict => self::MARK_LIVE,
            MergeChunkKind::Same => self::MARK_BOTH,
            default => null,
        };
    }

    private static function resultClass(MergeChunk $chunk): ?string
    {
        return match ($chunk->kind) {
            MergeChunkKind::Workspace => self::MARK_WORKSPACE,
            MergeChunkKind::Live => self::MARK_LIVE,
            MergeChunkKind::Same => self::MARK_BOTH,
            default => null,
        };
    }

    private static function mark(string $html, ?string $class): string
    {
        return $class === null ? $html : '<mark class="' . $class . '">' . $html . '</mark>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE);
    }
}
