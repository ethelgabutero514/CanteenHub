<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\MenuItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MenuController extends Controller
{
    /** Public menu for students: only items that are available and in stock. */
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
            ->map(fn ($c) => $this->categoryPayload($c))
            ->values();

        return response()->json(['data' => $data]);
    }

    /**
     * Staff/admin menu: EVERY item (including sold out) and every category (including empty ones),
     * so staff can restock sold-out foods and add a new food to an empty category.
     */
    public function staffIndex(): JsonResponse
    {
        $categories = Category::with(['menuItems' => fn ($q) => $q->orderBy('name')])
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $categories->map(fn ($c) => $this->categoryPayload($c))->values(),
        ]);
    }

    /** Add a new food (picture is an optional emoji). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'category_id' => 'required|exists:categories,id',
            'price'       => 'required|numeric|min:0|max:9999',
            'stock'       => 'required|integer|min:0|max:999',
            'emoji'       => 'nullable|string|max:16',
        ]);

        // forceFill: works even if these columns are not listed in MenuItem::$fillable
        $item = (new MenuItem)->forceFill($data + ['is_available' => true]);
        $item->save();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action'  => 'MENU_ITEM_CREATED',
            'details' => "{$item->name}, price {$item->price}, stock {$item->stock}",
        ]);

        return response()->json(['data' => $item], 201);
    }

    /** Add quantity to an item's stock. */
    public function restock(Request $request, MenuItem $item): JsonResponse
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:1|max:999',
        ]);

        $item->increment('stock', $data['quantity']);   // atomic, safe if two staff restock at once
        $item->refresh();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action'  => 'STOCK_RESTOCKED',
            'details' => "{$item->name} +{$data['quantity']} -> {$item->stock}",
        ]);

        return response()->json(['data' => $item]);
    }

    /** Edit a food item (name, price, emoji, availability). Logs price changes. */
    public function update(Request $request, MenuItem $item): JsonResponse
    {
        $data = $request->validate([
            'name'        => 'sometimes|required|string|max:100',
            'price'       => 'sometimes|required|numeric|min:0|max:9999',
            'emoji'       => 'nullable|string|max:16',
            'is_available'=> 'sometimes|required|boolean',
            'description' => 'nullable|string|max:255',
        ]);

        $oldPrice = $item->price;
        $item->fill($data);
        $item->save();

        $details = "{$item->name} updated";
        if (isset($data['price']) && $data['price'] != $oldPrice) {
            $details .= "; price {$oldPrice} -> {$data['price']}";

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action'  => 'MENU_ITEM_PRICE_CHANGED',
                'details' => $details,
            ]);
        } else {
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action'  => 'MENU_ITEM_UPDATED',
                'details' => $details,
            ]);
        }

        return response()->json(['data' => $item]);
    }

    private function categoryPayload(Category $c): array
    {
        return [
            'id'    => $c->id,
            'name'  => $c->name,
            'items' => $c->menuItems->map(fn ($i) => [
                'id'           => $i->id,
                'name'         => $i->name,
                'description'  => $i->description,
                'price'        => $i->price,
                'stock'        => $i->stock,
                'emoji'        => $i->emoji,
                'is_available' => (bool) $i->is_available,
            ])->values(),
        ];
    }
}