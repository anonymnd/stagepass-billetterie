<?php

declare(strict_types=1);

namespace App\Integration\Sheets;

use JsonException;
use Psr\Clock\ClockInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * OAuth 2.0 for a Google service account (JWT bearer grant), without the 300 MB google/apiclient package.
 *
 * The key file is read from a path outside the repository (GOOGLE_APPLICATION_CREDENTIALS) and never logged.
 * Access tokens live one hour; they are cached and reused until a minute before expiry.
 */
final class GoogleServiceAccountAuth
{
    private const SCOPE = 'https://www.googleapis.com/auth/spreadsheets';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly CacheInterface $cache,
        private readonly ClockInterface $clock,
        private readonly string $credentialsPath,
    ) {
    }

    public function accessToken(): string
    {
        return $this->cache->get('google_sheets_access_token', function (ItemInterface $item): string {
            [$token, $expiresIn] = $this->requestToken();
            $item->expiresAfter(max(60, $expiresIn - 60));

            return $token;
        });
    }

    /**
     * @return array{string, int}
     */
    private function requestToken(): array
    {
        $key = $this->readKey();
        $now = $this->clock->now()->getTimestamp();

        $jwt = $this->sign(
            ['alg' => 'RS256', 'typ' => 'JWT'],
            ['iss' => $key['client_email'], 'scope' => self::SCOPE, 'aud' => $key['token_uri'], 'iat' => $now, 'exp' => $now + 3600],
            $key['private_key'],
        );

        try {
            $data = $this->httpClient->request('POST', $key['token_uri'], [
                'body' => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt],
            ])->toArray();
        } catch (HttpException $e) {
            throw new SpreadsheetUnavailableException('Google authentication failed: '.$e->getMessage(), 0, $e);
        }

        if (!isset($data['access_token']) || !\is_string($data['access_token'])) {
            throw new SpreadsheetUnavailableException('Google authentication returned no access token.');
        }

        return [$data['access_token'], (int) ($data['expires_in'] ?? 3600)];
    }

    /**
     * @return array{client_email: string, private_key: string, token_uri: string}
     */
    private function readKey(): array
    {
        if (!is_file($this->credentialsPath) || !is_readable($this->credentialsPath)) {
            throw new SpreadsheetUnavailableException('Google service account key not found (GOOGLE_APPLICATION_CREDENTIALS).');
        }

        try {
            $key = json_decode((string) file_get_contents($this->credentialsPath), true, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new SpreadsheetUnavailableException('Google service account key is not valid JSON.', 0, $e);
        }

        if (!\is_array($key) || !\is_string($key['client_email'] ?? null) || !\is_string($key['private_key'] ?? null)) {
            throw new SpreadsheetUnavailableException('Google service account key misses client_email or private_key.');
        }

        return [
            'client_email' => $key['client_email'],
            'private_key' => $key['private_key'],
            'token_uri' => \is_string($key['token_uri'] ?? null) ? $key['token_uri'] : 'https://oauth2.googleapis.com/token',
        ];
    }

    /**
     * @param array<string, string>     $header
     * @param array<string, string|int> $claims
     */
    private function sign(array $header, array $claims, string $privateKey): string
    {
        $encode = static fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $input = $encode((string) json_encode($header)).'.'.$encode((string) json_encode($claims));

        if (!openssl_sign($input, $signature, $privateKey, \OPENSSL_ALGO_SHA256)) {
            throw new SpreadsheetUnavailableException('Could not sign the Google authentication request.');
        }

        return $input.'.'.$encode($signature);
    }
}
