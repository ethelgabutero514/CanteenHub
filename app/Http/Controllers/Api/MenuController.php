<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

class MenuController extends Controller
{
    public function index(): JsonResponse
    {
        $categories = Category::with(['menuItems' => fn ($q) => $q
                ->where('is_available', true)
                ->where('stock', '>', 0)
                ->orderBy('name')])
            ->orderBy('name')
            ->get();

        $data = $categories
            ->filter(fn ($c) => $c->menuItems->isNotEmpty())
            ->map(fn ($c) => [
                'id'    => $c->id,
                'name'  => $c->name,
                'items' => $c->menuItems->map(fn ($i) => [
                    'id'          => $i->id,
                    'name'        => $i->name,
                    'description' => $i->description,
                    'price'       => $i->price,
                    'stock'       => $i->stock,
                ])->values(),
            ])
            ->values();

        return response()->json(['data' => $data]);
    }
}