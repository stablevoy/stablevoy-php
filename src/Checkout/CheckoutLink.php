<?php

declare(strict_types=1);

namespace Stablevoy\Checkout;

use Stablevoy\Exception\PayoutMismatchException;
use Stablevoy\Exception\UnexpectedResponseException;
use Stablevoy\Model\CreatedInvoice;
use Stablevoy\Model\DepositAddress;
use Stablevoy\Model\InvoiceFields;
use Stablevoy\Webhook\WebhookEvent;

/**
 * Builds the payment link of a new invoice, or of the period invoice of a subscription event, with the shop's payout anchor. The link is built from the configured site and
 * the invoice id, never taken from the answer as it is: a checkoutUrl of another site is refused, so a lying answer cannot
 * send the buyer elsewhere. Networks whose wallet the anchor does not name, or on Tron whose address is not that wallet, are
 * reported; with none left it throws.
 */
final class CheckoutLink
{
    private readonly string $siteUrl;

    public function __construct(string $siteUrl = 'https://stablevoy.com')
    {
        $parts = parse_url($siteUrl);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || !isset($parts['host']) || isset($parts['path']) && $parts['path'] !== '' || isset($parts['query']) || isset($parts['user'])) {
            throw new \InvalidArgumentException('siteUrl must be a bare https origin such as https://stablevoy.com');
        }
        $this->siteUrl = 'https://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    public function for(CreatedInvoice $created, PayoutAnchor $anchor): AnchoredLink
    {
        return $this->build($created->invoice, $created->checkoutUrl, $anchor);
    }

    /**
     * The link of the period invoice of subscription.invoice_created or subscription.past_due. An event without an invoice
     * (another type, or a past_due whose invoice was refused) is refused.
     */
    public function forEvent(WebhookEvent $event, PayoutAnchor $anchor): AnchoredLink
    {
        if ($event->invoice === null || $event->checkoutUrl === null) {
            throw new \InvalidArgumentException("The {$event->type} event carries no invoice to pay; only subscription.invoice_created and subscription.past_due with an invoice do");
        }
        return $this->build($event->invoice, $event->checkoutUrl, $anchor);
    }

    /**
     * Only an EVM network has a deposit address of its own, a contract that pays out to payoutAddress. On Tron the buyer pays
     * the payout wallet itself, so any other address there is not the merchant's, whatever payoutAddress says.
     */
    private static function leadsToPayout(DepositAddress $deposit): bool
    {
        return (PayoutAnchor::isEvmAddress($deposit->address) && PayoutAnchor::isEvmAddress($deposit->payoutAddress)) || $deposit->address === $deposit->payoutAddress;
    }

    private function build(InvoiceFields $invoice, string $checkoutUrl, PayoutAnchor $anchor): AnchoredLink
    {
        if (!str_starts_with($checkoutUrl, $this->siteUrl . '/')) {
            throw new UnexpectedResponseException("The payment link of the answer is not on {$this->siteUrl}; refusing to send the buyer there");
        }
        $mismatched = [];
        $wallets = [];
        foreach ($invoice->depositAddresses as $address) {
            $confirmed = $anchor->accepts($address->payoutAddress);
            if (!$confirmed || !self::leadsToPayout($address)) {
                $mismatched[] = $address->network;
                $wallets[] = $address->network . ': ' . ($confirmed ? $address->address : $address->payoutAddress);
            }
        }
        if ($invoice->depositAddresses !== [] && count($mismatched) === count($invoice->depositAddresses)) {
            throw new PayoutMismatchException('No network of the invoice pays to a wallet the shop confirmed (' . $anchor->fragment() . '); the invoice pays to ' . implode(', ', $wallets));
        }
        return new AnchoredLink($this->siteUrl . '/pay/?i=' . rawurlencode($invoice->id) . '#' . $anchor->fragment(), $mismatched);
    }
}
