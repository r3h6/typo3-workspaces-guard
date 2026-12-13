<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Backend\Button;

use TYPO3\CMS\Backend\Template\Components\Buttons\ButtonInterface;
use TYPO3\CMS\Core\Imaging\Icon;

/**
 * Docheader link button with a count badge after its label. Core buttons
 * escape their label and have no badge. The badge is a pill, highlighted as
 * a warning when the count is above 0 and neutral at 0.
 */
final class BadgeLinkButton implements ButtonInterface
{
    private string $href = '';
    private ?Icon $icon = null;
    private string $label = '';
    private int $count = 0;

    public function setHref(string $href): self
    {
        $this->href = $href;
        return $this;
    }

    public function setIcon(Icon $icon): self
    {
        $this->icon = $icon;
        return $this;
    }

    public function setLabel(string $label): self
    {
        $this->label = $label;
        return $this;
    }

    public function setCount(int $count): self
    {
        $this->count = $count;
        return $this;
    }

    public function isValid(): bool
    {
        return $this->href !== '';
    }

    public function getType(): string
    {
        return self::class;
    }

    public function render(): string
    {
        return '<a href="' . htmlspecialchars($this->href) . '" class="btn btn-sm btn-default">'
            . ($this->icon?->render() ?? '') . ' ' . htmlspecialchars($this->label)
            . ' <span class="' . $this->badgeClasses() . '">' . $this->count . '</span></a>';
    }

    private function badgeClasses(): string
    {
        return 'badge badge-pill ' . ($this->count > 0 ? 'badge-warning' : 'badge-default');
    }

    public function __toString(): string
    {
        return $this->render();
    }
}
