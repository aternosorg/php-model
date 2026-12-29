<?php

namespace Aternos\Model\Test\Src;

class OpenSearchVariantTestModel extends OpenSearchTestModel
{
    public const string TYPE = "variant";

    protected static ?array $filters = [
        "type" => self::TYPE,
    ];
}
