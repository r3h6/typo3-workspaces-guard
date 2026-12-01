<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

enum Resolution: string
{
    case TakeLive = 'live';
    case KeepWorkspace = 'workspace';
    case Manual = 'manual';
}
