<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;

// Moved unchanged from AdminController::customers().
class CustomerController extends Controller
{
    // عرض قائمة العملاء
    public function customers()
    {
        // هنجيب كل المستخدمين اللي مش أدمن (يعني العملاء العاديين)
        $customers = User::where('is_admin', false)->latest()->paginate(20);

        return view('admin.customers', compact('customers'));
    }
}
