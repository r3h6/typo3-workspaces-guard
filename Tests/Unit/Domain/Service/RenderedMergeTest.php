<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Unit\Domain\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Domain\Service\RenderedMerge;
use R3H6\WorkspacesGuard\Domain\Service\TextMerge;
use R3H6\WorkspacesGuard\Domain\Service\TextTokenizer;
use R3H6\WorkspacesGuard\Domain\Service\TokenDiff;
use TYPO3\CMS\Core\Html\SanitizerBuilderFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class RenderedMergeTest extends UnitTestCase
{
    /**
     * Rows: original, workspace, live, expected workspace HTML, expected
     * live HTML.
     */
    public static function sides(): iterable
    {
        yield 'changed word marked inside formatting' => [
            '<p>one <strong>two</strong></p>', '<p>one <strong>2</strong></p>', '<p>one <strong>two</strong></p>',
            '<p>one <strong><mark>2</mark></strong></p>',
            '<p>one <strong>two</strong></p>',
        ];
        yield 'tag and attribute value never marked' => [
            '<p>Hello</p>', '<p class="lead big">Hello</p>', '<p>Hello world</p>',
            '<p class="lead big">Hello</p>',
            '<p>Hello <mark>world</mark></p>',
        ];
        yield 'attribute value with greater-than sign never marked' => [
            '<p>one</p>', '<p>one <a title="a > b" href="/x">link</a></p>', '<p>one</p>',
            '<p>one <a title="a > b" href="/x"><mark>link</mark></a></p>',
            '<p>one</p>',
        ];
        yield 'less-than sign never marked' => [
            'one', 'one < two', 'one',
            'one < <mark>two</mark>',
            'one',
        ];
        yield 'element opened in a changed chunk and closed in another' => [
            '<p>one</p>', '<p>one</p><ul><li>a b</li></ul>', '<p>one</p>',
            '<p>one</p><ul><li><mark>a</mark> <mark>b</mark></li></ul>',
            '<p>one</p>',
        ];
        yield 'conflict marked on both sides' => [
            '<p>one two three</p>', '<p>one 2 three</p>', '<p>one zwei three</p>',
            '<p>one <mark>2</mark> three</p>',
            '<p>one <mark>zwei</mark> three</p>',
        ];
        yield 'plain text without changes' => [
            'one two', 'one two', 'one two',
            'one two',
            'one two',
        ];
    }

    #[Test]
    #[DataProvider('sides')]
    public function marksTheTextEachSideChanged(string $original, string $workspace, string $live, string $expectedWorkspace, string $expectedLive): void
    {
        $merge = $this->textMerge()->merge($original, $workspace, $live);
        $renderedMerge = $this->renderedMerge();

        self::assertSame($expectedWorkspace, $renderedMerge->workspace($merge), 'workspace HTML');
        self::assertSame($expectedLive, $renderedMerge->live($merge), 'live HTML');
        self::assertSame($workspace, self::withoutMarks($renderedMerge->workspace($merge)), 'workspace HTML without marks is the workspace value');
        self::assertSame($live, self::withoutMarks($renderedMerge->live($merge)), 'live HTML without marks is the live value');
    }

    #[Test]
    public function resultHasAPlaceholderPerConflictChunk(): void
    {
        $merge = $this->textMerge()->merge('<p>one two three</p>', '<p>one 2 three</p>', '<p>one zwei three</p>');
        $renderedMerge = $this->renderedMerge();

        self::assertSame('<p>one ' . RenderedMerge::PLACEHOLDER . ' three</p>', $renderedMerge->result($merge), 'conflict chunk is a placeholder in the result');
        $conflicts = array_values(array_filter($renderedMerge->chunks($merge), static fn(array $chunk): bool => $chunk['conflict']));
        self::assertSame(
            [['conflict' => true, 'result' => RenderedMerge::PLACEHOLDER, 'workspace' => '<mark>2</mark>', 'live' => '<mark>zwei</mark>']],
            $conflicts,
            'conflict chunk comes with the marked HTML of both sides'
        );
    }

    #[Test]
    public function resultMarksTheChangesOfBothSides(): void
    {
        $merge = $this->textMerge()->merge('<p>one two three</p>', '<p>one 2 three</p>', '<p>one two <em>3</em></p>');
        $renderedMerge = $this->renderedMerge();

        self::assertSame('<p>one <mark>2</mark> <em><mark>3</mark></em></p>', $renderedMerge->result($merge), 'merged result marks the workspace and the live change');
        self::assertSame(
            [false, false, false, false, false],
            array_column($renderedMerge->chunks($merge), 'conflict'),
            'merged chunks are no conflicts'
        );
        self::assertNull($renderedMerge->chunks($merge)[0]['workspace'], 'merged chunk has no side HTML to decide');
    }

    private static function withoutMarks(string $html): string
    {
        return str_replace(['<mark>', '</mark>'], '', $html);
    }

    private function textMerge(): TextMerge
    {
        return new TextMerge(new TextTokenizer(), new TokenDiff());
    }

    private function renderedMerge(): RenderedMerge
    {
        return new RenderedMerge(new TextTokenizer(), new SanitizerBuilderFactory([]));
    }
}
