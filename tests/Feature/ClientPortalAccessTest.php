<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ClientPortalAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_without_price_list_permission_cannot_open_private_price_lists(): void
    {
        $client = User::factory()->create([
            'role' => 'client',
            'is_active' => true,
            'can_view_price_lists' => false,
        ]);

        $this->actingAs($client, 'client')
            ->get('/clientes/lista-de-precios')
            ->assertForbidden();
    }

    public function test_cart_displays_the_real_discount_and_requires_a_transport_name_only_for_transport_delivery(): void
    {
        $client = User::factory()->create([
            'role' => 'client',
            'is_active' => true,
            'discount_percent' => 30,
        ]);
        $variant = $this->variant(['physical_stock' => 891]);

        $this->actingAs($client, 'client')
            ->withSession(['fitinox_client_cart' => [$variant->id => 1]])
            ->get('/clientes/carrito')
            ->assertOk()
            ->assertSee('-30%')
            ->assertSee('891')
            ->assertDontSee('891.000')
            ->assertDontSee('Otros impuestos');

        $this->actingAs($client, 'client')
            ->withSession(['fitinox_client_cart' => [$variant->id => 1]])
            ->post('/clientes/pedidos', ['delivery_method' => 'transport'])
            ->assertSessionHasErrors('transport_name')
            ->assertSessionDoesntHaveErrors(['transport_address', 'transport_phone', 'delivery_destination']);
    }

    public function test_administrator_and_client_guards_can_coexist_in_the_same_browser_session(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $client = User::factory()->create(['role' => 'client', 'is_active' => true]);

        $this->actingAs($admin)
            ->actingAs($client, 'client');
        // actingAs() cambia el guard por defecto sólo en el test; el navegador
        // real conserva `web` como default y el middleware de clientes pide el
        // guard explícito `client`.
        Auth::shouldUse('web');

        $this->get('/admin/zona-clientes')->assertOk();

        $this->get('/clientes/productos')->assertOk();
    }

    public function test_logging_into_the_client_zone_does_not_log_out_an_administrator(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => Hash::make('admin-password'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        $client = User::factory()->create([
            'email' => 'cliente@example.com',
            'password' => Hash::make('client-password'),
            'role' => 'client',
            'is_active' => true,
        ]);

        $this->post('/admin/login', ['email' => $admin->email, 'password' => 'admin-password'])
            ->assertRedirect('/admin');

        $this->post('/admin/login', ['login' => $client->email, 'password' => 'client-password', 'access' => 'client'])
            ->assertRedirect('/clientes');

        $this->get('/admin/analytics')->assertOk();
        $this->get('/clientes/productos')->assertOk();
    }

    public function test_logged_in_administrator_is_sent_to_the_admin_panel_not_the_public_home_when_opening_login_url(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->get('/admin/login')
            ->assertRedirect('/admin');
    }

    public function test_private_catalog_follows_the_category_product_and_variant_flow(): void
    {
        $client = User::factory()->create(['role' => 'client', 'is_active' => true, 'discount_percent' => 2]);
        $parent = Category::create(['name' => 'Accesorios', 'slug' => 'accesorios', 'is_active' => true]);
        $category = Category::create(['parent_id' => $parent->id, 'name' => 'Conectores', 'slug' => 'conectores', 'is_active' => true]);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Recto macho', 'slug' => 'recto-macho', 'is_active' => true]);
        ProductVariant::create([
            'product_id' => $product->id,
            'code' => 'RM-001',
            'list_price' => 100,
            'is_active' => true,
            'characteristics' => [
                'calidad' => ['label' => 'Calidad', 'value' => 'AISI 316'],
                'diametro_tubo' => ['label' => 'ø Tubo', 'value' => '1/8\"'],
                'rosca_1' => ['label' => 'Rosca 1', 'value' => '1/4\"'],
                'marca' => ['label' => 'Marca', 'value' => 'AJA-LOCK'],
            ],
        ]);

        $this->actingAs($client, 'client')
            ->get('/clientes/productos')
            ->assertOk()
            ->assertSee('Accesorios');

        $this->actingAs($client, 'client')
            ->get('/clientes/productos/categoria/conectores')
            ->assertOk()
            ->assertSee('Recto macho');

        $this->actingAs($client, 'client')
            ->get('/clientes/productos/recto-macho')
            ->assertOk()
            ->assertSee('RM-001')
            ->assertSeeInOrder(['Cod', 'Calidad', 'ø Tubo', 'Rosca 1', 'Marca', 'Precio'])
            ->assertSee('Agregar RM-001 al carrito');

        $this->get('/productos/recto-macho')
            ->assertOk()
            ->assertSeeInOrder(['Código', 'Calidad', 'ø Tubo', 'Rosca 1', 'Marca']);
    }

    private function variant(array $attributes = []): ProductVariant
    {
        $category = Category::create(['name' => 'Clientes', 'slug' => 'clientes', 'is_active' => true]);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Filtro de prueba', 'slug' => 'filtro-prueba', 'is_active' => true]);

        return ProductVariant::create(array_merge(['product_id' => $product->id, 'code' => 'CLI-001', 'list_price' => 100, 'is_active' => true], $attributes));
    }
}
