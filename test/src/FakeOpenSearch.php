<?php

namespace Aternos\Model\Test\Src;

use Aternos\Model\Driver\OpenSearch\OpenSearch;
use stdClass;

/**
 * OpenSearch driver that answers every request with a fixed response instead of sending it
 */
class FakeOpenSearch extends OpenSearch
{
    protected stdClass $response;

    /**
     * @param stdClass $response
     */
    public function __construct(stdClass $response)
    {
        $this->response = $response;
    }

    protected function request(string $method, string $uri, mixed $body = null): stdClass
    {
        return $this->response;
    }
}
