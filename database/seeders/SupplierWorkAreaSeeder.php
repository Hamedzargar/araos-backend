<?php

namespace Database\Seeders;

use App\Models\SupplierWorkArea;
use App\Support\Slug;
use Illuminate\Database\Seeder;

class SupplierWorkAreaSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->workAreas() as $name => $slug) {
            SupplierWorkArea::firstOrCreate(
                ['name' => $name],
                ['slug' => Slug::unique($slug, 'work_areas')],
            );
        }
    }

    /**
     * @return array<string, string>
     */
    protected function workAreas(): array
    {
        return [
            'چوب و مصنوعات چوبی' => 'wood-and-wood-products',
            'جعبه و بسته‌بندی' => 'boxes-and-packaging',
            'چاپ و شخصی‌سازی' => 'printing-and-personalization',
            'مواد غذایی و نوشیدنی' => 'food-and-beverage',
            'محصولات دیجیتال، گجت و اکسسوری دیجیتال' => 'digital-products-gadgets-and-accessories',
            'چرم و مصنوعات چرمی' => 'leather-and-leather-products',
            'پارچه، پوشاک و منسوجات' => 'fabric-clothing-and-textiles',
            'صنایع‌دستی و محصولات هنری' => 'handicrafts-and-artistic-products',
            'ظروف، لوازم خانه و پذیرایی' => 'tableware-homeware-and-catering',
            'نوشت‌افزار و لوازم اداری' => 'stationery-and-office-supplies',
            'محصولات آرایشی، بهداشتی و مراقبتی' => 'cosmetics-health-and-care-products',
            'مواد اولیه، قطعات و یراق‌آلات' => 'raw-materials-parts-and-hardware',
            'پرینت سه‌بعدی و نمونه‌سازی' => '3d-printing-and-prototyping',
            'فلز و مصنوعات فلزی' => 'metal-and-metal-products',
            'پلاستیک، پلکسی و مصنوعات پلیمری' => 'plastic-plexiglass-and-polymer-products',
            'گل، گیاه و محصولات طبیعی' => 'flowers-plants-and-natural-products',
            'سرامیک، سفال و شیشه دکوری' => 'ceramics-pottery-and-decorative-glass',
        ];
    }
}
