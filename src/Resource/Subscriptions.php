<?php

declare(strict_types=1);

namespace Stablevoy\Resource;

use Stablevoy\Http\Transport;
use Stablevoy\Model\CreatedSubscription;
use Stablevoy\Model\CreateSubscription;
use Stablevoy\Model\Fields;
use Stablevoy\Model\Subscription;
use Stablevoy\Model\SubscriptionDetail;
use Stablevoy\Model\SubscriptionFilter;
use Stablevoy\Model\SubscriptionPage;

/**
 * Subscriptions of the store the API key belongs to, billed by invoice: each period the API makes an invoice and sends
 * subscription.invoice_created; the shop sends the buyer the payment link (CheckoutLink::forEvent()). Nothing is charged
 * automatically.
 */
final class Subscriptions
{
    public function __construct(private readonly Transport $transport) {}

    /**
     * Creates a subscription. When it starts now, the answer carries the first period invoice with its checkoutUrl; that
     * invoice gets no subscription.invoice_created event. Pass your own id as the idempotency key: a retry with the same key
     * and request returns the first subscription (replayed: true), and only then does this library retry on its own.
     */
    public function create(CreateSubscription $request, ?string $idempotencyKey = null): CreatedSubscription
    {
        if ($idempotencyKey !== null && preg_match('/^[\x21-\x7e]{1,255}$/D', $idempotencyKey) !== 1) {
            throw new \InvalidArgumentException('The idempotency key must be 1 to 255 printable ASCII characters without spaces, such as your customer and plan id');
        }
        return CreatedSubscription::fromFields(Fields::of($this->transport->post('/v1/subscriptions', $request->toArray(), $idempotencyKey), 'subscription'));
    }

    /** One subscription with its last 24 periods and their invoices, newest first. */
    public function get(string $subscriptionId): SubscriptionDetail
    {
        self::checkId($subscriptionId);
        return SubscriptionDetail::fromFields(Fields::of($this->transport->get('/v1/subscriptions/' . $subscriptionId), 'subscription'));
    }

    /**
     * One page of subscriptions, newest first.
     *
     * @param int $limit 1 to 100
     * @param string|null $cursor the nextCursor of the previous page
     */
    public function list(int $limit = 50, ?string $cursor = null, ?SubscriptionFilter $filter = null): SubscriptionPage
    {
        if ($limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('limit must be between 1 and 100');
        }
        $query = ['limit' => $limit];
        if ($cursor !== null) {
            self::checkId($cursor, 'A cursor is the nextCursor of the previous page');
            $query['cursor'] = $cursor;
        }
        $query += $filter?->toQuery() ?? [];
        return SubscriptionPage::fromFields(Fields::of($this->transport->get('/v1/subscriptions', $query), 'subscriptions'));
    }

    /**
     * Every subscription, newest first, fetching the pages as you iterate.
     *
     * @return \Generator<int, Subscription>
     */
    public function all(?SubscriptionFilter $filter = null, int $pageSize = 100): \Generator
    {
        $cursor = null;
        do {
            $page = $this->list($pageSize, $cursor, $filter);
            yield from $page->items;
            $cursor = $page->nextCursor;
        } while ($cursor !== null);
    }

    /**
     * Cancels a subscription. $atPeriodEnd true: no further period is made, the current invoice stays payable and the
     * subscription becomes cancelled when the period ends. false: cancelled now, with its open invoices. There is no default:
     * the choice is yours on every call. A cancelled or ended subscription is refused with subscription_not_cancellable.
     */
    public function cancel(string $subscriptionId, bool $atPeriodEnd): SubscriptionDetail
    {
        self::checkId($subscriptionId);
        return SubscriptionDetail::fromFields(Fields::of($this->transport->post('/v1/subscriptions/' . $subscriptionId . '/cancel', ['atPeriodEnd' => $atPeriodEnd]), 'subscription'));
    }

    // Ids are UUIDs; anything else (such as "..") could make the request reach another path with your key.
    private static function checkId(string $id, string $what = 'A subscription id is a UUID'): void
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $id) !== 1) {
            throw new \InvalidArgumentException("$what, like 7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d");
        }
    }
}
