<?php

namespace Database\Seeders;

use App\Models\Organisation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Applies the business-approved copy to the local Preston preview tenant only. */
class PrestonPublicWebsiteContentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Preston preview content can only be applied in local or testing environments.');
        }

        $organisation = Organisation::query()->where('slug', 'vanora-preston-demo')->first();
        if (! $organisation) {
            throw new RuntimeException('The local Preston preview tenant was not found.');
        }

        $settings = DB::table('organisation_website_settings')->where('organisation_id', $organisation->getKey())->first();
        if (! $settings || ! str_contains((string) $settings->tagline, 'fictional development preview')) {
            throw new RuntimeException('Refusing to replace website settings that are not the known local demonstration copy.');
        }

        $services = [
            'single-item-delivery' => ['Single-item collection and delivery', 'Need one sofa, bed, wardrobe, appliance or another bulky item moved? Share the item, route and access details for a vehicle suitability check.'],
            'furniture-delivery' => ['Furniture collection and delivery', 'Arrange furniture transport between homes, shops or private sellers around Preston and Lancashire. Tell us the item size and collection arrangements.'],
            'small-house-removals' => ['Small house and flat removals', 'Request help with a smaller home or flat move. List the main furniture and boxes and include stairs, lift and parking details at both addresses.'],
            'student-removals' => ['Student removals', 'Move belongings between student accommodation, home or storage. Share your postcodes, preferred date, item list and any residence access rules.'],
            'office-relocations' => ['Office and business removals', 'Plan a small office or business move with details of furniture, equipment, route, access and preferred timing.'],
            'marketplace-collection' => ['Marketplace collections', 'Arrange collection and delivery of a Facebook Marketplace, eBay or private-seller purchase. Confirm the seller’s collection window and item dimensions.'],
            'business-delivery' => ['Shop and business deliveries', 'Request local pickup and drop-off for shop, warehouse or business goods. Share item quantities, both postcodes and any site access restrictions.'],
            'small-part-load-removals' => ['Small and part-load moves', 'Move a few boxes, furniture or other belongings without booking a full household removal. The provider checks the route and vehicle against your item list.'],
        ];

        DB::transaction(function () use ($organisation, $services): void {
            DB::table('organisation_website_settings')->where('organisation_id', $organisation->getKey())->update([
                'brand_name' => 'Man with a Van',
                'service_area_label' => 'Preston & Lancashire',
                'tagline' => 'Local moves. Made easy.',
                'headline' => null,
                'supporting_text' => 'One sofa or a whole flat? From Preston to wherever you\'re going, we make moving your stuff simple.',
                'brand_palette' => 'mva_blue_lime',
                'meta_description' => 'Man with a Van provides collection, delivery and small removal services from Preston across Lancashire. Request a free quote for furniture, appliances, student moves and business deliveries.',
                'contact_email' => 'mtibayi@gmail.com',
                'contact_phone' => '07383 719954',
                'whatsapp_phone' => '07383 719954',
                'about_content' => 'Based in Preston, Man with a Van provides collection and delivery for individuals, families, students and businesses. Services include single-item transport, furniture and appliance delivery, small house and flat moves, student accommodation moves, part-load removals, office relocations, shop deliveries and marketplace collections. The main operating area includes Preston, Fulwood, Penwortham, Ribbleton, Ashton-on-Ribble, Deepdale, Ingol, Bamber Bridge, Lostock Hall, Walton-le-Dale, Higher Walton, Leyland, Farington, Longridge, Grimsargh, Broughton, Goosnargh, Garstang, Kirkham, Freckleton, Longton, Hutton, Much Hoole, New Longton, Chorley, Euxton, Buckshaw Village, Clayton-le-Woods, Coppull and Adlington. Customers can request a small collection or discuss a larger move. Careful handling, convenient booking and flexible working hours are priorities. Service is available 24 hours a day, seven days a week, subject to booking availability. Longer-distance journeys can be considered by arrangement.',
                'privacy_content' => null,
                'terms_content' => null,
                'cancellation_content' => null,
                'status' => 'draft',
                'updated_at' => now(),
            ]);

            foreach ($services as $code => [$title, $description]) {
                $serviceId = DB::table('transport_services')->where('code', $code)->value('id');
                if ($serviceId === null) {
                    continue;
                }

                DB::table('organisation_services')->where('organisation_id', $organisation->getKey())
                    ->where('transport_service_id', $serviceId)
                    ->where('public_description', 'Illustrative service content. Confirm the actual scope, availability and price with the provider before booking.')
                    ->update(['website_title' => $title, 'public_description' => $description, 'updated_at' => now()]);
            }
        });
    }
}
