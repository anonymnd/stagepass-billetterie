<?php

declare(strict_types=1);

namespace App\Integration\Sheets;

use Closure;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * The spreadsheet client the application uses. When GOOGLE_SHEETS_ENABLED is false (default, demo,
 * tests), rows are only logged; the Google adapter and its key file are never touched.
 */
#[AsAlias(SpreadsheetClientInterface::class)]
final class SwitchableSpreadsheetClient implements SpreadsheetClientInterface
{
    /**
     * @param Closure(): GoogleSheetsClient $google built lazily, only when enabled
     */
    public function __construct(
        #[Autowire('%env(bool:GOOGLE_SHEETS_ENABLED)%')]
        private readonly bool $enabled,
        #[AutowireServiceClosure(GoogleSheetsClient::class)]
        private readonly Closure $google,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function upsertRows(array $rows): void
    {
        if (!$this->enabled) {
            $this->logger->info('Google Sheets sync disabled: {count} row(s) not sent.', ['count' => \count($rows)]);

            return;
        }

        ($this->google)()->upsertRows($rows);
    }
}
