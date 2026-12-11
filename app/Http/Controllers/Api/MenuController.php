<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\MenuItem;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MenuController extends Controller
{
    private const IMAGE_DIR       = 'uploads/menu';   // inside /public
    private const IMAGE_MAX_BYTES = 2 * 1024 * 1024;  // 2 MB after decoding
    private const IMAGE_MAX_SIDE  = 4000;             // pixels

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

    /** Add a new food (picture is an optional photo and/or emoji). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'category_id' => 'required|exists:categories,id',
            'price'       => 'required|numeric|min:0|max:9999',
            'stock'       => 'required|integer|min:0|max:999',
            'emoji'       => 'nullable|string|max:16',
            'image'       => 'nullable|string|max:3000000',
        ]);

        $image = $data['image'] ?? null;
        unset($data['image']);

        // forceFill: works even if these columns are not listed in MenuItem::$fillable
        $item = (new MenuItem)->forceFill($data + ['is_available' => true]);

        if ($image) {
            $item->image_path = $this->saveImage($image);
        }

        $item->save();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action'  => 'MENU_ITEM_CREATED',
            'details' => "{$item->name}, price {$item->price}, stock {$item->stock}" . ($image ? ', with photo' : ''),
        ]);

        return response()->json(['data' => $this->itemPayload($item)], 201);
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

    /** Edit a food item (name, price, emoji, photo, availability). Logs price changes. */
    public function update(Request $request, MenuItem $item): JsonResponse
    {
        $data = $request->validate([
            'name'         => 'sometimes|required|string|max:100',
            'price'        => 'sometimes|required|numeric|min:0|max:9999',
            'emoji'        => 'nullable|string|max:16',
            'is_available' => 'sometimes|required|boolean',
            'description'  => 'nullable|string|max:255',
            'image'        => 'nullable|string|max:3000000',
            'remove_image' => 'sometimes|boolean',
        ]);

        $newImage    = $data['image'] ?? null;
        $removeImage = (bool) ($data['remove_image'] ?? false);
        unset($data['image'], $data['remove_image']);

        $oldPrice = $item->price;
        $oldPath  = $item->image_path;
        $item->fill($data);

        $photoChanged = false;

        if ($newImage) {
            $item->image_path = $this->saveImage($newImage);
            $photoChanged = true;
        } elseif ($removeImage && $oldPath) {
            $item->image_path = null;
            $photoChanged = true;
        }

        $item->save();

        // delete the old file only after the database has been updated
        if ($photoChanged) {
            $this->deleteImage($oldPath);
        }

        $details = "{$item->name} updated";
        if ($photoChanged) {
            $details .= $newImage ? '; photo replaced' : '; photo removed';
        }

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

        return response()->json(['data' => $this->itemPayload($item)]);
    }

    /** Delete a food. If it is already part of past orders the database may refuse, so we explain instead of crashing. */
    public function destroy(Request $request, MenuItem $item): JsonResponse
    {
        $id   = $item->id;
        $name = $item->name;
        $path = $item->image_path;

        try {
            $item->delete();
        } catch (QueryException $e) {
            throw ValidationException::withMessages([
                'item' => "{$name} is part of past orders and cannot be deleted. Open Edit and untick \"Available for ordering\" to hide it instead.",
            ]);
        }

        $this->deleteImage($path);   // only after the row is really gone

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action'  => 'MENU_ITEM_DELETED',
            'details' => "{$name} (#{$id}) deleted",
        ]);

        return response()->json(['message' => 'Deleted']);
    }

    /**
     * Saves a photo sent as a data URL and returns its path (relative to /public).
     * The real file type is checked from the bytes, never from the name or the header.
     */
    private function saveImage(string $dataUrl): string
    {
        $comma = strpos($dataUrl, ',');
        $head  = $comma === false ? '' : substr($dataUrl, 0, $comma);

        if (! in_array($head, ['data:image/jpeg;base64', 'data:image/png;base64', 'data:image/webp;base64'], true)) {
            $this->imageError('The photo must be a JPG, PNG or WebP image.');
        }

        $bytes = base64_decode(substr($dataUrl, $comma + 1), true);

        if ($bytes === false || $bytes === '' || strlen($bytes) > self::IMAGE_MAX_BYTES) {
            $this->imageError('The photo is invalid or larger than 2 MB.');
        }

        $info  = @getimagesizefromstring($bytes);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

        if (! $info || ! isset($types[$info[2]]) || $info[0] > self::IMAGE_MAX_SIDE || $info[1] > self::IMAGE_MAX_SIDE) {
            $this->imageError('The file is not a valid JPG, PNG or WebP image (max 4000 px).');
        }

        $dir = public_path(self::IMAGE_DIR);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        // random name made by the server: the uploaded file name is never used
        $name = bin2hex(random_bytes(16)) . '.' . $types[$info[2]];

        if (file_put_contents($dir . DIRECTORY_SEPARATOR . $name, $bytes) === false) {
            $this->imageError('Could not save the photo. Try again.');
        }

        return self::IMAGE_DIR . '/' . $name;
    }

    /** Deletes a photo, but only ever inside our own upload folder. */
    private function deleteImage(?string $path): void
    {
        if (! $path || ! str_starts_with($path, self::IMAGE_DIR . '/') || str_contains($path, '..')) {
            return;
        }

        $full = public_path($path);

        if (is_file($full)) {
            @unlink($full);
        }
    }

    private function imageError(string $message): never
    {
        throw ValidationException::withMessages(['image' => $message]);
    }

    private function itemPayload(MenuItem $i): array
    {
        return [
            'id'           => $i->id,
            'name'         => $i->name,
            'description'  => $i->description,
            'price'        => $i->price,
            'stock'        => $i->stock,
            'emoji'        => $i->emoji,
            'image_url'    => $i->image_path ? '/' . $i->image_path : null,
            'is_available' => (bool) $i->is_available,
        ];
    }

    private function categoryPayload(Category $c): array
    {
        return [
            'id'    => $c->id,
            'name'  => $c->name,
            'items' => $c->menuItems->map(fn ($i) => $this->itemPayload($i))->values(),
        ];
    }
}