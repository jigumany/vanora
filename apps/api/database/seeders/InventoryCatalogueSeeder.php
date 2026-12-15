<?php

namespace Database\Seeders;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use Illuminate\Database\Seeder;

class InventoryCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $groups = ['furniture' => ['Sofa', 'Armchair', 'Dining table', 'Dining chair', 'Wardrobe', 'Chest of drawers', 'Bed frame', 'Mattress', 'Desk', 'Bookcase', 'Coffee table', 'Sideboard', 'TV stand', 'Office chair', 'Bedside table'], 'appliances' => ['Fridge freezer', 'Washing machine', 'Tumble dryer', 'Dishwasher', 'Oven', 'Microwave', 'Television', 'Computer monitor', 'Vacuum cleaner'], 'boxes' => ['Small moving box', 'Medium moving box', 'Large moving box', 'Wardrobe box', 'Book box', 'Archive box'], 'outdoor' => ['Bicycle', 'BBQ', 'Garden bench', 'Lawn mower', 'Plant pot'], 'specialist' => ['Piano', 'Grandfather clock', 'Glass cabinet', 'Artwork', 'Mirror', 'Aquarium'], 'personal' => ['Suitcase', 'Pushchair', 'Cot', 'High chair', 'Gym equipment', 'Dining bench', 'Sofa bed', 'Recliner chair', 'Filing cabinet', 'Chest freezer', 'Treadmill', 'Electric guitar', 'Tool chest', 'Clothes rail']];
        foreach ($groups as $slug => $names) {
            $cat = InventoryCategory::firstOrCreate(['code' => $slug], ['name' => ucfirst($slug)]);
            foreach ($names as $n) {
                $code = strtolower(preg_replace('/[^a-z0-9]+/', '-', $n));
                InventoryItem::firstOrCreate(['code' => $code], ['category_id' => $cat->id, 'name' => $n, 'length_mm' => 800, 'width_mm' => 600, 'height_mm' => 600, 'weight_grams' => 25000, 'fragile' => in_array($n, ['Television', 'Artwork', 'Mirror', 'Glass cabinet'], true), 'stackable' => false, 'permitted_orientations' => ['upright'], 'handling_requirements' => [], 'crew_required' => 1, 'disassembly_possible' => false, 'restricted_goods' => in_array($n, ['BBQ'], true)]);
            }
        }
    }
}
