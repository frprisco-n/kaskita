<?php

namespace Tests\Unit;

use App\Support\RupiahFormatter;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RupiahFormatterTest extends TestCase
{
    #[DataProvider('validAmountsProvider')]
    public function test_formats_valid_amounts_consistently_without_float_conversion(string|int $input, string $expected): void
    {
        $this->assertSame($expected, RupiahFormatter::format($input));
    }

    /**
     * @return array<string, array{0: string|int, 1: string}>
     */
    public static function validAmountsProvider(): array
    {
        return [
            'integer whole amount' => [50000, 'Rp 50.000'],
            'string whole amount' => ['50000', 'Rp 50.000'],
            'string whole with zero decimals' => ['50000.00', 'Rp 50.000'],
            'two decimal places' => ['82500.75', 'Rp 82.500,75'],
            'one decimal place padded' => ['82500.5', 'Rp 82.500,50'],
            'sub-rupiah fraction' => ['0.05', 'Rp 0,05'],
            'negative decimal amount' => ['-15000.25', '-Rp 15.000,25'],
            'negative whole amount' => ['-15000.00', '-Rp 15.000'],
            'negative zero integer' => ['-0', 'Rp 0'],
            'negative zero decimal' => ['-0.00', 'Rp 0'],
            'zero integer' => [0, 'Rp 0'],
            'zero decimal string' => ['0.00', 'Rp 0'],
            'leading zeros and whitespace' => [' 00500.10 ', 'Rp 500,10'],
            'leading zeros whole' => ['0000', 'Rp 0'],
            'max bill amount' => ['9999999999.99', 'Rp 9.999.999.999,99'],
            'very large decimal beyond float precision' => ['123456789012345678.95', 'Rp 123.456.789.012.345.678,95'],
        ];
    }

    #[DataProvider('invalidAmountsProvider')]
    public function test_rejects_invalid_amounts_explicitly(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);

        RupiahFormatter::format($input);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidAmountsProvider(): array
    {
        return [
            'empty string' => [''],
            'whitespace only' => ['   '],
            'non numeric text' => ['abc'],
            'scientific notation' => ['1e5'],
            'comma decimal separator' => ['50000,50'],
            'multiple dots' => ['50.000.00'],
            'more than two decimal digits' => ['50000.123'],
            'missing integer part' => ['.50'],
            'trailing dot without decimals' => ['50000.'],
            'double minus sign' => ['--5000'],
            'plus sign prefix' => ['+5000'],
        ];
    }
}
