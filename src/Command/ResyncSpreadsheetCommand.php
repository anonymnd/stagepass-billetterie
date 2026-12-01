<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Order;
use App\Integration\Sheets\SalesRowMapper;
use App\Integration\Sheets\SpreadsheetClientInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rebuilds the spreadsheet from the database (specification 10.4): after connecting a new sheet,
 * or if someone edited it by hand. Upserts are idempotent, so running it twice is harmless.
 */
#[AsCommand(name: 'app:sheets:resync', description: 'Write every sale and refund to the Google spreadsheet.')]
final class ResyncSpreadsheetCommand extends Command
{
    private const BATCH = 50;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SalesRowMapper $mapper,
        private readonly SpreadsheetClientInterface $spreadsheet,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $query = $this->entityManager->createQueryBuilder()
            ->select('o')->from(Order::class, 'o')
            ->where('o.paidAt IS NOT NULL')
            ->orderBy('o.id', 'ASC')
            ->getQuery();

        $orders = 0;
        $rows = [];
        foreach ($query->toIterable() as $order) {
            \assert($order instanceof Order);
            array_push($rows, ...$this->mapper->rowsFor($order));
            if (0 === ++$orders % self::BATCH) {
                $this->spreadsheet->upsertRows($rows);
                $rows = [];
                $this->entityManager->clear(); // keep memory flat on large histories
            }
        }
        $this->spreadsheet->upsertRows($rows);

        $io->success(\sprintf('%d order(s) written to the spreadsheet.', $orders));

        return Command::SUCCESS;
    }
}
