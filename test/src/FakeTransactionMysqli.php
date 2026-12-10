<?php

namespace Aternos\Model\Test\Src;

use Aternos\Model\Driver\Mysqli\Mysqli;
use Aternos\Model\Driver\Mysqli\RetryCollection;
use Throwable;

/**
 * Mysqli driver that records transaction statements instead of sending them
 */
class FakeTransactionMysqli extends Mysqli
{
    /**
     * @var string[]
     */
    public array $statements = [];

    /**
     * Thrown by the next commit, if set
     *
     * @var Throwable|null
     */
    public ?Throwable $commitException = null;

    protected function beginTransaction(): void
    {
        $this->statements[] = "START TRANSACTION";
    }

    protected function commitTransaction(): void
    {
        if ($this->commitException) {
            $exception = $this->commitException;
            $this->commitException = null;
            throw $exception;
        }
        $this->statements[] = "COMMIT";
    }

    protected function rollbackTransaction(): void
    {
        $this->statements[] = "ROLLBACK";
    }

    public function getStatementRetries(): RetryCollection
    {
        return $this->getStatementRetryCollection();
    }
}
