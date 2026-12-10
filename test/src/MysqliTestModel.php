<?php

namespace Aternos\Model\Test\Src;

use Aternos\Model\Driver\Mysqli\Mysqli;
use Aternos\Model\GenericModel;

class MysqliTestModel extends GenericModel
{
    protected static bool $registry = false;
    protected static array $drivers = [Mysqli::ID];

    public mixed $id;
    public ?int $number = null;

    public static function getName(): string
    {
        return "model_test";
    }
}
