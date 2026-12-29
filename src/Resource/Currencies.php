<?php

declare(strict_types=1);

namespace Stablevoy\Resource;

use Stablevoy\Http\Transport;
use Stablevoy\Model\Currency;
use Stablevoy\Model\Fields;

/** Currencies an invoice can be priced in, and their exchange rates. Read only: a store's own rate is set in the dashboard. */
final class Currencies
{
    public function __construct(private readonly Transport $transport) {}

    /**
     * Every supported currency with the market rate in use (ECB reference rates, checked against Coinbase).
     *
     * @return list<Currency>
     */
    public function list(): array
    {
        return self::parse($this->transport->get('/v1/currencies'));
    }

    /**
     * The same list for one store (the key's own store), with its own fixed rates and the rate an invoice of the store
     * would use now. effective null: an invoice in that currency is refused right now.
     *
     * @return list<Currency>
     */
    public function forStore(string $storeId): array
    {
        UuidCheck::check($storeId, 'A store id is a UUID');
        return self::parse($this->transport->get("/v1/stores/$storeId/currencies"));
    }

    /**
     * @param array<mixed> $data
     * @return list<Currency>
     */
    private static function parse(array $data): array
    {
        return Fields::listOf($data, 'currencies', Currency::fromFields(...));
    }
}
