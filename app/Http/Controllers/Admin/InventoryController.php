<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;

// Moved unchanged from AdminController::lowStock().
class InventoryController extends Controller
{
    public function lowStock()
    {
        $low_stock_products = Product::where('stock', '<', 5)->get();

        return view('admin.low_stock', compact('low_stock_products'));
    }
}
