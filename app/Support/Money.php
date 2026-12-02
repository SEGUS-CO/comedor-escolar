<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use NumberFormatter;

/**
 * THE ONLY way to show or read money.
 *
 * Amounts live in BIGINT minor units of an ISO 4217 currency (amount_minor + currency_code).
 * currencies.minor_unit says how they are stored; currencies.display_decimals how many decimals
 * are shown (COP: stored in cents, shown without decimals). Formatting money anywhere else
 * (number_format, string concatenation with "$") is not allowed: see docs/ARCHITECTURE.md.
 */
final class Money
{
    /** @var array<string, object{minor_unit:int, display_decimals:int}> */
    private static array $currencies = [];

    /**
     * Format an amount for people: Money::format(1200000, 'COP', 'es_CO') => "$ 12.000".
     * Without a locale it uses the app locale plus the current school's country (es + CO => es_CO).
     */
    public static function format(int $amountMinor, string $currency, ?string $locale = null): string
    {
        $info = self::currency($currency);
        $formatter = new NumberFormatter(self::locale($locale), NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $info->display_decimals);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $info->display_decimals);
        $formatter->setAttribute(NumberFormatter::ROUNDING_MODE, NumberFormatter::ROUND_HALFUP);

        return $formatter->formatCurrency($amountMinor / (10 ** $info->minor_unit), $currency);
    }

    /**
     * Read an amount typed by a person, in that person's locale, and return minor units:
     * Money::parse('12.000,50', 'COP', 'es_CO') => 1200050. Currency symbols and spaces are ignored.
     *
     * @throws InvalidArgumentException when the text is not an amount or has more decimals than the
     *                                  currency allows.
     */
    public static function parse(string $input, string $currency, ?string $locale = null): int
    {
        $info = self::currency($currency);
        $symbols = new NumberFormatter(self::locale($locale), NumberFormatter::DECIMAL);
        $decimal = $symbols->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
        $grouping = $symbols->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL);

        $text = trim($input);
        $negative = str_starts_with($text, '-') || str_ends_with($text, '-');
        // Keep digits and the locale's separators; drop symbols, letters and spaces (incl. NBSP).
        $text = preg_replace('/[^0-9'.preg_quote($decimal.$grouping, '/').']/u', '', $text);
        $text = str_replace($grouping, '', $text);

        $parts = explode($decimal, $text);
        if ($text === '' || count($parts) > 2 || $parts[0].($parts[1] ?? '') === ''
            || ! ctype_digit($parts[0].($parts[1] ?? '0'))) {
            throw new InvalidArgumentException(__('money.invalid_amount'));
        }

        $fraction = $parts[1] ?? '';
        if (strlen($fraction) > $info->minor_unit) {
            throw new InvalidArgumentException(__('money.too_many_decimals', ['decimals' => $info->minor_unit]));
        }

        $minor = (int) (($parts[0] === '' ? '0' : $parts[0]).str_pad($fraction, $info->minor_unit, '0'));

        return $negative ? -$minor : $minor;
    }

    /** @return object{minor_unit:int, display_decimals:int} */
    public static function currency(string $code): object
    {
        return self::$currencies[$code] ??= (function () use ($code) {
            $row = DB::table('currencies')->where('code', $code)->first(['minor_unit', 'display_decimals']);
            if ($row === null) {
                throw new InvalidArgumentException("Unknown currency [{$code}].");
            }

            return (object) ['minor_unit' => (int) $row->minor_unit, 'display_decimals' => (int) $row->display_decimals];
        })();
    }

    public static function flushCache(): void
    {
        self::$currencies = [];
    }

    private static function locale(?string $locale): string
    {
        $locale ??= app()->getLocale();
        $country = app(CurrentSchool::class)->get()?->country_code;

        return (! str_contains($locale, '_') && $country) ? "{$locale}_{$country}" : $locale;
    }
}
