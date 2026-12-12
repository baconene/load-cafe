<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Inertia\Inertia;
use Inertia\Response;

class PromoEventPageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('PromoEventsPage', [
            'categories'      => Category::orderBy('name')->get(['id', 'name']),
            'products'        => Product::where('is_active', true)->with('category:id,name')->orderBy('name')
                ->get(['id', 'name', 'price', 'category_id'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'price' => (float) $p->price, 'category' => $p->category?->name]),
            'registrationUrl' => route('customer.register'),
        ]);
    }
}
