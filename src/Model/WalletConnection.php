<?php

declare(strict_types=1);

namespace Stablevoy\Model;

/**
 * How the buyer's wallet was connected to the payment page (the connection of a wallet_failed or tx_failed step), never which wallet it was.
 * Responses carry it as a plain string; compare with these constants.
 */
final class WalletConnection
{
    /** A browser extension. */
    public const EXTENSION = 'extension';
    public const WALLETCONNECT = 'walletconnect';
    public const TRONLINK = 'tronlink';
}
