@extends('layouts.client')

@section('title', 'Productos | Zona Clientes')

@section('content')
<section class="fitinox-content-1224 min-h-[620px] pt-[24px] pb-[96px]">
    <nav aria-label="Migas de pan" class="text-[14px] leading-[21px] text-[#35363a]">
        <button type="button" data-private-public-link class="font-semibold hover:underline">Inicio</button><span class="px-1">&gt;</span><span>Productos</span>
    </nav>

    @if($searchTerm !== '')
        <div class="mt-[58px]">
            <p class="text-[12px] font-bold text-[#1954b7]">RESULTADOS DE BÚSQUEDA</p>
            <div class="mt-2 flex flex-wrap items-end justify-between gap-4 border-b border-[#dedfe0] pb-4">
                <h1 class="text-[30px] font-medium leading-[38px] text-[#132b3b]">Productos para “{{ $searchTerm }}”</h1>
                <a href="{{ route('client.products') }}" class="text-[13px] font-semibold text-[#1954b7] hover:underline">Ver todas las categorías</a>
            </div>
            @if($searchResults->isNotEmpty())
                <div class="mt-8 grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach($searchResults as $product)<x-client-product-card :product="$product" />@endforeach
                </div>
            @else
                <div class="mt-8 rounded-[8px] border border-[#dedfe0] bg-[#f8fafb] px-6 py-12 text-center text-[14px] text-[#5b6267]">No encontramos productos para esa búsqueda.</div>
            @endif
        </div>
    @else
        <div class="mt-[58px] grid gap-[24px] sm:grid-cols-2 lg:grid-cols-4" aria-label="Categorías de productos">
            @forelse($categories as $category)<x-client-category-card :category="$category" />@empty
                <div class="col-span-full rounded-[8px] border border-[#dedfe0] bg-[#f8fafb] px-6 py-12 text-center text-[14px] text-[#5b6267]">Todavía no hay categorías publicadas.</div>
            @endforelse
        </div>
    @endif
</section>
@endsection
