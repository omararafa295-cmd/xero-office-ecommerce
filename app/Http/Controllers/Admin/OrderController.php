<?php

namespace App\Http\Controllers\Admin;

use App\Exports\OrdersExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Mail\OrderShippedMail;
use App\Models\Order;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;

// Methods moved unchanged from AdminController, except updateStatus
// now receives the validated status via UpdateOrderStatusRequest
// (Phase 2) instead of validating inline.
class OrderController extends Controller
{
    // عرض صفحة كل الطلبات
    public function orders()
    {
        // هنجيب كل الطلبات ونرتبها من الأحدث للأقدم، كل 15 طلب في صفحة
        $orders = Order::latest()->paginate(15);

        return view('admin.orders.index', compact('orders'));
    }

    public function showOrder($id)
    {
        $order = Order::with(['items', 'user'])->findOrFail($id);

        return view('admin.orders.show', compact('order'));
    }

    public function printInvoice($id)
    {
        $order = Order::with(['items', 'user'])->findOrFail($id);

        return view('admin.orders.invoice', compact('order'));
    }

    public function updateStatus(UpdateOrderStatusRequest $request, $id)
    {
        $order = Order::findOrFail($id);

        // حفظ الحالة القديمة عشان نعرف هي اتغيرت ولا لأ
        $oldStatus = $order->status;
        $newStatus = $request->validated()['status']; // ('shipped' مثلاً)

        // تحديث الحالة في الداتا بيز
        $order->status = $newStatus;
        $order->save();

        if ($newStatus == 'shipped' && $oldStatus != 'shipped') {
            // جلب إيميل العميل (لو مسجله في الطلب، أو من حسابه)
            $customerEmail = $order->customer_email ?? optional($order->user)->email;

            if ($customerEmail) {
                $order->loadMissing(['items', 'user']);
                Mail::to($customerEmail)->send(new OrderShippedMail($order));
            }
        }

        return back()->with('success', 'تم تحديث حالة الطلب وإرسال الإشعار للعميل بنجاح!');
    }

    public function exportOrders()
    {
        // هينزل ملف إكسيل باسم orders_ بتاريخ النهاردة
        $fileName = 'orders_'.date('Y-m-d').'.xlsx';

        return Excel::download(new OrdersExport, $fileName);
    }
}
