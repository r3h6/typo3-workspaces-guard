<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Tests\Unit\Backend\Button;

use PHPUnit\Framework\Attributes\Test;
use R3H6\WorkspacesGuard\Backend\Button\BadgeLinkButton;
use TYPO3\CMS\Core\Imaging\Icon;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BadgeLinkButtonTest extends UnitTestCase
{
    #[Test]
    public function rendersALinkWithIconLabelAndCountBadge(): void
    {
        $icon = (new Icon())->setIdentifier('actions-code-merge')->setMarkup('<svg></svg>')->setSize(IconSize::SMALL);
        $button = (new BadgeLinkButton())
            ->setHref('/typo3/module?id=1&token=a"b')
            ->setIcon($icon)
            ->setLabel('Conflicts <b>')
            ->setCount(3);

        self::assertTrue($button->isValid(), 'button with href is valid');
        $html = $button->render();
        self::assertStringStartsWith('<a href="/typo3/module?id=1&amp;token=a&quot;b" class="btn btn-sm btn-default">', $html, 'link carries the escaped href and the button classes');
        self::assertStringContainsString('data-identifier="actions-code-merge"', $html, 'link shows the icon');
        self::assertStringContainsString('Conflicts &lt;b&gt;', $html, 'link shows the escaped label');
        self::assertStringEndsWith('<span class="badge badge-pill badge-warning">3</span></a>', $html, 'link ends with the count badge, highlighted as a warning');
        self::assertSame($html, (string)$button, 'string cast renders the button');
        foreach ([0 => 'badge badge-pill badge-default', 1 => 'badge badge-pill badge-warning'] as $count => $classes) {
            self::assertStringEndsWith('<span class="' . $classes . '">' . $count . '</span></a>', $button->setCount($count)->render(), 'count ' . $count . ' renders the badge as ' . $classes);
        }
        self::assertSame(BadgeLinkButton::class, $button->getType(), 'type is the class name');
    }

    #[Test]
    public function isInvalidWithoutHref(): void
    {
        $button = (new BadgeLinkButton())->setIcon(new Icon())->setLabel('Conflicts')->setCount(1);

        self::assertFalse($button->isValid(), 'button without href is invalid');
    }
}
