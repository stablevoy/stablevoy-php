<?php

declare(strict_types=1);

namespace Stablevoy\Resource;

use Stablevoy\Http\Transport;
use Stablevoy\Model\Fields;
use Stablevoy\Model\UnmatchedTransfer;

/** Transfers to the payout wallet that matched no invoice, on the networks of the key's store. Read only. */
final class UnmatchedTransfers
{
    public function __construct(private readonly Transport $transport) {}

    /**
     * Newest first, at most 100. The API allows 30 calls a minute per store.
     *
     * @return list<UnmatchedTransfer>
     */
    public function list(): array
    {
        return Fields::listOf($this->transport->get('/v1/unmatched-transfers'), 'unmatchedTransfers', UnmatchedTransfer::fromFields(...));
    }
}
