<?php

namespace App\Http\Controllers;

use App\Models\ClientOrder;
use App\Models\ClientPriceList;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\DeepLTranslationService;
use App\Mail\ClientOrderMail;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use App\Models\Setting;
use App\Rules\SecureUpload;
use App\Services\IntegrationOutbox;
use Illuminate\Support\Facades\Gate;

class ClientPortalController extends Controller
{
    private function client(Request $request)
    {
        return $request->user('client');
    }

    public function dashboard(Request $request)
    {
        return redirect()->route('client.products');
    }

    public function products(Request $request)
    {
        $client = $this->client($request);
        return view('client.products', [
            'client' => $client,
            'categories' => Category::query()
                ->where('is_active', true)
                ->whereNull('parent_id')
                ->orderBy('sort_order')
                ->get(),
            'searchResults' => $this->searchProducts((string) $request->string('q')),
            'searchTerm' => trim((string) $request->string('q')),
            'cartCount' => $this->cartCount($request),
        ]);
    }

    public function category(Request $request, Category $category)
    {
        abort_unless($category->is_active, 404);
        $client = $this->client($request);
        $category->loadMissing(['parent.parent']);

        $activeCategoryIds = [];
        $activeCategory = $category;
        while ($activeCategory) {
            $activeCategoryIds[] = $activeCategory->id;
            $activeCategory = $activeCategory->parent;
        }

        $categoryIds = [$category->id, ...$this->descendantIds($category)];
        $categoryPositions = array_flip($categoryIds);

        return view('client.category', [
            'client' => $client,
            'category' => $category,
            'categories' => Category::query()->where('is_active', true)->whereNull('parent_id')
                ->with(['children' => fn ($query) => $query->where('is_active', true)
                    ->with(['children' => fn ($children) => $children->where('is_active', true)])])
                ->orderBy('sort_order')->get(),
            'activeCategoryIds' => $activeCategoryIds,
            'childCategories' => Category::query()->where('is_active', true)->where('parent_id', $category->id)
                ->orderBy('sort_order')->get(),
            'products' => Product::query()->with('category')->where('is_active', true)
                ->whereIn('category_id', $categoryIds)
                ->orderBy('category_id')->orderBy('sort_order')->orderBy('id')->get()
                ->sortBy(fn (Product $product) => [$categoryPositions[$product->category_id] ?? PHP_INT_MAX, $product->sort_order, $product->id])
                ->values(),
            'cartCount' => $this->cartCount($request),
        ]);
    }

    public function showProduct(Request $request, Product $product)
    {
        abort_unless($product->is_active && $product->category?->is_active, 404);
        $client = $this->client($request);
        $product->load(['category', 'variants' => fn ($query) => $query->where('is_active', true)]);

        return view('client.product', [
            'client' => $client,
            'product' => $product,
            'characteristicColumns' => collect($product->variantCharacteristicColumns()),
            'related' => $product->relatedProducts()->with('category')->where('is_active', true)
                ->whereHas('category', fn ($query) => $query->where('is_active', true))->get(),
            'cartCount' => $this->cartCount($request),
        ]);
    }

    public function priceList(Request $request)
    {
        $client = $this->client($request);
        abort_unless($client->can_view_price_lists, 403);
        return view('client.price-list', [
            'client' => $client,
            'priceLists' => ClientPriceList::query()->where('is_active', true)->orderBy('sort_order')->orderByDesc('id')->get(),
            'cartCount' => $this->cartCount($request),
        ]);
    }

    public function cart(Request $request)
    {
        $client = $this->client($request);
        $items = $this->cartItems($request);
        return view('client.cart', ['client' => $client, 'items' => $items, 'cartCount' => $this->cartCount($request)]);
    }

    public function addToCart(Request $request, ProductVariant $variant)
    {
        $this->client($request);
        abort_unless($variant->is_active && $variant->product?->is_active && $variant->product?->category?->is_active, 404);
        $data = $request->validate(['quantity' => ['nullable', 'integer', 'min:0', 'max:999']]);
        $cart = $request->session()->get('fitinox_client_cart', []);
        $cart[$variant->id] = min(999, ($cart[$variant->id] ?? 0) + max(1, $data['quantity'] ?? 1));
        $request->session()->put('fitinox_client_cart', $cart);
        return back()->with('success', 'Producto agregado al carrito.');
    }

    public function updateCart(Request $request, ProductVariant $variant)
    {
        $this->client($request);
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:999']]);
        $cart = $request->session()->get('fitinox_client_cart', []);
        if ($data['quantity'] === 0) unset($cart[$variant->id]); else $cart[$variant->id] = $data['quantity'];
        $request->session()->put('fitinox_client_cart', $cart);
        return back()->with('success', 'Carrito actualizado.');
    }

    public function checkout(Request $request, IntegrationOutbox $outbox)
    {
        $client = $this->client($request);
        $items = $this->cartItems($request);
        abort_if($items->isEmpty(), 422, 'El carrito está vacío.');
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
            'delivery_method' => ['required', 'in:pickup,transport'],
            'transport_name' => ['nullable', 'string', 'max:120', 'required_if:delivery_method,transport'],
            'transport_address' => ['nullable', 'string', 'max:255'],
            'transport_phone' => ['nullable', 'string', 'max:60'],
            'delivery_destination' => ['nullable', 'string', 'max:255'],
            'attachment' => ['nullable', 'file', new SecureUpload(), 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:10240'],
        ]);
        $attachmentPath = $request->file('attachment')?->store('client-orders', 'local');

        $order = DB::transaction(function () use ($client, $items, $data, $attachmentPath) {
            $subtotal = $items->sum('list_total');
            $total = $items->sum('total');
            $order = ClientOrder::create([
                'user_id' => $client->id,
                'number' => 'FC-'.now()->format('Ymd').'-'.str_pad((string) (ClientOrder::max('id') + 1), 5, '0', STR_PAD_LEFT),
                'status' => 'received',
                'subtotal' => $subtotal,
                'discount_total' => $subtotal - $total,
                'total' => $total,
                'notes' => $data['notes'] ?? null,
                'delivery_method' => $data['delivery_method'],
                'transport_name' => $data['transport_name'] ?? null,
                'transport_address' => $data['transport_address'] ?? null,
                'transport_phone' => $data['transport_phone'] ?? null,
                'delivery_destination' => $data['delivery_destination'] ?? null,
                'attachment_path' => $attachmentPath,
            ]);
            foreach ($items as $item) {
                $order->items()->create([
                    'product_id' => $item['variant']->product_id,
                    'product_variant_id' => $item['variant']->id,
                    'product_name' => $item['variant']->product->name,
                    'code' => $item['variant']->code,
                    'quantity' => $item['quantity'],
                    'list_price' => $item['list_price'],
                    'discount_percent' => $item['discount'],
                    'unit_price' => $item['price'],
                    'line_total' => $item['total'],
                ]);
            }
            return $order;
        });
        $request->session()->forget('fitinox_client_cart');
        $outbox->order($order, 'order.created');
        try {
            $order->load('user', 'items');
            Mail::to($client->email)->send(new ClientOrderMail($order, 'client'));
            $recipient = Setting::where('key', 'email_sales')->value('value');
            if ($recipient) Mail::to($recipient)->send(new ClientOrderMail($order, 'team'));
        } catch (\Throwable $exception) { report($exception); }
        return redirect()->route('client.orders')->with('success', 'Pedido '.$order->number.' enviado correctamente.');
    }

    public function orders(Request $request)
    {
        $client = $this->client($request);
        return view('client.orders', ['client' => $client, 'orders' => $client->clientOrders()->with('items')->latest()->paginate(15), 'cartCount' => $this->cartCount($request)]);
    }

    public function showOrder(Request $request, ClientOrder $clientOrder)
    {
        $client = $this->client($request);
        Gate::authorize('view', $clientOrder);

        return view('client.order-document', [
            'client' => $client,
            'order' => $clientOrder->load('items'),
            'cartCount' => $this->cartCount($request),
        ]);
    }

    public function downloadOrder(Request $request, ClientOrder $clientOrder)
    {
        $client = $this->client($request);
        Gate::authorize('view', $clientOrder);
        $clientOrder->load('items');
        $locale = app()->getLocale();
        $translations = $this->pdfTranslations([
            ...$clientOrder->items->pluck('product_name')->all(),
            $clientOrder->notes,
        ], $locale);

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('client.order-pdf', [
            'client' => $client,
            'order' => $clientOrder,
            'logo' => $this->publicDataUri('figma/header-footer/header-logo.png'),
            'locale' => $locale,
            'translations' => $translations,
        ])->render());
        $pdf->setPaper('a4');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="pedido-'.strtolower($clientOrder->number).'.pdf"',
        ]);
    }

    public function viewPriceList(Request $request, ClientPriceList $clientPriceList)
    {
        abort_unless($this->client($request)->can_view_price_lists, 403);
        [$disk] = $this->priceListLocation($clientPriceList);

        $extension = strtolower(pathinfo($clientPriceList->file_path, PATHINFO_EXTENSION));
        $office = in_array($extension, ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf'], true);
        $host = $request->getHost();

        return view('client.price-list-viewer', [
            'client' => $this->client($request),
            'priceList' => $clientPriceList,
            'extension' => $extension,
            'office' => $office,
            'isLocal' => in_array($host, ['127.0.0.1', 'localhost', '::1'], true),
            'rawUrl' => route('client.price-list.stream', $clientPriceList),
            'downloadUrl' => route('client.price-list.download', $clientPriceList),
        ]);
    }

    public function downloadPriceList(Request $request, ClientPriceList $clientPriceList)
    {
        abort_unless($this->client($request)->can_view_price_lists, 403);
        [$disk] = $this->priceListLocation($clientPriceList);
        return Storage::disk($disk)->download($clientPriceList->file_path, $clientPriceList->name.'.'.pathinfo($clientPriceList->file_path, PATHINFO_EXTENSION));
    }

    public function streamPriceList(Request $request, ClientPriceList $clientPriceList)
    {
        abort_unless($this->client($request)->can_view_price_lists, 403);
        [$disk] = $this->priceListLocation($clientPriceList);
        $path = Storage::disk($disk)->path($clientPriceList->file_path);
        $mime = Storage::disk($disk)->mimeType($clientPriceList->file_path) ?: 'application/octet-stream';

        return response()->file($path, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    private function priceListLocation(ClientPriceList $clientPriceList): array
    {
        Gate::authorize('view', $clientPriceList);
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($clientPriceList->file_path)) return [$disk];
        }
        abort(404);
    }

    private function cartItems(Request $request)
    {
        $cart = $request->session()->get('fitinox_client_cart', []);
        $clientDiscount = (float) $this->client($request)->discount_percent;

        return ProductVariant::with('product.category')->whereIn('id', array_keys($cart))->where('is_active', true)->get()->map(function ($variant) use ($cart, $clientDiscount) {
            $listPrice = (float) ($variant->list_price ?? $variant->final_price ?? 0);
            $price = round($listPrice * (1 - ($clientDiscount / 100)), 2);
            $quantity = (int) $cart[$variant->id];
            return ['variant' => $variant, 'quantity' => $quantity, 'list_price' => $listPrice, 'price' => $price, 'discount' => $clientDiscount, 'list_total' => $listPrice * $quantity, 'total' => $price * $quantity];
        });
    }

    private function cartCount(Request $request): int { return array_sum($request->session()->get('fitinox_client_cart', [])); }

    private function descendantIds(Category $category): array
    {
        $ids = [];
        $pending = [$category->id];
        while ($pending) {
            $children = Category::query()->whereIn('parent_id', $pending)->orderBy('sort_order')->pluck('id')->all();
            $pending = array_values(array_diff($children, $ids));
            $ids = array_values(array_unique(array_merge($ids, $pending)));
        }

        return $ids;
    }

    private function searchProducts(string $term)
    {
        $term = trim($term);
        if ($term === '') return collect();

        return Product::query()->with('category')->where('is_active', true)
            ->whereHas('category', fn ($category) => $category->where('is_active', true))
            ->where(function ($query) use ($term) {
                $query->where('name', 'like', "%{$term}%")
                    ->orWhere('sku', 'like', "%{$term}%")
                    ->orWhereHas('variants', fn ($variants) => $variants->where('is_active', true)->where('code', 'like', "%{$term}%"));
            })
            ->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * Los PDF se renderizan directamente con Dompdf y no atraviesan el
     * middleware HTML. Por eso traducimos los campos administrables antes de
     * construir la vista, usando la misma caché/API DeepL de la web pública.
     */
    private function pdfTranslations(array $texts, string $locale): array
    {
        if ($locale !== 'en') return [];

        return app(DeepLTranslationService::class)->translateMany(array_filter(
            $texts,
            fn ($text) => is_string($text) && trim($text) !== ''
        ));
    }

    private function publicDataUri(string $path): ?string
    {
        $absolute = public_path('storage/'.$path);
        if (! is_file($absolute)) return null;

        return 'data:'.mime_content_type($absolute).';base64,'.base64_encode(file_get_contents($absolute));
    }
}
