<?php

declare(strict_types=1);

namespace Stablevoy\Tests;

use Nyholm\Psr7\Response;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Exception\ValidationException;
use Stablevoy\Tests\Support\ApiTestCase;

final class ExportsTest extends ApiTestCase
{
    private const ROWS = "type,invoice_id,amount\r\npayment,0b7e2f4c-8d1a-4c3b-9e5f-1a2b3c4d5e6f,19.99\r\n";

    private static function csv(string $bom = "\xEF\xBB\xBF"): Response
    {
        return new Response(200, ['Content-Type' => 'text/csv; charset=utf-8'], $bom . self::ROWS);
    }

    public function testDownloadsTheTransactionsFileWithoutTheByteOrderMarkAskingForCsv(): void
    {
        $client = $this->client(self::csv());
        self::assertSame(self::ROWS, $client->exports()->transactions('2026-11-01', '2026-11-30'));
        self::assertSame(['GET', 'https://api.stablevoy.com/v1/exports/transactions.csv?createdFrom=2026-11-01&createdTo=2026-11-30', 'text/csv'], [$this->http->last()->getMethod(), (string) $this->http->last()->getUri(), $this->http->last()->getHeaderLine('Accept')]);
    }

    public function testDownloadsTheInvoicesFileWithItsFilters(): void
    {
        $client = $this->client(self::csv(), self::csv(''));
        $client->exports()->invoices('2026-11-01', '2026-11-30', 'paid', 'woocommerce');
        self::assertSame('https://api.stablevoy.com/v1/exports/invoices.csv?createdFrom=2026-11-01&createdTo=2026-11-30&status=paid&source=woocommerce', (string) $this->http->last()->getUri());
        self::assertSame(self::ROWS, $client->exports()->invoices('2026-11-01', '2026-11-30'));
        self::assertSame('https://api.stablevoy.com/v1/exports/invoices.csv?createdFrom=2026-11-01&createdTo=2026-11-30', (string) $this->http->last()->getUri());
    }

    public function testRefusesADayOrAFilterItCannotSendBeforeAnyRequest(): void
    {
        $client = $this->client();
        $calls = [
            static fn() => $client->exports()->transactions('2026-11-1', '2026-11-30'),
            static fn() => $client->exports()->transactions('2026-11-01', '2026-13-45'),
            static fn() => $client->exports()->transactions('2026-02-30', '2026-03-01'),
            static fn() => $client->exports()->invoices('2026-11-01', '2026-11-30', 'Paid; drop'),
            static fn() => $client->exports()->invoices('2026-11-01', '2026-11-30', source: "api\n"),
        ];
        foreach ($calls as $call) {
            try {
                $call();
                self::fail('Expected a refusal');
            } catch (\InvalidArgumentException) {
            }
        }
        self::assertSame([], $this->http->requests);
    }

    public function testRefusesAFileWithoutItsHeaderRow(): void
    {
        foreach (['', "\xEF\xBB\xBF"] as $empty) {
            $client = $this->client(new Response(200, ['Content-Type' => 'text/csv'], $empty));
            try {
                $client->exports()->transactions('2026-11-01', '2026-11-30');
                self::fail('Expected a refusal');
            } catch (UnexpectedResponseException $e) {
                self::assertSame('The API answered with an empty file, without even its header row', $e->getMessage());
            }
        }
    }

    public function testPassesOnTheRefusalOfATooLongPeriod(): void
    {
        $client = $this->client(self::json(400, self::problem(400, 'invalid_export_period', 'At most 366 days')));
        try {
            $client->exports()->transactions('2025-01-01', '2026-11-30');
            self::fail('Expected a refusal');
        } catch (ValidationException $e) {
            self::assertSame('invalid_export_period', $e->errorCode);
        }
    }
}
