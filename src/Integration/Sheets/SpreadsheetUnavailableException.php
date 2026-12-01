<?php

declare(strict_types=1);

namespace App\Integration\Sheets;

use RuntimeException;

/** The spreadsheet provider failed (network, 429 quota, 5xx). Messenger retries the message. */
final class SpreadsheetUnavailableException extends RuntimeException
{
}
