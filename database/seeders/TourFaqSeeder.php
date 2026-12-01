<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TourFaqSeeder extends Seeder
{
    /**
     * The public tour planner's authoritative FAQ set. Keep answers aligned with
     * the choices and terms shown during itinerary planning and checkout.
     */
    private const FAQS = [
        ['What is a private tour in Sri Lanka?', 'A private tour is a trip planned for your own travel party, with a vehicle arranged around your itinerary. Use the tour planner to choose your travel dates, places, activities, vehicle class and day-by-day route.'],
        ['Can I create a custom Sri Lanka itinerary?', 'Yes. Add the destinations and activities you want, assign them to the days of your trip, and choose where each day ends. You can review and adjust the itinerary before requesting a quote or continuing with a booking.'],
        ['Which places can I visit on a tour?', 'The planner lists the destinations and activities currently available for tours. Select from those options to build your route. If a place you want is not listed, contact our team to discuss your itinerary.'],
        ['Can I choose the order of destinations?', 'Yes. Arrange your selected places across the days of your itinerary. The planner may also suggest a route with less driving; review the suggested order and keep the route that works best for your plans.'],
        ['Can I change my itinerary after I create it?', 'You can edit your selected places and day plans in the tour planner before submitting. For a submitted quote or booking, contact our team with your reference so they can confirm which changes are possible under your booking terms.'],
        ['How many days can I plan?', 'Choose the trip duration in the planner and add a day plan for each day. Your route, overnight endpoints and estimated price are based on the itinerary details you enter.'],
        ['Where does the tour start and end?', 'Choose the start point and the end point for each day in your itinerary. Add your preferred pickup and drop-off details when you submit your contact information, and contact the team if you need help arranging a different location.'],
        ['Can I include airport pickup or drop-off?', 'Include your airport pickup or drop-off details in your itinerary or booking notes. If you have flight details, add your flight number in the optional notes so the team can review the request.'],
        ['How do I choose the right vehicle?', 'Choose a vehicle class that can accommodate your group. The planner shows the available passenger and luggage limits for each class; allow for the actual number and size of bags you will bring.'],
        ['Can I book a tour for a large group?', 'Available vehicle classes show their passenger and luggage capacities in the planner. If one vehicle does not fit your group or luggage, contact our team to discuss suitable arrangements before submitting.'],
        ['Can I bring children on the tour?', 'Yes. Enter the number of adults and children in the planner and provide any child-seat requirements in your booking details. Seat availability and arrangements should be confirmed with the team for your selected vehicle.'],
        ['How is the tour price calculated?', 'The estimate is based on the itinerary and travel details you enter, including the selected vehicle class, dates, duration and route. The amount shown is an estimate until the itinerary and applicable booking terms are reviewed.'],
        ['Does the displayed tour price include fuel and the driver?', 'Inclusions can vary by the selected vehicle and its configured rates. Review the price details and booking terms shown for your vehicle before continuing, and ask the team to clarify any item that is not stated there.'],
        ['Are attraction tickets included in the tour price?', 'Attraction entrance tickets are not included in the transport estimate unless your displayed quote or booking terms explicitly say otherwise. Check each activity’s admission requirements and pay applicable entrance fees separately.'],
        ['Are safari jeeps, train tickets or activity fees included?', 'Safari jeeps, train tickets, attraction tickets and other third-party activity charges are separate unless they are explicitly listed in your quote or booking terms. Confirm availability and costs with the relevant provider.'],
        ['Is the tour price final when I see an estimate?', 'The planner provides an estimate from the details entered. The confirmed price may depend on review of your route, vehicle availability and the terms presented for your booking. Review the final amount and terms before confirming.'],
        ['Can I request a quote without paying?', 'Yes. Choose the quote or itinerary-review option in the planner. A quote request is for your team to review the plan; it does not itself confirm a paid booking. Follow the instructions shown for the option you select.'],
        ['How do I confirm a tour booking?', 'After reviewing your itinerary, vehicle, price and booking terms, continue through the checkout steps shown on screen. Your booking is confirmed according to the confirmation and payment status displayed by the site.'],
        ['What payment methods are available?', 'Available payment methods are shown during checkout and can depend on the current payment settings. Review the options and any payment instructions displayed before you submit your booking.'],
        ['Do I need to pay a deposit?', 'If an advance payment is available for your booking, checkout shows the required amount and payment instructions. The amount and availability depend on the current payment settings and your quote; check the details shown before confirming.'],
        ['Can I change or cancel a confirmed tour?', 'Change and cancellation conditions depend on the terms attached to your quote or booking. Contact the booking team with your reference as soon as possible; they will explain the available options and any applicable charges.'],
        ['Can I add a special request to my tour?', 'Yes. Add your request in the optional notes when you enter your contact details. The team will review it and confirm whether it can be arranged.'],
        ['How do route suggestions work?', 'The planner can suggest an order for selected places that reduces driving. Treat it as a planning aid: check the suggested days, travel time and overnight endpoints, then choose or edit the itinerary that suits you.'],
        ['Are driving times and distances exact?', 'Route distances and travel times are planning estimates. Actual journeys can take longer because of traffic, road conditions, weather, stops and local restrictions. Allow extra time in your schedule.'],
        ['Can I add places that are not in the planner?', 'If a destination or activity is not available in the planner, contact the tour team with the place name and your proposed dates. They can advise whether it can be included and whether the itinerary or estimate needs review.'],
        ['Can I choose my hotel or overnight accommodation?', 'The tour planner lets you set the end point for each day, but accommodation is not included unless it is specifically listed in your quote or booking terms. Arrange and confirm your own stays, and share overnight locations when planning the route.'],
        ['Is a tour guide included with the driver?', 'The tour service is planned around a vehicle and driver. A separate licensed guide is not included unless your quote or booking terms explicitly list one; contact the team if you would like to ask about guide arrangements.'],
        ['What should I provide when requesting a tour quote?', 'Provide your travel dates, group size, luggage count, preferred vehicle, destinations, activities and day-by-day plan. Add pickup, drop-off, flight details and special requirements in the available fields so the team can review your request.'],
        ['Can I plan a one-way or multi-city route?', 'Build your route by choosing the start and end points for each day. If your requested pickup, final drop-off or route cannot be represented in the planner, submit a review request or contact the team to discuss it.'],
        ['How do I get help planning my route?', 'Use the contact options shown on the tour page to ask the route-planning team for help. Include your dates, group size and the places you want to visit so they can give relevant guidance.'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $category = DB::table('faq_categories')->where('slug', 'tours')->first();
            $categoryId = $category?->id;

            if (!$categoryId) {
                $categoryId = (string) Str::uuid();
                DB::table('faq_categories')->insert([
                    'id' => $categoryId,
                    'name' => 'Tours',
                    'slug' => 'tours',
                    'description' => 'Answers about planning, pricing and booking a private Sri Lanka tour.',
                    'sort_order' => 100,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('faq_categories')->where('id', $categoryId)->update([
                    'name' => 'Tours',
                    'description' => 'Answers about planning, pricing and booking a private Sri Lanka tour.',
                    'is_active' => true,
                    'deleted_at' => null,
                    'updated_at' => now(),
                ]);
            }

            // Replace the full category, including stale and soft-deleted rows, so
            // repeat seeding always leaves one complete and ordered FAQ set.
            DB::table('faqs')->where('faq_category_id', $categoryId)->delete();

            foreach (self::FAQS as $index => [$question, $answer]) {
                DB::table('faqs')->insert([
                    'id' => (string) Str::uuid(),
                    'faq_category_id' => $categoryId,
                    'category' => 'Tours',
                    'question' => $question,
                    'answer' => $answer,
                    'sort_order' => $index + 1,
                    'is_featured' => false,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }
}
