<?php

namespace App\Support;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Look of the pages: the current school's identity, or (without a school context, e.g. the login page)
 * the only active school's through fn_public_branding(). Null fields fall back to the platform brand.
 *
 * Colors: the school picks ONE primary and ONE accent color; the 50..900 shades are derived here with
 * fixed lightness steps, so buttons (700) always keep white text readable whatever color was picked. A dark
 * pick that already passes WCAG AA with white text is used as-is for the buttons.
 */
final class Branding
{
    public const FONTS = ['FIGTREE', 'NUNITO', 'SYSTEM'];

    public const STICKER_LOGO = ['NONE', 'CORNER', 'QR_CENTER'];

    /** Platform colors (Tailwind emerald 600 / amber 500). */
    public const DEFAULT_PRIMARY = '#059669';

    public const DEFAULT_ACCENT = '#f59e0b';

    /** Saturation cap of each shade. */
    private const MAX_SATURATION = [50 => 0.9, 100 => 0.85, 200 => 0.8, 300 => 0.75, 400 => 0.7, 500 => 0.7, 600 => 0.8, 700 => 0.85, 800 => 0.85, 900 => 0.85];

    /** HSL lightness (%) of each shade. */
    private const LIGHTNESS = [50 => 96, 100 => 91, 200 => 82, 300 => 70, 400 => 57, 500 => 46, 600 => 38, 700 => 31, 800 => 25, 900 => 19];

    private function __construct(
        public readonly ?string $name,
        public readonly ?string $shortName,
        public readonly ?string $motto,
        public readonly ?string $logoPath,
        public readonly ?string $primary,
        public readonly ?string $accent,
        public readonly string $font,
        public readonly ?string $loginMessage,
        public readonly bool $isDemo,
        public readonly ?string $locale = null,
    ) {}

    public static function forSchool(?School $school): self
    {
        return new self($school?->name, $school?->short_name, $school?->motto, $school?->logo_path,
            $school?->brand_primary_color, $school?->brand_accent_color, $school?->brand_font ?? 'FIGTREE',
            $school?->login_message, (bool) $school?->is_demo, $school?->default_locale);
    }

    /** The current school, or the only active one (login page), or the platform brand. */
    public static function current(): self
    {
        $school = app(CurrentSchool::class)->get();
        if ($school !== null) {
            return self::forSchool($school);
        }
        $request = request();
        if ($request->attributes->has('public_branding')) {   // once per request (locale + layout)
            return $request->attributes->get('public_branding');
        }
        $request->attributes->set('public_branding', $branding = self::publicBranding());

        return $branding;
    }

    private static function publicBranding(): self
    {
        try {
            $row = DB::selectOne('SELECT * FROM fn_public_branding()');
        } catch (Throwable) {
            $row = null;   // database unreachable: the page still renders with the platform brand
        }
        if ($row === null) {
            return self::forSchool(null);
        }

        return new self($row->name, $row->short_name, $row->motto, $row->logo_path, $row->brand_primary_color,
            $row->brand_accent_color, $row->brand_font, $row->login_message, (bool) $row->is_demo, $row->default_locale);
    }

    public function logoUrl(): ?string
    {
        return $this->logoPath ? asset('storage/'.$this->logoPath) : null;   // same host as the page
    }

    public function logoFile(): ?string
    {
        return $this->logoPath && Storage::disk('public')->exists($this->logoPath)
            ? Storage::disk('public')->path($this->logoPath) : null;
    }

    /** `:root { --brand-50: r g b; ... }` for the Tailwind `brand` and `accent` colors. */
    public function cssVariables(): string
    {
        $vars = [];
        foreach (['brand' => $this->primary, 'accent' => $this->accent] as $prefix => $hex) {
            if ($hex === null) {
                continue;   // platform colors: the defaults in resources/css/app.css
            }
            foreach (self::shades($hex) as $shade => $rgb) {
                $vars[] = "--{$prefix}-{$shade}: ".implode(' ', $rgb).';';
            }
            $vars[] = "--{$prefix}-base: ".implode(' ', self::rgb($hex)).';';
        }
        $vars[] = '--font-brand: '.match ($this->font) {
            'NUNITO' => "'Nunito'",
            'SYSTEM' => 'system-ui',
            default => "'Figtree'",
        }.';';

        return ':root{'.implode('', $vars).'}';
    }

    /** @return array<int, array{int, int, int}> shade => [r, g, b] */
    public static function shades(string $hex): array
    {
        [$h, $s] = self::hsl(self::rgb($hex));
        $s = max($s, 0.35);   // very grey picks would give a dull UI; keep some color
        // A dark pick that already carries white text well (navy, wine...) IS the button color (700):
        // shift the dark half of the scale to it, so buttons show exactly the school's color.
        $exact = self::contrast($hex, '#ffffff') >= 4.5;
        $shift = $exact ? (int) round(self::hsl(self::rgb($hex))[2] * 100) - self::LIGHTNESS[700] : 0;
        $out = [];
        foreach (self::LIGHTNESS as $shade => $l) {
            if ($shade >= 500) {
                $l = max(4, $l + $shift);
            }
            $sat = min($s, self::MAX_SATURATION[$shade]);   // full saturation at mid lightness looks neon
            $rgb = self::fromHsl($h, $sat, $l / 100);
            // 600+ carry white text (buttons) and are used as text on white (links): WCAG AA 4.5:1, and 700
            // (the button) a little more so the 600 hover stays distinguishable. Yellows and cyans are light
            // at any given HSL lightness, so they are darkened until they pass.
            $min = $shade === 600 ? 4.5 : 5.5;
            while ($shade >= 600 && $l > 4 && self::contrast(self::hex($rgb), '#ffffff') < $min) {
                $rgb = self::fromHsl($h, $sat, --$l / 100);
            }
            $out[$shade] = $rgb;
        }
        if ($exact) {
            $out[700] = self::rgb($hex);
        }

        return $out;
    }

    /** WCAG contrast ratio between two colors. */
    public static function contrast(string $a, string $b): float
    {
        $lum = function (array $rgb): float {
            $c = array_map(fn ($v) => ($v /= 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $rgb);

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$x, $y] = [$lum(self::rgb($a)), $lum(self::rgb($b))];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** @return array{int, int, int} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    public static function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...$rgb);
    }

    /** @return array{float, float, float} hue 0..360, saturation 0..1, lightness 0..1 */
    private static function hsl(array $rgb): array
    {
        [$r, $g, $b] = array_map(fn ($v) => $v / 255, $rgb);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0.0, 0.0, $l];
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match ($max) {
            $r => fmod(($g - $b) / $d + ($g < $b ? 6 : 0), 6),
            $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h * 60, $s, $l];
    }

    /** @return array{int, int, int} */
    private static function fromHsl(float $h, float $s, float $l): array
    {
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0],
            $h < 120 => [$x, $c, 0],
            $h < 180 => [0, $c, $x],
            $h < 240 => [0, $x, $c],
            $h < 300 => [$x, 0, $c],
            default => [$c, 0, $x],
        };

        return [(int) round(($r + $m) * 255), (int) round(($g + $m) * 255), (int) round(($b + $m) * 255)];
    }
}
