<?php

declare(strict_types=1);

namespace Stablevoy\Resource;

use Stablevoy\Http\Transport;
use Stablevoy\Model\CreatedRefund;
use Stablevoy\Model\CreateRefund;
use Stablevoy\Model\Fields;
use Stablevoy\Model\InvoiceRefunds;
use Stablevoy\Model\Refund;

/**
 * Refunds of paid invoices of the store the API key belongs to. An API key cannot move funds: create the refund here, send
 * the buyer refundUrl, and the merchant sends it from the payout wallet in the Stablevoy dashboard. refund.completed tells
 * when the money arrived.
 */
final class Refunds
{
    public function __construct(private readonly Transport $transport) {}

    /**
     * Creates a refund; with no request, of everything still refundable. Pass your own id as the idempotency key (such as
     * the order id and a counter): a retry with the same key returns the first refund, without refundUrl, and only then
     * does this library retry on its own.
     */
    public function create(string $invoiceId, CreateRefund $request = new CreateRefund(), ?string $idempotencyKey = null): CreatedRefund
    {
        self::checkId($invoiceId, 'An invoice id is a UUID');
        if ($idempotencyKey !== null && preg_match('/^[\x21-\x7e]{1,255}$/D', $idempotencyKey) !== 1) {
            throw new \InvalidArgumentException('The idempotency key must be 1 to 255 printable ASCII characters without spaces, such as your order id and a counter');
        }
        return CreatedRefund::fromFields(Fields::of($this->transport->post('/v1/invoices/' . $invoiceId . '/refunds', $request->toArray(), $idempotencyKey), 'refund'));
    }

    /** Every refund of the invoice, oldest first, and what can still be refunded per network and token. */
    public function list(string $invoiceId): InvoiceRefunds
    {
        self::checkId($invoiceId, 'An invoice id is a UUID');
        return InvoiceRefunds::fromFields(Fields::of($this->transport->get('/v1/invoices/' . $invoiceId . '/refunds'), 'refunds'));
    }

    public function get(string $refundId): Refund
    {
        self::checkId($refundId);
        return Refund::fromFields(Fields::of($this->transport->get('/v1/refunds/' . $refundId), 'refund'));
    }

    /** Withdraws a refund whose transfer was not seen yet; the amount can be refunded again (refund.cancelled). */
    public function cancel(string $refundId): Refund
    {
        self::checkId($refundId);
        return Refund::fromFields(Fields::of($this->transport->post('/v1/refunds/' . $refundId . '/cancel', []), 'refund'));
    }

    /** A new buyer link for a refund that waits for the address; the previous link stops working. */
    public function newLink(string $refundId): string
    {
        self::checkId($refundId);
        return Fields::of($this->transport->post('/v1/refunds/' . $refundId . '/link', []), 'refund link')->string('refundUrl');
    }

    // Ids are UUIDs; anything else (such as "..") could make the request reach another path with your key.
    private static function checkId(string $id, string $what = 'A refund id is a UUID'): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $id) !== 1) {
            throw new \InvalidArgumentException("$what, like 7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d");
        }
    }
}
