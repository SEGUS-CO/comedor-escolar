<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Every translation key exists in every supported language, and views have no hand-written text. */
class TranslationsTest extends TestCase
{
    private const LOCALES = ['en', 'es'];

    private static function keys(array $array, string $prefix = ''): array
    {
        $keys = [];
        foreach ($array as $key => $value) {
            $keys = array_merge($keys, is_array($value) ? self::keys($value, "{$prefix}{$key}.") : ["{$prefix}{$key}"]);
        }

        return $keys;
    }

    public function test_all_languages_have_the_same_files_and_keys(): void
    {
        $base = dirname(__DIR__, 2).'/lang';
        $files = array_map('basename', glob("{$base}/en/*.php"));
        $this->assertNotEmpty($files);

        foreach (self::LOCALES as $locale) {
            $this->assertEqualsCanonicalizing($files, array_map('basename', glob("{$base}/{$locale}/*.php")), "Files differ in lang/{$locale}");
        }
        foreach ($files as $file) {
            $reference = self::keys(require "{$base}/en/{$file}");
            foreach (self::LOCALES as $locale) {
                $this->assertEqualsCanonicalizing($reference, self::keys(require "{$base}/{$locale}/{$file}"), "Keys differ in lang/{$locale}/{$file}");
            }
        }
    }

    public function test_views_contain_no_hand_written_text(): void
    {
        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views'));
        foreach ($views as $view) {
            if (! str_ends_with($view->getFilename(), '.blade.php')) {
                continue;
            }
            $text = file_get_contents($view->getPathname());
            $text = preg_replace('/\{\{--.*?--\}\}|\{\{.*?\}\}|\{!!.*?!!\}/s', '', $text);   // Blade echoes/comments
            $text = preg_replace('/<(script|style)\b.*?<\/\1>/is', '', $text);
            $text = preg_replace('/@php\b(?!\s*\().*?@endphp/s', '', $text);             // @php ... @endphp blocks
            // Blade directives with (nested) arguments, e.g. @selected(old('x', $u->x) === $c), then bare ones
            $text = preg_replace('/@\w+\s*\((?:[^()]|\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\))*\)/s', '', $text);
            $text = preg_replace('/@\w+/', '', $text);
            $text = preg_replace('/<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/s', '', $text);   // tags (quoted attributes may contain ">")
            // Punctuation and separators (#, ·, —) are fine; any LETTER left outside __() is not.
            $left = trim(html_entity_decode($text));
            $this->assertDoesNotMatchRegularExpression('/\p{L}/u', $left, "Hand-written text in {$view->getPathname()}: {$left}");
        }
    }
}
