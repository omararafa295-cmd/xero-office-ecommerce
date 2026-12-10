<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Category;
use App\Models\Governorate;
use App\Models\Product;
use Illuminate\Support\Str;

class StoreSeeder extends Seeder
{
    public function run(): void
    {
        // 1. إنشاء التصنيفات الأساسية
        $printersCategory = Category::create([
            'name_ar' => 'طابعات ليزر',
            'name_en' => 'Laser Printers',
            'slug' => 'laser-printers',
        ]);

        $copiersCategory = Category::create([
            'name_ar' => 'ماكينات تصوير',
            'name_en' => 'Copiers',
            'slug' => 'copiers',
        ]);

        $inksCategory = Category::create([
            'name_ar' => 'أحبار أصلية',
            'name_en' => 'Original Inks',
            'slug' => 'original-inks',
        ]);

        // 2. إنشاء المنتجات وربطها بالتصنيفات
        $products = [
            [
                'category_id' => $printersCategory->id,
                'name_ar' => 'طابعة Xero ليزر برو 500',
                'name_en' => 'Xero Laser Pro 500',
                'slug' => Str::slug('Xero Laser Pro 500'),
                'description_ar' => 'طابعة ليزر سريعة وعالية الدقة تناسب المكاتب المتوسطة.',
                'description_en' => 'Fast and high-resolution laser printer for medium offices.',
                'price' => 4500.00,
                'stock' => 15,
                'is_active' => true,
            ],
            [
                'category_id' => $copiersCategory->id,
                'name_ar' => 'ماكينة تصوير Xero ألوان X-900',
                'name_en' => 'Xero Color Copier X-900',
                'slug' => Str::slug('Xero Color Copier X-900'),
                'description_ar' => 'ماكينة تصوير ألوان متكاملة للشركات الكبرى.',
                'description_en' => 'All-in-one color copier for large enterprises.',
                'price' => 25000.00,
                'stock' => 5,
                'is_active' => true,
            ],
            [
                'category_id' => $inksCategory->id,
                'name_ar' => 'حبر ليزر أسود متوافق',
                'name_en' => 'Compatible Black Toner',
                'slug' => Str::slug('Compatible Black Toner'),
                'description_ar' => 'حبر عالي الجودة يكفي لطباعة 5000 ورقة.',
                'description_en' => 'High quality toner yields up to 5000 pages.',
                'price' => 850.00,
                'stock' => 50,
                'is_active' => true,
            ],
            [
                'category_id' => $printersCategory->id,
                'name_ar' => 'طابعة إيكو تانك الموفرة',
                'name_en' => 'Eco-Tank Saver Printer',
                'slug' => Str::slug('Eco-Tank Saver Printer'),
                'description_ar' => 'طابعة اقتصادية بخزانات حبر قابلة لإعادة الملء.',
                'description_en' => 'Economic printer with refillable ink tanks.',
                'price' => 6200.00,
                'stock' => 10,
                'is_active' => true,
            ]
        ];

        // إدخال المنتجات في قاعدة البيانات
        foreach ($products as $product) {
            Product::create($product);
        }

        // 3. إنشاء محافظات الشحن الافتراضية
        $governorates = [
            ['name_ar' => 'القاهرة', 'name_en' => 'Cairo', 'shipping_cost' => 50],
            ['name_ar' => 'الجيزة', 'name_en' => 'Giza', 'shipping_cost' => 50],
            ['name_ar' => 'الإسكندرية', 'name_en' => 'Alexandria', 'shipping_cost' => 70],
            ['name_ar' => 'القليوبية', 'name_en' => 'Qalyubia', 'shipping_cost' => 60],
            ['name_ar' => 'الدقهلية', 'name_en' => 'Dakahlia', 'shipping_cost' => 75],
            ['name_ar' => 'الشرقية', 'name_en' => 'Sharqia', 'shipping_cost' => 75],
            ['name_ar' => 'الغربية', 'name_en' => 'Gharbia', 'shipping_cost' => 75],
            ['name_ar' => 'المنوفية', 'name_en' => 'Monufia', 'shipping_cost' => 70],
            ['name_ar' => 'أسيوط', 'name_en' => 'Asyut', 'shipping_cost' => 95],
            ['name_ar' => 'أسوان', 'name_en' => 'Aswan', 'shipping_cost' => 110],
        ];

        foreach ($governorates as $gov) {
            Governorate::firstOrCreate(
                ['name_en' => $gov['name_en']],
                ['name_ar' => $gov['name_ar'], 'shipping_cost' => $gov['shipping_cost']]
            );
        }
    }
}