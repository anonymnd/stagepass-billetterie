<?php

declare(strict_types=1);

namespace App\Tests\Unit\Integration\Sheets;

use App\Integration\Sheets\GoogleServiceAccountAuth;
use App\Integration\Sheets\GoogleSheetsClient;
use App\Integration\Sheets\SpreadsheetUnavailableException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Contract test of the Google adapter against a mocked HTTP layer: authentication, upsert logic, errors.
 * A throwaway RSA key is generated for the test; no Google account is involved.
 */
final class GoogleSheetsClientTest extends TestCase
{
    private string $keyFile;

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $calls = [];

    protected function setUp(): void
    {
        $pem = $this->generatePrivateKey();
        $this->keyFile = (string) tempnam(sys_get_temp_dir(), 'sa');
        file_put_contents($this->keyFile, json_encode([
            'client_email' => 'stagepass@demo.iam.gserviceaccount.com',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
    }

    public function testAuthenticatesWithASignedJwtThenUpdatesExistingRowsAndAppendsNewOnes(): void
    {
        $client = $this->client([
            new JsonMockResponse(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            new JsonMockResponse(['values' => [['Billet'], ['code-1'], ['code-2']]]), // column B: header + 2 tickets
            new JsonMockResponse([]), // batchUpdate
            new JsonMockResponse([]), // append
        ]);

        $client->upsertRows([$this->row('code-2'), $this->row('code-3')]);

        self::assertCount(4, $this->calls);
        self::assertStringContainsString('grant_type=urn%3Aietf%3Aparams%3Aoauth%3Agrant-type%3Ajwt-bearer', (string) $this->calls[0]['options']['body']);
        self::assertSame(3, substr_count((string) explode('assertion=', (string) $this->calls[0]['options']['body'])[1], '.') + 1, 'The assertion is a three-part JWT.');

        self::assertStringEndsWith('/values:batchUpdate', $this->calls[2]['url']);
        $update = json_decode((string) $this->calls[2]['options']['body'], true);
        self::assertSame('Ventes!A3:K3', $update['data'][0]['range'], 'code-2 is on row 3: updated in place, not duplicated.');

        self::assertStringContainsString('/values/Ventes!A:K:append', $this->calls[3]['url']);
        $append = json_decode((string) $this->calls[3]['options']['body'], true);
        self::assertSame('code-3', $append['values'][0][1]);
        self::assertContains('Authorization: Bearer ya29.test', $this->calls[3]['options']['headers']);
    }

    public function testWritesTheHeaderRowOnAnEmptySheet(): void
    {
        $client = $this->client([
            new JsonMockResponse(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            new JsonMockResponse([]), // column B is empty
            new JsonMockResponse([]), // headers
            new JsonMockResponse([]), // append
        ]);

        $client->upsertRows([$this->row('code-1')]);

        self::assertSame('PUT', $this->calls[2]['method']);
        self::assertStringContainsString('Commande', (string) $this->calls[2]['options']['body']);
    }

    /** FR-82 / spec 10.4: a provider error becomes a retryable exception, never a crash of the sale. */
    public function testProviderErrorsBecomeRetryableExceptions(): void
    {
        $client = $this->client([
            new JsonMockResponse(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            new MockResponse('quota', ['http_code' => 429]),
        ]);

        $this->expectException(SpreadsheetUnavailableException::class);

        $client->upsertRows([$this->row('code-1')]);
    }

    public function testAMissingKeyFileIsReportedClearly(): void
    {
        unlink($this->keyFile);
        $client = $this->client([]);

        $this->expectException(SpreadsheetUnavailableException::class);
        $this->expectExceptionMessage('GOOGLE_APPLICATION_CREDENTIALS');

        $client->upsertRows([$this->row('code-1')]);
    }

    /**
     * Generates a throwaway RSA key. On Windows, PHP's OpenSSL may need an explicit openssl.cnf path.
     */
    private function generatePrivateKey(): string
    {
        $options = ['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA];
        $candidates = array_filter([null, getenv('OPENSSL_CONF') ?: null, 'C:/xampp/apache/conf/openssl.cnf', 'C:/xampp/php/extras/ssl/openssl.cnf']);
        array_unshift($candidates, null);

        foreach (array_unique($candidates, \SORT_REGULAR) as $config) {
            $key = openssl_pkey_new(null === $config ? $options : $options + ['config' => $config]);
            if (false !== $key && openssl_pkey_export($key, $pem, null, null === $config ? null : ['config' => $config])) {
                return $pem;
            }
        }

        self::markTestSkipped('OpenSSL cannot generate an RSA key on this machine (openssl.cnf not found).');
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function client(array $responses): GoogleSheetsClient
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->calls[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return array_shift($responses) ?? new MockResponse('unexpected call', ['http_code' => 500]);
        });

        $auth = new GoogleServiceAccountAuth($http, new ArrayAdapter(), new MockClock(), $this->keyFile);

        return new GoogleSheetsClient($http, $auth, 'sheet-id', 'Ventes');
    }

    /**
     * @return list<string|int|float>
     */
    private function row(string $code): array
    {
        return ['SP-2026-ABCDEF', $code, 'Nuit Gnaoua', '2026-12-12 20:30', 'Orchestre / A / 1', 'Plein tarif', 200.0, 'En ligne', 'Payé', '2026-12-01 18:03', 0];
    }
}
