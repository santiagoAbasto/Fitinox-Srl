@extends('layouts.client')

@section('title', $product->name.' | Zona Clientes')

@section('content')
<section class="fitinox-content-1224 py-5 pb-[96px] sm:py-6">
    <nav aria-label="Migas de pan" class="flex flex-wrap gap-x-1 text-[12px] leading-[18px]">
        <button type="button" data-private-public-link class="font-bold hover:underline">Inicio</button><span>&gt;</span><a href="{{ route('client.products') }}" class="font-bold hover:underline">Productos</a><span>&gt;</span><a href="{{ route('client.products.category', $product->category) }}" class="font-bold hover:underline">{{ $product->category->name }}</a><span>&gt;</span><span>{{ $product->name }}</span>
    </nav>

    @php($images = array_slice(array_values(array_unique(array_filter(array_merge([$product->main_image], $product->gallery ?? [])))), 0, 3))
    <section class="mt-10 grid gap-10 min-[1224px]:mt-[76px] min-[1224px]:grid-cols-[600px_1fr] min-[1224px]:gap-[26px]">
        <div class="grid gap-3 min-[1224px]:grid-cols-[80px_1fr] min-[1224px]:gap-[24px]" data-client-gallery>
            <div class="order-2 flex gap-3 overflow-x-auto pb-1 min-[1224px]:order-1 min-[1224px]:block min-[1224px]:space-y-[10px] min-[1224px]:overflow-visible min-[1224px]:pb-0">
                @forelse($images as $image)
                    <button type="button" data-client-gallery-image="{{ Storage::url($image) }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" class="size-16 shrink-0 overflow-hidden rounded-[4px] border bg-white sm:size-[72px] min-[1224px]:size-[80px] {{ $loop->first ? 'border-2 border-[#1954b7]' : 'border-[#dedfe0]' }}"><img src="{{ Storage::url($image) }}" alt="" class="h-full w-full object-contain"></button>
                @empty
                    <div class="size-16 shrink-0 rounded-[4px] border border-[#dedfe0] bg-white sm:size-[72px] min-[1224px]:size-[80px]"><img src="{{ Storage::url('products/product-placeholder.svg') }}" alt="" class="h-full w-full object-contain"></div>
                @endforelse
            </div>
            <div class="order-1 h-[320px] overflow-hidden rounded-[4px] border border-[#dedfe0] bg-white sm:h-[440px] min-[1224px]:order-2 min-[1224px]:!h-[496px]"><div data-client-gallery-stage class="h-full w-full bg-contain bg-center bg-no-repeat" style="background-image:url('{{ Storage::url($product->main_image ?: 'products/product-placeholder.svg') }}')" role="img" aria-label="{{ $product->name }}"></div></div>
        </div>
        <div class="min-w-0 min-[1224px]:flex min-[1224px]:h-[496px] min-[1224px]:flex-col">
            <p class="text-[12px] font-bold text-[#1954b7]">{{ mb_strtoupper($product->category->name) }}</p>
            <h1 class="mt-4 border-b border-[#dedfe0] pb-4 text-[30px] leading-[1.2] font-medium text-[#132b3b] sm:text-[32px] min-[1224px]:mt-[25px] min-[1224px]:leading-[38px]">{{ $product->name }}</h1>
            @if($product->description)<div class="mt-5 max-h-[290px] overflow-y-auto pr-2 text-[16px] leading-[1.6]">{!! $product->description !!}</div>@endif
            <a href="{{ route('products.datasheet', $product) }}" target="_blank" class="mt-8 inline-flex h-[40px] w-[280px] items-center justify-center rounded-[7px] border border-[#132b3b] text-[13px] font-medium tracking-[.03em] text-[#132b3b] transition hover:bg-[#edf3f7] min-[1224px]:mt-auto">FICHA TÉCNICA</a>
        </div>
    </section>

    <section class="mt-14 sm:mt-16 min-[1224px]:mt-[80px]">
        <div class="overflow-x-auto">
            <table class="w-full table-fixed border-separate border-spacing-0 text-left" style="min-width: {{ max(0, 700 + ($characteristicColumns->count() * 80)) }}px">
                <thead class="h-[52px] bg-[#132b3b] text-center text-[12px] font-bold leading-[16px] text-white min-[1224px]:text-[16px] min-[1224px]:leading-[24px]">
                    <tr class="h-[52px]">
                        <th class="w-[120px] rounded-tl-[10px] px-2 text-left">Cod</th>
                        @foreach($characteristicColumns as $column)<th class="w-[80px] px-1">{{ $column['label'] }}</th>@endforeach
                        <th class="w-[75px] px-1">Precio</th><th class="w-[74px] px-1">Descuento</th>
                        <th class="w-[95px] px-1">Precio<br>con desc.</th><th class="w-[72px] px-1">Stock<br>físico</th>
                        <th class="w-[95px] px-1">Stock<br>en tránsito</th><th class="w-[82px] px-1">Cantidad</th>
                        <th class="w-[56px] rounded-tr-[10px]"><span class="sr-only">Agregar al carrito</span></th>
                    </tr>
                </thead>
                <tbody class="text-[14px] font-normal leading-[20px] text-[#262424]">
                    @forelse($product->variants as $variant)
                        @php($discount = (float) $client->discount_percent)
                        @php($discountLabel = rtrim(rtrim(number_format($discount, 2, '.', ''), '0'), '.'))
                        @php($listPrice = (float) ($variant->list_price ?? $variant->final_price ?? 0))
                        @php($finalPrice = round($listPrice * (1 - ($discount / 100)), 2))
                        <tr class="h-[109px] bg-white odd:bg-[#f5f5f5]">
                            <td class="border-b border-[#d8dcdd] px-2 py-0 break-words">{{ $variant->code }}</td>
                            @foreach($characteristicColumns as $column)<td class="border-b border-[#d8dcdd] px-1 py-0 text-center break-words">{{ $variant->characteristicValue($column['key']) ?: '—' }}</td>@endforeach
                            <td class="border-b border-[#d8dcdd] px-1 py-0 text-center">USD {{ number_format($listPrice, 2, ',', '.') }}</td>
                            <td class="border-b border-[#d8dcdd] px-1 py-0 text-center">{{ $discount ? '-'.$discountLabel.'%' : '—' }}</td>
                            <td class="border-b border-[#d8dcdd] px-1 py-0 text-center">USD {{ number_format($finalPrice, 2, ',', '.') }}</td>
                            <td class="border-b border-[#d8dcdd] px-1 py-0 text-center font-bold">{{ number_format((float) ($variant->physical_stock ?? 0), 0, '', '') }}</td>
                            <td class="border-b border-[#d8dcdd] px-1 py-0 text-center whitespace-pre-line">{{ $variant->transit_stock ?: '—' }}</td>
                            <td class="border-b border-[#d8dcdd] px-1 py-0">
                                <div data-quantity-control class="relative mx-auto h-[48px] w-[78px] rounded-[4px] border border-[#dedfe0] bg-white">
                                    <input form="add-variant-{{ $variant->id }}" data-quantity-input aria-label="Cantidad para {{ $variant->code }}" name="quantity" type="number" min="0" max="999" value="0" class="h-[46px] w-[76px] appearance-none bg-transparent pl-3 pr-8 text-center text-[15px] outline-none [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                    <div class="absolute right-[7px] top-[8px] flex flex-col gap-[4px]">
                                        <button type="button" data-quantity-step="1" aria-label="Aumentar cantidad" class="grid size-[14px] place-items-center rounded text-[#52636b] transition hover:bg-[#edf3f7] hover:text-[#1954b7]"><svg viewBox="0 0 14 14" fill="none" class="size-[14px]" aria-hidden="true"><path d="m3.5 8.75 3.5-3.5 3.5 3.5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                                        <button type="button" data-quantity-step="-1" aria-label="Disminuir cantidad" class="grid size-[14px] place-items-center rounded text-[#52636b] transition hover:bg-[#edf3f7] hover:text-[#1954b7]"><svg viewBox="0 0 14 14" fill="none" class="size-[14px]" aria-hidden="true"><path d="m3.5 5.25 3.5 3.5 3.5-3.5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                                    </div>
                                </div>
                            </td>
                            <td class="border-b border-[#d8dcdd] px-1 py-0 text-center"><form id="add-variant-{{ $variant->id }}" action="{{ route('client.cart.add', $variant) }}" method="POST">@csrf<button aria-label="Agregar {{ $variant->code }} al carrito" class="inline-flex size-[40px] items-center justify-center rounded-[12px] border border-[#1954b7] text-[#1954b7] transition hover:bg-[#edf3f7]"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 3h2l1.2 11.2a2 2 0 0 0 2 1.8h8.7a2 2 0 0 0 1.9-1.4L21 7H6M9 21h.01M17 21h.01" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button></form></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ 8 + $characteristicColumns->count() }}" class="border-b border-[#d8dcdd] px-4 py-14 text-center text-[#65747c]">Todavía no hay variantes publicadas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @if($related->isNotEmpty())<section class="pt-[80px]"><h2 class="text-[32px] font-medium text-[#132b3b]">Productos relacionados</h2><div class="mt-[32px] grid gap-[24px] sm:grid-cols-2 lg:grid-cols-4">@foreach($related as $item)<x-client-product-card :product="$item" />@endforeach</div></section>@endif
</section>
<script>
    document.querySelectorAll('[data-client-gallery]').forEach((gallery) => { const stage = gallery.querySelector('[data-client-gallery-stage]'); gallery.querySelectorAll('[data-client-gallery-image]').forEach((button) => button.addEventListener('click', () => { gallery.querySelectorAll('[data-client-gallery-image]').forEach((item) => { const active = item === button; item.setAttribute('aria-pressed', String(active)); item.classList.toggle('border-2', active); item.classList.toggle('border-[#1954b7]', active); item.classList.toggle('border-[#dedfe0]', !active); }); stage.style.backgroundImage = `url(${JSON.stringify(button.dataset.clientGalleryImage)})`; })); });
    document.addEventListener('click', (event) => { const button = event.target.closest('[data-quantity-step]'); if (!button) return; const input = button.closest('[data-quantity-control]')?.querySelector('[data-quantity-input]'); if (!input) return; input.value = Math.max(0, Math.min(999, (Number.parseInt(input.value || '0', 10) || 0) + (Number.parseInt(button.dataset.quantityStep || '0', 10) || 0))); });
</script>
@endsection
