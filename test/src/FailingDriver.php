<?php

namespace Aternos\Model\Test\Src;

use Aternos\Model\Driver\Driver;
use Aternos\Model\Driver\Features\DeletableInterface;
use Aternos\Model\Driver\Features\SavableInterface;
use Aternos\Model\ModelInterface;

/**
 * Driver whose save and delete always fail
 */
class FailingDriver extends Driver implements SavableInterface, DeletableInterface
{
    public const string ID = "failing";
    protected string $id = self::ID;

    public function save(ModelInterface $model): void
    {
        throw new FakeDriverException("Could not save model '" . $model::getName() . "'.");
    }

    public function delete(ModelInterface $model): void
    {
        throw new FakeDriverException("Could not delete model '" . $model::getName() . "'.");
    }
}
