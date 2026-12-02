<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

/**
 * The live value of a field changed after the user saw it, so the decision
 * on that field is outdated.
 */
final class LiveChangedException extends \RuntimeException {}
