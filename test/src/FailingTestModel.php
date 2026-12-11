<?php

namespace Aternos\Model\Test\Src;

use Aternos\Model\Driver\Test\TestDriver;
use Aternos\Model\GenericModel;

/**
 * Model that is saved to the test driver first and then to a driver that always fails
 */
class FailingTestModel extends GenericModel
{
    protected static array $drivers = [
        FailingDriver::ID,
        TestDriver::ID,
    ];

    public mixed $id;

    /**
     * @inheritDoc
     */
    public static function getName(): string
    {
        return "failing_test";
    }
}
