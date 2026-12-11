<?php

namespace Aternos\Model\Test\Tests;

use Aternos\Model\Driver\DriverRegistry;
use Aternos\Model\Search\Search;
use Aternos\Model\Test\Src\FakeSearchDriver;
use Aternos\Model\Test\Src\SearchTestModel;
use PHPUnit\Framework\TestCase;

class SearchTest extends TestCase
{
    protected FakeSearchDriver $firstDriver;
    protected FakeSearchDriver $secondDriver;

    protected function setUp(): void
    {
        $this->firstDriver = new FakeSearchDriver(SearchTestModel::FIRST_DRIVER, 1);
        $this->secondDriver = new FakeSearchDriver(SearchTestModel::SECOND_DRIVER, 2);
        DriverRegistry::getInstance()
            ->registerDriver($this->firstDriver)
            ->registerDriver($this->secondDriver);
    }

    public function testSearchUsesFirstSearchableDriver(): void
    {
        $result = SearchTestModel::search(new Search());

        $this->assertSame(1, $result->getTotalCount());
        $this->assertSame(1, $this->firstDriver->calls);
        $this->assertSame(0, $this->secondDriver->calls);
    }

    public function testSearchCountUsesFirstSearchCountableDriver(): void
    {
        $count = SearchTestModel::searchCount(new Search());

        $this->assertSame(1, $count);
        $this->assertSame(1, $this->firstDriver->calls);
        $this->assertSame(0, $this->secondDriver->calls);
    }
}
