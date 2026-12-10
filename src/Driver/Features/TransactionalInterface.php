<?php

namespace Aternos\Model\Driver\Features;

use Closure;
use LogicException;
use Throwable;

/**
 * Interface TransactionalInterface
 *
 * A driver that can run several writes as one transaction
 *
 * @package Aternos\Model\Driver\Features
 */
interface TransactionalInterface extends DriverFeatureInterface
{
    /**
     * Run the callback in a transaction
     *
     * The transaction is committed when the callback returns and rolled back
     * when it throws, and the exception is thrown again. The driver may run
     * the callback more than once (e.g. after a deadlock), so it should only
     * write to this driver and do anything else (caches, messages, ...) after
     * the transaction returns.
     *
     * Transactions can't be nested.
     *
     * @template T
     * @param Closure($this): T $callback receives the driver
     * @return T the return value of the callback
     * @throws LogicException if a transaction is already running
     * @throws Throwable anything the callback throws
     */
    public function transaction(Closure $callback): mixed;

    /**
     * Whether a transaction is currently running
     *
     * @return bool
     */
    public function inTransaction(): bool;
}
