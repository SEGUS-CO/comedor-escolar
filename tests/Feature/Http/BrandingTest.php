<?php

namespace Tests\Feature\Http;

use App\Support\Branding;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/** Settings → Identity and contact, the school look on every page, the QR sticker logo, user:set-password. */
class BrandingTest extends HttpTestCase
{
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Colegio Demostración Los Almendros', 'short_name' => 'CDA', 'motto' => 'Aprender juntos',
            'brand_primary_color' => '#0C1A40', 'brand_accent_color' => '#00bac7', 'brand_font' => 'NUNITO',
            'sticker_logo' => 'QR_CENTER', 'contact_phone' => '+57 300 000 0000', 'contact_email' => 'INFO@example.org',
            'contact_address' => 'Calle 1 # 2-3', 'website_url' => 'https://example.org',
            'portal_welcome' => 'Bienvenidos al comedor.', 'login_message' => 'Mensaje de prueba en el inicio de sesión.',
        ];
    }

    private function school(): object
    {
        return $this->lookup(fn () => DB::table('schools')->where('code', 'DEMO')->first());
    }

    public function test_the_admin_saves_identity_colors_contact_and_logo(): void
    {
        Storage::fake('public');
        $this->actingAs($this->user('admin@demo.comedor.test'));
        $this->get('/settings')->assertRedirect('/settings/identity');
        $this->get('/settings/identity')->assertOk()->assertSee(__('settings.identity.colors_title', [], 'es'));

        $logo = UploadedFile::fake()->image('logo.jpg', 1200, 400);
        $this->put('/settings/identity', $this->form(['logo' => $logo]))->assertRedirect('/settings/identity')
            ->assertSessionHas('status_message');

        $school = $this->school();
        $this->assertSame('CDA', $school->short_name);
        $this->assertSame('#0c1a40', $school->brand_primary_color);   // stored lowercase
        $this->assertSame('NUNITO', $school->brand_font);
        $this->assertSame('info@example.org', mb_strtolower($school->contact_email));
        $this->assertMatchesRegularExpression('#^branding/\d+/logo-[a-z0-9]{12}\.png$#', $school->logo_path);
        Storage::disk('public')->assertExists($school->logo_path);
        // Re-encoded as PNG and capped at 600 px.
        [$w, $h, $type] = getimagesizefromstring(Storage::disk('public')->get($school->logo_path));
        $this->assertSame([600, 200, IMAGETYPE_PNG], [$w, $h, $type]);

        // Every page carries the school's colors, font, short name and logo.
        $this->get('/students')->assertOk()
            ->assertSee('--font-brand: \'Nunito\'', false)
            ->assertSee($school->logo_path)
            ->assertSee('CDA');

        // A new logo replaces the old file; "remove" deletes it.
        $old = $school->logo_path;
        $this->put('/settings/identity', $this->form(['logo' => UploadedFile::fake()->image('l.png', 100, 100)]))->assertRedirect();
        Storage::disk('public')->assertMissing($old);
        $new = $this->school()->logo_path;
        $this->put('/settings/identity', $this->form(['remove_logo' => '1']))->assertRedirect();
        Storage::disk('public')->assertMissing($new);
        $this->assertNull($this->school()->logo_path);
    }

    public function test_bad_input_is_rejected(): void
    {
        Storage::fake('public');
        $this->actingAs($this->user('admin@demo.comedor.test'));
        $this->put('/settings/identity', $this->form(['brand_primary_color' => 'red']))->assertSessionHasErrors('brand_primary_color');
        $this->put('/settings/identity', $this->form(['website_url' => 'javascript:alert(1)']))->assertSessionHasErrors('website_url');
        $this->put('/settings/identity', $this->form(['brand_font' => 'COMIC']))->assertSessionHasErrors('brand_font');
        $this->put('/settings/identity', $this->form(['sticker_logo' => 'BIG']))->assertSessionHasErrors('sticker_logo');
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->put('/settings/identity', $this->form(['logo' => $svg]))->assertSessionHasErrors('logo');
        $this->assertNull($this->school()->short_name);
    }

    public function test_only_schools_manage_may_change_the_identity(): void
    {
        $this->actingAs($this->user('till@demo.comedor.test'));
        $this->get('/settings/identity')->assertForbidden();
        $this->put('/settings/identity', $this->form())->assertForbidden();
        $this->assertNull($this->school()->short_name);
    }

    public function test_the_login_page_shows_the_only_school_and_the_demo_banner(): void
    {
        $this->lookup(fn () => DB::table('schools')->where('code', 'DEMO')->update(['short_name' => 'CDA',
            'motto' => 'Aprender juntos', 'login_message' => 'Mensaje de prueba.', 'is_demo' => true]));
        $this->get('/login')->assertOk()
            ->assertSee('Colegio Demostración Los Almendros')->assertSee('Aprender juntos')->assertSee('Mensaje de prueba.')
            ->assertSee(__('app.demo_banner', [], 'es'));

        // With two active schools the login page cannot know which one: platform brand, no school data.
        $this->lookup(fn () => DB::table('schools')->insert(['code' => 'OTHER', 'name' => 'Otro Colegio', 'country_code' => 'CO',
            'currency_code' => 'COP', 'default_locale' => 'es', 'timezone' => 'America/Bogota']));
        $this->get('/login')->assertOk()->assertDontSee('Colegio Demostración Los Almendros')->assertDontSee('Mensaje de prueba.')
            ->assertSee('lang="en"', false)->assertSee(__('app.tagline', [], 'en'));
    }

    public function test_the_guardian_portal_shows_the_welcome_and_contact(): void
    {
        $this->lookup(fn () => DB::table('schools')->where('code', 'DEMO')->update(['portal_welcome' => 'Recargas de 7 a 8 am.',
            'contact_phone' => '+57 300 111 2222', 'website_url' => 'https://example.org']));
        $this->actingAs($this->user('guardian01@demo.comedor.test'));
        $this->get('/portal')->assertOk()->assertSee('Recargas de 7 a 8 am.')->assertSee('+57 300 111 2222')
            ->assertSee('href="tel:+573001112222"', false)->assertSee('example.org');
    }

    public function test_stickers_carry_the_logo_in_the_center_or_the_corner(): void
    {
        Storage::fake('public');
        $this->actingAs($this->user('admin@demo.comedor.test'));
        $this->put('/settings/identity', $this->form(['logo' => UploadedFile::fake()->image('l.png', 200, 200)]))->assertRedirect();
        $id = (int) $this->lookup(fn () => DB::table('students')->where('student_code', 'D0007')->value('id'));
        $this->post("/students/{$id}/qr", ['reason' => 'Lost planner', 'confirm' => 1])->assertRedirect();   // printable token
        $logo = $this->school()->logo_path;
        $print = fn () => $this->post('/qr/stickers', ['students' => [$id]])->assertOk();

        $print()->assertSee('class="logo"', false)->assertSee($logo);

        $this->lookup(fn () => DB::table('schools')->where('code', 'DEMO')->update(['sticker_logo' => 'CORNER']));
        $print()->assertSee('class="corner-logo"', false)->assertDontSee('class="logo"', false);

        $this->lookup(fn () => DB::table('schools')->where('code', 'DEMO')->update(['sticker_logo' => 'NONE']));
        $print()->assertDontSee($logo);
    }

    public function test_derived_shades_keep_white_text_readable_for_any_color(): void
    {
        // A dark pick is the button color itself; a light one is darkened.
        $this->assertSame('#0c1a40', Branding::hex(Branding::shades('#0c1a40')[700]));
        $this->assertNotSame('#00bac7', Branding::hex(Branding::shades('#00bac7')[700]));

        foreach (['#fcb736', '#00bac7', '#ffff00', '#8ec213', '#ffffff', '#000000', '#fe5c45', '#0c1a40', '#7f1d1d', '#047857'] as $hex) {
            $shades = Branding::shades($hex);
            foreach ([600, 700, 800, 900] as $s) {
                $this->assertGreaterThanOrEqual(4.5, Branding::contrast(Branding::hex($shades[$s]), '#ffffff'), "$hex shade $s");
            }
            $this->assertGreaterThanOrEqual(12.0, Branding::contrast(Branding::hex($shades[50]), '#000000'), "$hex shade 50");
        }
    }

    public function test_user_set_password_asks_twice_and_the_user_can_log_in(): void
    {
        $email = 'till@demo.comedor.test';
        $this->artisan('user:set-password', ['email' => 'nobody@example.org'])->assertFailed();
        $this->artisan('user:set-password', ['email' => $email])
            ->expectsQuestion(__('user_password.ask', ['email' => $email]), 'Nueva-Clave-2026')
            ->expectsQuestion(__('user_password.confirm'), 'otra-cosa')
            ->assertFailed();
        $this->artisan('user:set-password', ['email' => strtoupper($email)])
            ->expectsQuestion(__('user_password.ask', ['email' => $email]), 'Nueva-Clave-2026')
            ->expectsQuestion(__('user_password.confirm'), 'Nueva-Clave-2026')
            ->assertSuccessful();

        $hash = $this->lookup(fn () => DB::table('users')->where('email', $email)->value('password'));
        $this->assertTrue(Hash::check('Nueva-Clave-2026', $hash));
        $audit = $this->lookup(fn () => DB::table('audit_log')->where('table_name', 'users')->orderByDesc('id')->first());
        $this->assertSame('cli', $audit->user_login);
        $this->assertStringNotContainsString('password', (string) $audit->new_values);
    }
}
