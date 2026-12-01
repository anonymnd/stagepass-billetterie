<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Integration\Sheets\SpreadsheetClientInterface;

/** Test double of the spreadsheet: rows kept in memory, keyed by ticket code like the real adapter. */
final class InMemorySpreadsheet implements SpreadsheetClientInterface
{
    /** @var array<string, list<string|int|float>> ticket code => row */
    public array $rows = [];

    public int $writes = 0;

    public function upsertRows(array $rows): void
    {
        ++$this->writes;
        foreach ($rows as $row) {
            $this->rows[(string) $row[1]] = $row;
        }
    }
}
