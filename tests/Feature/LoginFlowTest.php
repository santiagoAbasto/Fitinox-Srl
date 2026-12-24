<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\FitinoxSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class LoginFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.turnstile.secret' => null, 'services.turnstile.site_key' => null]);
    }

    public function test_clients_have_no_login_page_and_guests_get_the_public_modal(): void
    {
        $this->get('/clientes/login')->assertNotFound();
        $this->get('/clientes')->assertRedirect('/?acceso=clientes');
        $this->get('/clientes/productos')->assertRedirect('/?acceso=clientes');
        $this->get('/admin/analytics')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertSee('ADMINISTRACIÓN')->assertDontSee('ZONA CLIENTES')
            ->assertSee('action="'.url('/admin/login').'"', false);
    }

    public function test_each_login_opens_its_own_session_and_logout_preserves_the_other(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $client = User::factory()->create(['role' => 'client', 'is_active' => true]);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertGuest('client');
        $this->get('/clientes')->assertRedirect('/?acceso=clientes');

        $this->post('/clientes', ['login' => $client->email, 'password' => 'password'])
            ->assertRedirect('/clientes');
        $this->assertAuthenticatedAs($client, 'client');
        $this->assertAuthenticatedAs($admin, 'web');
        $this->get('/clientes/productos')->assertOk();
        Auth::shouldUse('web');
        $this->get('/admin/login')->assertRedirect('/admin');

        $this->post('/clientes/salir')->assertRedirect('/');
        $this->assertGuest('client');
        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_an_admin_login_does_not_follow_a_client_intended_url(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->get('/clientes/productos')->assertRedirect('/?acceso=clientes');
        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/admin');
        $this->assertGuest('client');
    }

    public function test_wrong_account_type_keeps_existing_sessions_intact(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $client = User::factory()->create(['role' => 'client', 'is_active' => true]);
        $this->actingAs($admin, 'web')->actingAs($client, 'client');
        Auth::shouldUse('web');

        $this->post('/admin/login', ['email' => $client->email, 'password' => 'password'])
            ->assertRedirect('/admin/login')->assertSessionHasErrors('login');
        $this->assertAuthenticatedAs($admin, 'web');

        $this->from('/productos')->post('/clientes', ['login' => $admin->email, 'password' => 'password'])
            ->assertRedirect('/productos')->assertSessionHasErrors('login', null, 'clientLogin');
        $this->assertAuthenticatedAs($client, 'client');
    }

    public function test_client_login_errors_reopen_the_modal_on_the_public_page(): void
    {
        $this->seed(FitinoxSeeder::class);
        $this->from('/')->post('/clientes', ['login' => 'cliente@example.com', 'password' => 'incorrecta'])
            ->assertRedirect('/')->assertSessionHasErrors('login', null, 'clientLogin');
        $this->assertNull(session()->getOldInput('password'));
        $this->withCookie(config('session.cookie'), session()->getId())->get('/')->assertOk()
            ->assertSee('Los datos no corresponden a una cuenta habilitada para este acceso.')
            ->assertSee("getElementById('client-login-dialog')?.showModal()", false);

        // Nunca vuelve a una ruta protegida ni a otro dominio.
        $this->from('/clientes/productos')->post('/clientes', ['login' => 'x', 'password' => 'y'])->assertRedirect('/');
        $this->from('https://otro-sitio.test/')->post('/clientes', ['login' => 'x', 'password' => 'y'])->assertRedirect('/');
    }

    public function test_admin_login_errors_are_visible_on_the_admin_page(): void
    {
        $this->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'incorrecta'])
            ->assertRedirect('/admin/login')->assertSessionHasErrors('login');
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get('/admin/login')->assertOk()
            ->assertSee('Los datos no corresponden a una cuenta habilitada para este acceso.');
    }

    public function test_failed_verification_returns_a_visible_message_and_logs_the_exact_reason(): void
    {
        $this->seed(FitinoxSeeder::class);
        config(['services.turnstile.secret' => 'test-secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['timeout-or-duplicate']])]);
        Log::spy();

        $this->post('/admin/login', ['email' => 'a@example.com', 'password' => 'password', 'cf-turnstile-response' => 'token'])
            ->assertRedirect('/admin/login')->assertSessionHasErrors('form');
        $this->from('/')->post('/clientes', ['login' => 'a@example.com', 'password' => 'password', 'cf-turnstile-response' => 'token'])
            ->assertRedirect('/')->assertSessionHasErrors('form', null, 'clientLogin');
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get('/')->assertSee('La verificación de seguridad venció o no es válida.');
        $this->assertGuest('web');
        $this->assertGuest('client');
        Log::shouldHaveReceived('warning')->with('security.turnstile_rejected', \Mockery::on(
            fn ($context) => $context['reason'] === 'invalid_challenge:timeout-or-duplicate'
        ))->twice();
    }

    public function test_successful_client_verification_authenticates_only_the_client_guard(): void
    {
        config(['services.turnstile.secret' => 'test-secret', 'services.turnstile.hostname' => 'localhost']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response([
            'success' => true, 'hostname' => 'localhost', 'action' => 'login',
        ])]);
        $client = User::factory()->create(['role' => 'client', 'is_active' => true]);
        $this->post('/clientes', [
            'login' => $client->email, 'password' => 'password',
            'cf-turnstile-response' => 'test-valid-token',
        ])->assertRedirect('/clientes');
        $this->assertAuthenticatedAs($client, 'client');
        $this->assertGuest('web');
        Http::assertSentCount(1);
    }

    public function test_verification_accepts_the_domain_with_or_without_www(): void
    {
        config(['services.turnstile.secret' => 'test-secret', 'services.turnstile.hostname' => 'www.fittinox.com.ar']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response([
            'success' => true, 'hostname' => 'fittinox.com.ar', 'action' => 'login',
        ])]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->post('/admin/login', [
            'email' => $admin->email, 'password' => 'password',
            'cf-turnstile-response' => 'test-valid-token',
        ])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin, 'web');
    }

    public function test_a_misspelled_configured_hostname_does_not_block_logins_from_the_real_site(): void
    {
        config(['services.turnstile.secret' => 'test-secret', 'services.turnstile.hostname' => 'www.fitinox.com.ar']);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()
            ->push(['success' => true, 'hostname' => 'fittinox.com.ar', 'action' => 'login'])
            ->push(['success' => true, 'hostname' => 'sitio-ajeno.com', 'action' => 'login'])]);
        $client = User::factory()->create(['role' => 'client', 'is_active' => true]);
        $form = ['login' => $client->email, 'password' => 'password', 'cf-turnstile-response' => 'token'];

        $this->post('https://www.fittinox.com.ar/clientes', $form)->assertRedirect('https://www.fittinox.com.ar/clientes');
        $this->assertAuthenticatedAs($client, 'client');

        Auth::guard('client')->logout();
        $this->post('https://fittinox.com.ar/clientes', $form)->assertSessionHasErrors('form', null, 'clientLogin');
        $this->assertGuest('client');
    }

    public function test_modal_verifications_render_only_when_their_modal_opens(): void
    {
        $this->seed(FitinoxSeeder::class);
        config(['services.turnstile.site_key' => 'test-site-key']);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('data-action="login"', $html);
        $this->assertStringContainsString('data-action="registration"', $html);
        // Sin la clase cf-turnstile, Cloudflare no crea el desafío al cargar la página.
        $this->assertDoesNotMatchRegularExpression('/class="cf-turnstile[^"]*"[^>]*data-action="(login|registration)"/', $html);
    }

    public function test_registration_verification_errors_reopen_the_registration_modal(): void
    {
        $this->seed(FitinoxSeeder::class);
        config(['services.turnstile.secret' => 'test-secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

        $this->from('/')->post('/clientes/registro', [
            'name' => 'Ana', 'company' => 'ACME', 'phone' => '123', 'email' => 'ana@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123', 'cf-turnstile-response' => 'token',
        ])->assertRedirect('/')->assertSessionHasErrors('form', null, 'clientRegistration');
        $this->withCookie(config('session.cookie'), session()->getId())->get('/')
            ->assertSee("getElementById('client-register-dialog')?.showModal()", false);
    }
}
