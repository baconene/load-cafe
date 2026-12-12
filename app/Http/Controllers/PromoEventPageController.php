<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Inertia\Inertia;
use Inertia\Response;

class PromoEventPageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('PromoEventsPage', [
            'categories'      => Category::orderBy('name')->get(['id', 'name']),
            'registrationUrl' => route('customer.register'),
        ]);
    }
}
