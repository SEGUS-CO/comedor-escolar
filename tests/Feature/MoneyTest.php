<?php

namespace Tests\Feature;

use App\Support\Money;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    use DatabaseTransactions;

    private const NBSP = "\u{a0}";

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAsApplicationRole();
    }

    public static function formats(): array
    {
        $s = self::NBSP;

        return [
            // COP: stored in cents (minor_unit 2), shown without decimals (display_decimals 0)
            'COP es_CO' => [1200000, 'COP', 'es_CO', "\${$s}12.000"],
            'COP es' => [1200000, 'COP', 'es', "12.000{$s}COP"],
            'COP en' => [1200000, 'COP', 'en', "COP{$s}12,000"],
            'COP rounds half up' => [1250050, 'COP', 'es_CO', "\${$s}12.501"],
            'USD es' => [123456, 'USD', 'es', "1.234,56{$s}US\$"],
            'USD en' => [123456, 'USD', 'en', '$1,234.56'],
            'EUR es' => [123456, 'EUR', 'es', "1.234,56{$s}€"],
            'EUR en' => [123456, 'EUR', 'en', '€1,234.56'],
            'CLP has no minor unit' => [15000, 'CLP', 'es_CL', '$15.000'],
        ];
    }

    #[DataProvider('formats')]
    public function test_formats_money_per_locale_and_currency(int $minor, string $currency, string $locale, string $expected): void
    {
        $this->assertSame($expected, Money::format($minor, $currency, $locale));
    }

    public function test_default_locale_combines_app_language_with_school_country(): void
    {
        $this->actAsApplicationRole('DEMO');   // country CO
        app()->setLocale('es');

        $this->assertSame('$'.self::NBSP.'12.000', Money::format(1200000, 'COP'));
    }

    public static function parses(): array
    {
        return [
            'es_CO with grouping and decimals' => ['12.000,50', 'COP', 'es_CO', 1200050],
            'es_CO with symbol' => ['$ 12.000', 'COP', 'es_CO', 1200000],
            'en_US' => ['12,000.50', 'USD', 'en_US', 1200050],
            'es_ES with euro sign' => ['1.234,56 €', 'EUR', 'es_ES', 123456],
            'one decimal' => ['10,5', 'EUR', 'es', 1050],
            'CLP' => ['15.000', 'CLP', 'es_CL', 15000],
            'negative' => ['-5,00', 'USD', 'es', -500],
        ];
    }

    #[DataProvider('parses')]
    public function test_parses_user_input_to_minor_units(string $input, string $currency, string $locale, int $expected): void
    {
        $this->assertSame($expected, Money::parse($input, $currency, $locale));
    }

    public function test_parse_rejects_more_decimals_than_the_currency_allows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::parse('15.000,5', 'CLP', 'es_CL');
    }

    public function test_parse_rejects_garbage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::parse('abc', 'USD', 'en');
    }

    public function test_unknown_currency_is_an_error(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::format(100, 'XXX', 'en');
    }
}
