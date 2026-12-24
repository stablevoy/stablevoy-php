<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * Why a payment from the buyer's wallet failed (the reason of a wallet_failed step). Responses carry it as a plain string, so a reason
 * added to the API later reaches you as its name instead of breaking this library; compare with these constants.
 */
final class WalletFailureReason
{
    /** No wallet extension in the browser. */
    public const NO_WALLET = 'no_wallet';
    /** The wallet was locked or shared no account. */
    public const NO_ACCOUNT = 'no_account';
    /** The wallet stayed on another network. */
    public const WRONG_NETWORK = 'wrong_network';
    /** The wallet did not answer in time. */
    public const PAIRING_EXPIRED = 'pairing_expired';
    /** The wallet could not sign this payment. */
    public const SIGNING_UNSUPPORTED = 'signing_unsupported';
    /** The wallet had too little funds. */
    public const INSUFFICIENT_FUNDS = 'insufficient_funds';
    /** The network did not accept the transaction. */
    public const NETWORK_REFUSED = 'network_refused';
    /** Stablevoy refused or did not answer. */
    public const SERVICE_ERROR = 'service_error';
    /** The reason is not known. */
    public const OTHER = 'other';
}
