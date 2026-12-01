@extends('layouts.client')

@section('title', $category->name.' | Zona Clientes')

@section('content')
@if(!$category->parent_id && $childCategories->isNotEmpty())
    <section class="fitinox-content-1224 min-h-[620px] pt-[24px] pb-[96px]">
        <nav aria-label="Migas de pan" class="text-[14px] leading-[21px] text-[#35363a]"><button type="button" data-private-public-link class="font-semibold hover:underline">Inicio</button><span class="px-1">&gt;</span><a href="{{ route('client.products') }}" class="font-semibold hover:underline">Productos</a><span class="px-1">&gt;</span><span>{{ $category->name }}</span></nav>
        <div class="mt-[58px] grid gap-[24px] sm:grid-cols-2 lg:grid-cols-4" aria-label="Subcategorías de {{ $category->name }}">@foreach($childCategories as $childCategory)<x-client-category-card :category="$childCategory" />@endforeach</div>
    </section>
@else
    <section class="fitinox-content-1224 min-h-[620px] pt-[24px] pb-[96px]">
        <nav aria-label="Migas de pan" class="flex flex-wrap gap-x-1 text-[14px] leading-[21px] text-[#35363a]"><button type="button" data-private-public-link class="font-semibold hover:underline">Inicio</button><span>&gt;</span><a href="{{ route('client.products') }}" class="font-semibold hover:underline">Productos</a><span>&gt;</span><span>{{ $category->name }}</span></nav>
        <div class="mt-[58px] grid gap-[24px] lg:grid-cols-[288px_1fr]">
            <aside class="w-full max-w-[288px]" aria-label="Categorías de productos">
                <h1 class="text-[20px] leading-[30px] font-medium text-[#132b3b]">PRODUCTOS</h1><div class="mt-[10px] h-px w-full bg-[#dedfe0]"></div>
                <div class="mt-[4px]" data-client-product-accordion>
                    @foreach($categories as $item)
                        @php($isActiveBranch = in_array($item->id, $activeCategoryIds, true))
                        <section class="border-b border-[#dedfe0]" data-accordion-item>
                            <div class="flex min-h-[32px] items-center justify-between gap-3"><a href="{{ route('client.products.category', $item) }}" class="min-w-0 flex-1 text-[16px] leading-[32px] text-[#132b3b] {{ $isActiveBranch ? 'font-semibold' : '' }}">{{ $item->name }}</a><button type="button" class="flex size-[32px] shrink-0 items-center justify-center text-[#132b3b]" aria-expanded="{{ $isActiveBranch ? 'true' : 'false' }}" data-accordion-trigger><span class="sr-only">Mostrar opciones de {{ $item->name }}</span><svg class="size-[18px] transition-transform {{ $isActiveBranch ? 'rotate-180' : '' }}" viewBox="0 0 18 18" fill="none"><path d="M4.5 6.75L9 11.25L13.5 6.75" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"/></svg></button></div>
                            <div class="{{ $isActiveBranch ? 'block' : 'hidden' }} mt-[2px] pb-[10px]" data-accordion-panel>
                                @foreach($item->children as $child)
                                    @php($isChildActive = in_array($child->id, $activeCategoryIds, true))
                                    <div class="pl-[10px]"><a href="{{ route('client.products.category', $child) }}" class="block text-[14px] leading-[28px] hover:text-[#1954b7] {{ $isChildActive ? 'font-bold text-[#132b3b]' : 'text-[#35363a]' }}">{{ $child->name }}</a>@if($child->children->isNotEmpty())<div class="border-l border-[#dedfe0] pl-[12px]">@foreach($child->children as $grandchild)<a href="{{ route('client.products.category', $grandchild) }}" class="block text-[13px] leading-[26px] hover:text-[#1954b7] {{ $grandchild->id === $category->id ? 'font-semibold text-[#1954b7]' : 'text-[#5b6267]' }}">{{ $grandchild->name }}</a>@endforeach</div>@endif</div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            </aside>
            <main class="min-w-0">@if($products->isNotEmpty())<div class="grid content-start gap-[24px] sm:grid-cols-2 xl:grid-cols-3" aria-label="Productos de {{ $category->name }}">@foreach($products as $product)<x-client-product-card :product="$product" />@endforeach</div>@else<div class="rounded-[8px] border border-[#dedfe0] bg-[#f8fafb] px-6 py-10 text-center text-[14px] text-[#5b6267]">Todavía no hay productos publicados en esta categoría.</div>@endif</main>
        </div>
    </section>
    <script>
        document.querySelectorAll('[data-client-product-accordion]').forEach((accordion) => accordion.querySelectorAll('[data-accordion-trigger]').forEach((trigger) => trigger.addEventListener('click', () => { const item = trigger.closest('[data-accordion-item]'); const willOpen = trigger.getAttribute('aria-expanded') !== 'true'; accordion.querySelectorAll('[data-accordion-trigger]').forEach((other) => { other.setAttribute('aria-expanded', 'false'); other.querySelector('svg')?.classList.remove('rotate-180'); other.closest('[data-accordion-item]').querySelector('[data-accordion-panel]')?.classList.add('hidden'); }); if (willOpen) { trigger.setAttribute('aria-expanded', 'true'); trigger.querySelector('svg')?.classList.add('rotate-180'); item.querySelector('[data-accordion-panel]')?.classList.remove('hidden'); }})));
    </script>
@endif
@endsection
