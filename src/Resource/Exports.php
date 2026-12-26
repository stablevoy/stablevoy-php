<?php

declare(strict_types=1);

namespace Stablevoy\Resource;

use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Http\Transport;
use Stablevoy\Model\UtcDay;

/**
 * CSV files for accounting of the store the API key belongs to, for a period of whole UTC days (YYYY-MM-DD, both
 * included, at most 366 days). The file is returned as a string with its header row. The API sends UTF-8 with a byte order
 * mark for spreadsheets; the returned string has no mark, so prepend "\xEF\xBB\xBF" when saving a file for Excel.
 */
final class Exports
{
    public function __construct(private readonly Transport $transport) {}

    /** Payments confirmed and refunds completed in the period, one row each, with fees and transaction hashes. */
    public function transactions(string $createdFrom, string $createdTo): string
    {
        return $this->file('/v1/exports/transactions.csv', self::period($createdFrom, $createdTo));
    }

    /**
     * Invoices created in the period, one row each.
     *
     * @param string|null $status only invoices in this status (see InvoiceStatus)
     * @param string|null $source only invoices made this way, as in Invoices::list()
     */
    public function invoices(string $createdFrom, string $createdTo, ?string $status = null, ?string $source = null): string
    {
        $query = self::period($createdFrom, $createdTo);
        foreach (['status' => $status, 'source' => $source] as $name => $value) {
            if ($value === null) {
                continue;
            }
            if (preg_match('/^[a-z_]{1,32}$/D', $value) !== 1) {
                throw new \InvalidArgumentException("$name must be a value such as \"paid\"");
            }
            $query[$name] = $value;
        }
        return $this->file('/v1/exports/invoices.csv', $query);
    }

    /**
     * @return array<string, string>
     */
    private static function period(string $createdFrom, string $createdTo): array
    {
        foreach (['createdFrom' => $createdFrom, 'createdTo' => $createdTo] as $name => $day) {
            if (!UtcDay::isValid($day)) {
                throw new \InvalidArgumentException("$name must be a UTC day, YYYY-MM-DD");
            }
        }
        return ['createdFrom' => $createdFrom, 'createdTo' => $createdTo];
    }

    /**
     * The file without its byte order mark. It always has its header row, so an empty one is a broken answer, never a period
     * without payments.
     *
     * @param array<string, string> $query
     */
    private function file(string $path, array $query): string
    {
        $csv = $this->transport->getText($path, $query);
        $text = str_starts_with($csv, "\xEF\xBB\xBF") ? substr($csv, 3) : $csv;
        if ($text === '') {
            throw new UnexpectedResponseException('The API answered with an empty file, without even its header row');
        }
        return $text;
    }
}
