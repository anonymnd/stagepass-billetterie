<?php

declare(strict_types=1);

namespace App\Integration\Sheets;

/**
 * Port to the spreadsheet shared with the direction. Rows are keyed by ticket code (column B):
 * writing the same ticket twice updates its row instead of adding a duplicate (FR-81).
 */
interface SpreadsheetClientInterface
{
    /**
     * @param list<list<string|int|float>> $rows one row per ticket, in SalesRowMapper::HEADERS order
     *
     * @throws SpreadsheetUnavailableException when the provider cannot be reached; the message is retried
     */
    public function upsertRows(array $rows): void;
}
