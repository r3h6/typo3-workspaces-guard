<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

/**
 * Splits a text into the tokens a merge works on: an HTML tag, a run of
 * whitespace or a run of other characters. Joining the tokens gives the
 * text back exactly, and no token boundary falls inside a tag.
 */
final readonly class TextTokenizer
{
    /**
     * Byte-based on purpose: multibyte characters contain neither ASCII
     * whitespace nor "<", so they stay inside a run. A ">" inside a quoted
     * attribute value does not end the tag.
     */
    private const TOKEN_PATTERN = '/<[^>"\']*(?:(?:"[^"]*"|\'[^\']*\')[^>"\']*)*>|\s+|[^<\s]+|</';

    /**
     * @return list<string>
     */
    public function tokenize(string $text): array
    {
        preg_match_all(self::TOKEN_PATTERN, $text, $matches);
        return $matches[0];
    }
}
