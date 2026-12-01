<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Sales\ExpiredHoldReleaser;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Run every minute by the worker container (cron or scheduler), see compose.yaml.
 */
#[AsCommand(name: 'app:holds:release', description: 'Release seats whose hold has expired (BR-03).')]
final class ReleaseExpiredHoldsCommand extends Command
{
    public function __construct(private readonly ExpiredHoldReleaser $releaser)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('batch-size', null, InputOption::VALUE_REQUIRED, 'Maximum number of orders per run.', '100');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $released = $this->releaser->releaseExpired(max(1, (int) $input->getOption('batch-size')));

        $io->success(\sprintf('%d expired order(s) released.', $released));

        return Command::SUCCESS;
    }
}
