<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

// The four sections the client asked for (2026-12): pets, animals, donation
// requests and free giveaways. Safe to run on a live database: it only adds
// what's missing (matched by slug / attribute key) and never changes
// sections or fields the admin has already edited.
//   php artisan db:seed --class=NewSectionsSeeder --force
class NewSectionsSeeder extends Seeder
{
    public function run(): void
    {
        $this->section('pets', 'حيوانات أليفة', 'Pets', Category::KIND_SALE, [
            ['key' => 'pet_type', 'label_ar' => 'النوع', 'label_en' => 'Type', 'type' => 'select', 'options' => ['قطط', 'كلاب', 'طيور', 'أسماك', 'أرانب', 'أخرى'], 'is_required' => true, 'is_filterable' => true],
            ['key' => 'age', 'label_ar' => 'العمر', 'label_en' => 'Age', 'type' => 'text'],
            ['key' => 'gender', 'label_ar' => 'الجنس', 'label_en' => 'Gender', 'type' => 'select', 'options' => ['ذكر', 'أنثى']],
            ['key' => 'vaccinated', 'label_ar' => 'ملقّح', 'label_en' => 'Vaccinated', 'type' => 'boolean'],
        ]);

        $this->section('animals', 'حيوانات', 'Animals', Category::KIND_SALE, [
            ['key' => 'animal_type', 'label_ar' => 'النوع', 'label_en' => 'Type', 'type' => 'select', 'options' => ['أغنام', 'ماعز', 'أبقار', 'خيول', 'جمال', 'دواجن', 'أخرى'], 'is_required' => true, 'is_filterable' => true],
            ['key' => 'count', 'label_ar' => 'العدد', 'label_en' => 'Number of animals', 'type' => 'number'],
            ['key' => 'age', 'label_ar' => 'العمر', 'label_en' => 'Age', 'type' => 'text'],
        ]);

        $this->section('donation-requests', 'طلبات تبرع', 'Donation requests', Category::KIND_DONATION_REQUEST, [
            ['key' => 'need_type', 'label_ar' => 'نوع الحاجة', 'label_en' => 'What is needed', 'type' => 'select', 'options' => ['ملابس', 'أثاث', 'مواد غذائية', 'أدوية وعلاج', 'أدوات مدرسية', 'أجهزة منزلية', 'أخرى'], 'is_required' => true, 'is_filterable' => true],
            ['key' => 'family_size', 'label_ar' => 'عدد أفراد الأسرة', 'label_en' => 'Family size', 'type' => 'number'],
        ]);

        $this->section('free-giveaway', 'تبرعات مجانية', 'Free giveaways', Category::KIND_FREE_GIVEAWAY, [
            ['key' => 'item_type', 'label_ar' => 'نوع الغرض', 'label_en' => 'Item type', 'type' => 'select', 'options' => ['ملابس', 'أثاث', 'أدوات منزلية', 'كتب', 'ألعاب أطفال', 'أجهزة', 'أخرى'], 'is_required' => true, 'is_filterable' => true],
            ['key' => 'condition', 'label_ar' => 'الحالة', 'label_en' => 'Condition', 'type' => 'select', 'options' => ['جديد', 'مستعمل بحالة جيدة', 'مستعمل']],
        ]);
    }

    private function section(string $slug, string $nameAr, string $nameEn, string $kind, array $attributes): void
    {
        $category = Category::firstOrCreate(
            ['slug' => $slug],
            ['name_ar' => $nameAr, 'name_en' => $nameEn, 'kind' => $kind, 'sort_order' => (int) Category::whereNull('parent_id')->max('sort_order') + 1]
        );

        foreach ($attributes as $i => $attr) {
            $category->attributes_()->firstOrCreate(
                ['key' => $attr['key']],
                [...$attr, 'options' => $attr['options'] ?? null, 'sort_order' => $i]
            );
        }
    }
}
