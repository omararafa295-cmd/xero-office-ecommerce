<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Models\Category;
use App\Models\Favorite;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    public function index() {
        $products = Product::latest()->paginate(10);
        return view('admin.products.index', compact('products'));
    }

    public function create() {
        $categories = Category::all();
        return view('admin.products.create', compact('categories'));
    }

    public function store(StoreProductRequest $request) {
        $validated = $request->validated();

        $imagePath = $request->file('image')->store('products', 'public');

        Product::create([
            'name_ar' => $validated['name_ar'],
            'name_en' => $validated['name_en'],
            'slug' => Str::slug($validated['name_en']),
            'description_ar' => $validated['description_ar'] ?? null,
            'description_en' => $validated['description_en'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'price' => $validated['price'],
            'stock' => $validated['stock'],
            'image' => $imagePath,
            'old_price' => $validated['old_price'] ?? null,
        ]);

        return redirect()->route('products.index')->with('success', 'تم إضافة المنتج!');
    }

    public function edit(Product $product) {
        $categories = Category::all();
        return view('admin.products.edit', compact('product', 'categories'));
    }

    public function update(UpdateProductRequest $request, Product $product) {
        $validated = $request->validated();

        $data = [
            'name_ar' => $validated['name_ar'],
            'name_en' => $validated['name_en'],
            'slug' => Str::slug($validated['name_en']),
            'description_ar' => $validated['description_ar'] ?? null,
            'description_en' => $validated['description_en'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'price' => $validated['price'],
            'old_price' => $validated['old_price'] ?? null,
            'stock' => $validated['stock'],
        ];

        if ($request->hasFile('image')) {
            if ($product->image) Storage::disk('public')->delete($product->image);
            $data['image'] = $request->file('image')->store('products', 'public');
        }

        $product->update($data);
        return redirect()->route('products.index')->with('success', 'تم تعديل المنتج!');
    }

    public function destroy(Product $product) {
        if ($product->image) Storage::disk('public')->delete($product->image);
        $product->delete();
        return back()->with('success', 'تم الحذف!');
    }

    // دالة إضافة/إزالة المفضلة
    public function toggleFavorite($id) {
        $user = auth()->user();
        $favorite = Favorite::where('user_id', $user->id)->where('product_id', $id)->first();

        if ($favorite) {
            $favorite->delete();
        } else {
            Favorite::create(['user_id' => $user->id, 'product_id' => $id]);
        }
        return back();
    }
    public function favorites()
    {
        $favorites = \App\Models\Favorite::where('user_id', auth()->id())->with('product')->get();
        return view('favorites', compact('favorites'));
    }
}