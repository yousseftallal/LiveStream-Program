<?php

namespace Tests\Unit;

use App\Support\ApiResponse;
use Tests\TestCase;

class ApiResponseTest extends TestCase
{
    public function test_success_response_keeps_the_api_envelope_stable(): void
    {
        $response = ApiResponse::success(['id' => 7], 'Loaded', 201, ['cursor' => null]);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame([
            'success' => true,
            'message' => 'Loaded',
            'data' => ['id' => 7],
            'meta' => ['cursor' => null],
        ], $response->getData(true));
    }
}
