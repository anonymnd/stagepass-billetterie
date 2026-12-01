<?php

declare(strict_types=1);

namespace App\Integration\Sheets;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Google Sheets API v4 adapter (plain REST over Symfony HttpClient).
 *
 * Upsert by ticket code: read column B once, update the rows that already exist, append the new ones.
 * Two to four requests per order, far below the free quota (300 requests per minute per project).
 * A single worker consumes the queue, so two appends of the same new ticket cannot race.
 */
final class GoogleSheetsClient implements SpreadsheetClientInterface
{
    private const API = 'https://sheets.googleapis.com/v4/spreadsheets/';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly GoogleServiceAccountAuth $auth,
        private readonly string $spreadsheetId,
        private readonly string $sheetName,
    ) {
    }

    public function upsertRows(array $rows): void
    {
        if ([] === $rows) {
            return;
        }

        $existing = $this->rowNumbersByTicketCode();
        if ([] === $existing) {
            $this->writeHeaders();
        }

        $updates = [];
        $appends = [];
        foreach ($rows as $row) {
            $line = $existing[(string) $row[1]] ?? null;
            if (null !== $line) {
                $updates[] = ['range' => \sprintf('%s!A%d:K%d', $this->sheetName, $line, $line), 'values' => [$row]];
            } else {
                $appends[] = $row;
            }
        }

        if ([] !== $updates) {
            $this->call('POST', 'values:batchUpdate', ['json' => ['valueInputOption' => 'RAW', 'data' => $updates]]);
        }
        if ([] !== $appends) {
            $this->call('POST', \sprintf('values/%s!A:K:append', rawurlencode($this->sheetName)), [
                'query' => ['valueInputOption' => 'RAW', 'insertDataOption' => 'INSERT_ROWS'],
                'json' => ['values' => $appends],
            ]);
        }
    }

    /**
     * @return array<string, int> ticket code => 1-based row number
     */
    private function rowNumbersByTicketCode(): array
    {
        $data = $this->call('GET', \sprintf('values/%s!B:B', rawurlencode($this->sheetName)));

        $rows = [];
        foreach ($data['values'] ?? [] as $index => $cells) {
            if (\is_array($cells) && isset($cells[0]) && 0 !== $index) {
                $rows[(string) $cells[0]] = $index + 1;
            }
        }

        return $rows;
    }

    private function writeHeaders(): void
    {
        $this->call('PUT', \sprintf('values/%s!A1:K1', rawurlencode($this->sheetName)), [
            'query' => ['valueInputOption' => 'RAW'],
            'json' => ['values' => [SalesRowMapper::HEADERS]],
        ]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $options = []): array
    {
        $options['auth_bearer'] = $this->auth->accessToken();

        try {
            $response = $this->httpClient->request($method, self::API.rawurlencode($this->spreadsheetId).'/'.$path, $options);

            return '' === $response->getContent() ? [] : $response->toArray();
        } catch (HttpException $e) {
            throw new SpreadsheetUnavailableException('Google Sheets request failed: '.$e->getMessage(), 0, $e);
        }
    }
}
