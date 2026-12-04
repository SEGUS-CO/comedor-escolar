<?php

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use App\Models\School;
use App\Models\User;
use App\Support\CurrentSchool;
use Tests\TestCase;

class SetLocaleTest extends TestCase
{
    public function test_user_locale_wins(): void
    {
        $this->assertSame('es', SetLocale::resolve(new User(['locale' => 'es']), new School(['default_locale' => 'en'])));
    }

    public function test_school_default_when_user_has_none(): void
    {
        $this->assertSame('es', SetLocale::resolve(new User(['locale' => null]), new School(['default_locale' => 'es'])));
    }

    public function test_english_when_nothing_is_set(): void
    {
        $this->assertSame('en', SetLocale::resolve(null, null));
    }

    public function test_regional_variant_falls_back_to_its_language(): void
    {
        $this->assertSame('es', SetLocale::resolve(new User(['locale' => 'es_CO']), null));
    }

    public function test_unsupported_locale_is_skipped(): void
    {
        $this->assertSame('es', SetLocale::resolve(new User(['locale' => 'fr']), new School(['default_locale' => 'es'])));
        $this->assertSame('en', SetLocale::resolve(new User(['locale' => 'fr']), null));
    }

    public function test_pages_are_rendered_in_the_school_language(): void
    {
        app(CurrentSchool::class)->set(new School(['default_locale' => 'es']));
        $this->get('/login')->assertOk()->assertSee(__('app.tagline', [], 'es'))->assertSee('lang="es"', false);
    }

    public function test_the_login_page_speaks_the_language_of_the_only_school(): void
    {
        // The test seed has one school, in Spanish. With several, English (BrandingTest).
        $this->get('/login')->assertOk()->assertSee('lang="es"', false)->assertSee(__('app.tagline', [], 'es'));
    }
}
