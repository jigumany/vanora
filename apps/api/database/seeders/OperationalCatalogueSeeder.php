<?php

namespace Database\Seeders;

use App\Models\EquipmentType;
use App\Models\TransportService;
use App\Models\VehicleType;
use Illuminate\Database\Seeder;

class OperationalCatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $services = ['man-with-a-van' => 'Man with a van', 'single-item-delivery' => 'Single-item delivery',
            'furniture-delivery' => 'Furniture delivery', 'appliance-delivery' => 'Appliance delivery',
            'multi-item-delivery' => 'Multi-item delivery', 'small-house-removals' => 'Small house removals',
            'flat-removals' => 'Flat removals', 'student-removals' => 'Student removals',
            'marketplace-collection' => 'Marketplace collection', 'store-collection' => 'Store collection',
            'office-relocations' => 'Office relocations', 'same-day-delivery' => 'Same-day delivery',
            'business-delivery' => 'Business deliveries', 'small-part-load-removals' => 'Small and part-load removals'];
        foreach ($services as $code => $name) {
            TransportService::query()->firstOrCreate(['code' => $code], ['name' => $name, 'display_order' => array_search($code, array_keys($services), true)]);
        }
        // Indicative categories only: no seeded measurement verifies an actual vehicle.
        $types = ['small-van' => 'Small van', 'medium-van' => 'Medium van', 'large-van' => 'Large van',
            'extra-large-van' => 'Extra-large van', 'luton-van' => 'Luton van', 'luton-tail-lift' => 'Luton van with tail lift'];
        foreach ($types as $code => $name) {
            VehicleType::query()->firstOrCreate(['code' => $code], ['name' => $name, 'description' => 'Category defaults are illustrative estimates; verify each vehicle before use.', 'display_order' => array_search($code, array_keys($types), true)]);
        }
        $equipment = ['tail-lift' => 'Tail lift', 'loading-ramp' => 'Loading ramp', 'furniture-blankets' => 'Furniture blankets',
            'securing-straps' => 'Securing straps', 'sack-trolley' => 'Sack trolley', 'furniture-dolly' => 'Furniture dolly',
            'pallet-truck' => 'Pallet truck', 'protective-packaging' => 'Protective packaging'];
        foreach ($equipment as $code => $name) {
            EquipmentType::query()->firstOrCreate(['code' => $code], ['name' => $name, 'display_order' => array_search($code, array_keys($equipment), true)]);
        }
    }
}
