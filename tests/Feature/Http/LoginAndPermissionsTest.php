<?php

namespace Tests\Feature\Http;

class LoginAndPermissionsTest extends HttpTestCase
{
    public function test_admin_logs_in_and_lands_on_the_dashboard(): void
    {
        $this->post('/login', ['email' => 'admin@demo.comedor.test', 'password' => self::PASSWORD])->assertRedirect('/home');
        $this->assertAuthenticated();
        $this->get('/home')->assertRedirect(route('dashboard'));
        $this->get('/dashboard')->assertOk()->assertSee(__('dashboard.meals_today', [], 'es'));
    }

    public function test_cashier_lands_on_the_pos(): void
    {
        $this->post('/login', ['email' => 'till@demo.comedor.test', 'password' => self::PASSWORD]);
        $this->get('/home')->assertRedirect(route('pos.index'));
        $this->get('/pos')->assertOk()->assertSee(__('pos.ready_title', [], 'es'));
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->post('/login', ['email' => 'admin@demo.comedor.test', 'password' => 'nope'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_cashier_cannot_reach_management_screens(): void
    {
        $this->actingAs($this->user('till@demo.comedor.test'));
        $this->get('/dashboard')->assertForbidden();
        $this->get('/students/create')->assertForbidden();
        $this->get('/qr/stickers')->assertForbidden();
        if (\Route::has('settings.index')) {
            $this->get(route('settings.index'))->assertForbidden();
        }
    }

    public function test_guardian_cannot_reach_staff_screens(): void
    {
        $this->actingAs($this->user('guardian01@demo.comedor.test'));
        foreach (['/dashboard', '/pos', '/students', '/top-ups'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_language_selector_switches_to_english(): void
    {
        $this->actingAs($this->user('admin@demo.comedor.test'));
        $this->post('/locale', ['locale' => 'en'])->assertRedirect();
        $this->get('/dashboard')->assertOk()->assertSee(__('dashboard.meals_today', [], 'en'));
    }
}
