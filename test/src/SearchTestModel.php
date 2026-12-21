<?php

namespace Aternos\Model\Test\Src;

use Aternos\Model\GenericModel;

class SearchTestModel extends GenericModel
{
    public const string FIRST_DRIVER = "fake-search-first";
    public const string SECOND_DRIVER = "fake-search-second";

    protected static array $drivers = [
        self::FIRST_DRIVER,
        self::SECOND_DRIVER,
    ];

    public mixed $id;

    /**
     * @inheritDoc
     */
    public static function getName(): string
    {
        return "search_test";
    }
}
