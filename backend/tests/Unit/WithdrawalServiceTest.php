<?php

namespace Tests\Unit;

use App\Services\WithdrawalService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WithdrawalServiceTest extends TestCase
{
    public function test_it_rounds_currency_quotes_using_integer_arithmetic(): void
    {
        $quote = (new WithdrawalService)->quote(2500, '0.01234567');

        $this->assertSame(['amount' => '30.86', 'exchange_rate' => '0.01234567'], $quote);
    }

    #[DataProvider('invalidRates')]
    public function test_it_rejects_invalid_exchange_rates(string $rate): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new WithdrawalService)->quote(100, $rate);
    }

    public static function invalidRates(): array
    {
        return [
            'zero' => ['0'],
            'negative' => ['-0.25'],
            'too precise' => ['0.123456789'],
            'not numeric' => ['USD'],
        ];
    }
}
