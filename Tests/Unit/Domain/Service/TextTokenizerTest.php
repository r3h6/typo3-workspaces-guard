<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Unit\Domain\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Service\TextTokenizer;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextTokenizerTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function texts(): iterable
    {
        yield 'empty text' => ['', []];
        yield 'plain text' => ['one  two three', ['one', '  ', 'two', ' ', 'three']];
        yield 'one-line rich text' => [
            '<p class="lead">Hello <b>big</b> world</p><p>Bye</p>',
            ['<p class="lead">', 'Hello', ' ', '<b>', 'big', '</b>', ' ', 'world', '</p>', '<p>', 'Bye', '</p>'],
        ];
        yield 'tag with whitespace and line break inside' => ["<a\r\n href=\"x y\">", ["<a\r\n href=\"x y\">"]];
        yield 'windows line breaks' => ["one\r\ntwo\r\n\r\nthree", ['one', "\r\n", 'two', "\r\n\r\n", 'three']];
        yield 'multibyte characters' => ['Grüße ünd', ['Grüße', ' ', 'ünd']];
        yield 'less-than sign without tag end' => ['a < b', ['a', ' ', '<', ' ', 'b']];
        yield 'greater-than sign inside quoted attribute values' => [
            '<a title="a > b" data-x=\'c > d\' href="/x">link</a>',
            ['<a title="a > b" data-x=\'c > d\' href="/x">', 'link', '</a>'],
        ];
    }

    /**
     * @param list<string> $expectedTokens
     */
    #[Test]
    #[DataProvider('texts')]
    public function splitsTextIntoTokensThatJoinToTheInput(string $text, array $expectedTokens): void
    {
        $tokens = (new TextTokenizer())->tokenize($text);

        self::assertSame($expectedTokens, $tokens);
        self::assertSame($text, implode('', $tokens));
    }
}
