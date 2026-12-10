{{--
    Admin order-status badge. Extracted from
    admin/orders/index.blade.php with the exact same classes and
    Arabic labels; the customer-facing badges in my_orders and
    order-track use different wording/icons and were left alone.
--}}
@props(['status'])

@php
    $map = [
        'pending' => ['bg-yellow-100 text-yellow-800 border-yellow-200', 'قيد الانتظار'],
        'processing' => ['bg-blue-100 text-blue-800 border-blue-200', 'جاري التجهيز'],
        'shipped' => ['bg-purple-100 text-purple-800 border-purple-200', 'تم الشحن'],
        'delivered' => ['bg-green-100 text-green-800 border-green-200', 'مكتمل'],
    ];
    [$classes, $label] = $map[$status] ?? ['bg-red-100 text-red-800 border-red-200', 'ملغي'];
@endphp

<span class="px-3 py-1 {{ $classes }} rounded-lg text-xs font-bold border">{{ $label }}</span>
