<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Command;

use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Service\VersionStateService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'workspacesguard:recompute',
    description: 'Recompute the conflict state of all workspace versions.'
)]
final class RecomputeCommand extends Command
{
    public function __construct(private readonly VersionStateService $versionStateService)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('workspace', null, InputOption::VALUE_REQUIRED, 'Recompute only the versions of this workspace id');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $workspace = $input->getOption('workspace');
        $states = $this->versionStateService->recomputeAll($workspace === null ? null : (int)$workspace);

        $output->writeln(sprintf('Recomputed versions: %d', count($states)));
        $output->writeln(sprintf('Conflicting versions: %d', count(array_filter($states, static fn(VersionState $state): bool => $state->conflicts !== []))));
        $output->writeln(sprintf('Unverifiable versions: %d', count(array_filter($states, static fn(VersionState $state): bool => $state->unverifiable))));
        return Command::SUCCESS;
    }
}
