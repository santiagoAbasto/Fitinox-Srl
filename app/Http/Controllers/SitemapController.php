<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $pages = [
            ['path' => '/', 'priority' => '1.0', 'changefreq' => 'weekly'],
            ['path' => '/nosotros', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['path' => '/productos', 'priority' => '0.9', 'changefreq' => 'weekly'],
            ['path' => '/descargas', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['path' => '/calidad', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['path' => '/videos', 'priority' => '0.5', 'changefreq' => 'monthly'],
            ['path' => '/distribuidores', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['path' => '/presupuesto', 'priority' => '0.5', 'changefreq' => 'monthly'],
            ['path' => '/contacto', 'priority' => '0.5', 'changefreq' => 'monthly'],
        ];

        $categories = Category::query()
            ->where('is_active', true)
            ->select(['slug', 'updated_at'])
            ->orderBy('id')
            ->get();

        $products = Product::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->where('is_active', true))
            ->select(['slug', 'updated_at'])
            ->orderBy('id')
            ->get();

        return response()->view('sitemap.index', compact('pages', 'categories', 'products'), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
