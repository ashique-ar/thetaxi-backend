<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CasonsFaqSeeder extends Seeder
{
    /**
     * Seed the 46 customer FAQs from the Casons SEO FAQ Bank.
     *
     * Each topic becomes a crawlable /faq/category/{slug} page. The workbook's
     * Publishing guide, Policy checks, and Sources sheets are editorial guidance,
     * not customer-facing FAQ content. 'Start' items are featured on the homepage.
     */
    private const CATEGORIES = [
        ['Booking', 'booking', 'Answers about booking for Casons Rent A Car customers.'],
        ['Self-drive', 'self-drive', 'Answers about self-drive for Casons Rent A Car customers.'],
        ['Costs and cover', 'costs-and-cover', 'Answers about costs and cover for Casons Rent A Car customers.'],
        ['Roadside support', 'roadside-support', 'Answers about roadside support for Casons Rent A Car customers.'],
        ['Airport transfers', 'airport-transfers', 'Answers about airport transfers for Casons Rent A Car customers.'],
        ['With driver', 'with-driver', 'Answers about with driver for Casons Rent A Car customers.'],
        ['Corporate and groups', 'corporate-and-groups', 'Answers about corporate and groups for Casons Rent A Car customers.'],
        ['Wedding and VIP', 'wedding-and-vip', 'Answers about wedding and vip for Casons Rent A Car customers.'],
    ];

    private const FAQS = [
        ['FAQ-01', 'Booking', 'Start', 'How do I book a rental car in Sri Lanka with Casons?', 'Choose Self Drive, With Driver or Airport Transfer on casons.lk. Enter your pickup and return details to see options, or send an inquiry for a tailored quote. A search or inquiry is not a confirmed booking. The published terms say confirmation follows the required payment.'],
        ['FAQ-02', 'Booking', 'Start', 'How much does it cost to rent a car in Sri Lanka?', 'Your rental price depends on the vehicle, dates, hire type and pickup or return locations. Compare written quotes for the same itinerary and ask what is included for taxes, mileage, delivery and optional cover. Check the refundable security deposit separately from the rental charge.'],
        ['FAQ-03', 'Booking', 'Start', 'Can I rent a self-drive car for a week in Colombo?', 'Yes. Select Self Drive on casons.lk and enter a seven-day pickup and return window. Compare available cars for your dates and check the total included kilometres, extra-kilometre charges, deposit and handover location before paying.'],
        ['FAQ-07', 'Booking', 'Start', 'Can I pick up a rental car at Colombo Airport and return it in Rajagiriya?', 'Request those two locations when booking. The site lists BIA and Casons Head Office as pickup options, but a different return location must be confirmed for your booking. Ask about one-way fees, return hours and where the vehicle inspection will take place.'],
        ['FAQ-04', 'Booking', 'Add', 'Can I rent a car by the month in Sri Lanka?', 'Yes, you can request a quote for a monthly or long-term car rental with Casons Rent A Car. Tell Casons the vehicle class, planned duration, expected mileage and pickup location. Ask the quote to spell out servicing, replacement arrangements, extra-kilometre rates and early-return terms.'],
        ['FAQ-05', 'Booking', 'Add', 'Where is the Casons Rent A Car head office near Colombo?', 'The head office is at 181, Gothami Gardens, Gothami Road, Rajagiriya, Sri Lanka. It appears as a rental pickup option on casons.lk. For directions or to confirm your handover, call or WhatsApp +94 77 731 2500.'],
        ['FAQ-06', 'Booking', 'Add', 'Can you deliver my rental car to a hotel or address in Colombo?', 'The online self-drive form offers a doorstep pickup option. Enter your hotel or street address and ask Casons to confirm whether it can deliver and collect the car there, the handover time and any delivery fee.'],
        ['FAQ-08', 'Self-drive', 'Start', 'Can tourists rent a car and drive themselves in Sri Lanka?', 'Yes, provided they hold driving documents valid in Sri Lanka for the vehicle class. Do not assume a foreign licence alone is enough. Eligible visitors can apply for a temporary Sri Lankan driving licence at Colombo Airport. Ask Casons to confirm which documents it will accept before your pickup.'],
        ['FAQ-09', 'Self-drive', 'Start', 'Can I get a temporary Sri Lankan driving licence at Colombo Airport?', 'Eligible visitors can apply at the Department of Motor Traffic counter in the BIA arrivals area. Bring your full foreign driving licence, passport and visa or entry permit. If the licence is not in English, check translation requirements. Confirm eligibility and current fees with DMT before travelling.'],
        ['FAQ-10', 'Self-drive', 'Start', 'Will my International Driving Permit work for a self-drive rental in Sri Lanka?', 'Ask Casons to confirm your specific International Driving Permit and vehicle class before booking. Sri Lanka Police recognises a valid IDP for the relevant vehicle class, but the rental desk must confirm which documents you need to show. Carry your original licence and passport as well.'],
        ['FAQ-11', 'Self-drive', 'Add', 'Can two people share the driving on a Casons rental?', 'Yes, if Casons approves the second driver and includes them in the agreement. The published self-drive terms say an additional driver charge applies. Ask which documents both drivers must bring and confirm the fee before pickup.'],
        ['FAQ-12', 'Self-drive', 'Add', 'Can a young driver or a driver over 65 rent a car from Casons?', 'Check eligibility before paying. Send Casons the driver’s age, licence type and the date the full licence was first issued, then ask whether that driver and vehicle class qualify. Do not rely on another renter’s age or booking as a guide.'],
        ['FAQ-13', 'Self-drive', 'Add', 'Can I choose an automatic rental car in Sri Lanka?', 'Yes. The Casons fleet lists automatic vehicles. Check the transmission on the listing and ask the team to confirm it for your dates, especially if your driving licence restricts you to automatic vehicles.'],
        ['FAQ-14', 'Self-drive', 'Add', 'Can I request a Toyota Axio, Honda Vezel or another exact rental model?', 'You can request a specific model, but availability needs to be confirmed for your dates and pickup location. If the exact model matters, ask the team to confirm it in writing or agree an acceptable alternative before paying.'],
        ['FAQ-15', 'Self-drive', 'Add', 'Is an SUV worth renting for a family trip around Sri Lanka?', 'An SUV can help if you need more room for passengers and luggage, but check the usable boot space with all seats occupied. Casons lists SUVs and 4x4s. Compare capacity with a van, and confirm any restrictions for unpaved roads before planning your route.'],
        ['FAQ-16', 'Costs and cover', 'Start', 'Does Casons offer unlimited mileage on self-drive rentals?', 'Do not assume unlimited mileage is included. Ask for the kilometre allowance and extra-kilometre rates for the exact car, rental dates and package. If a social offer mentions unlimited mileage, confirm that it applies to your booking and appears on your written quote.'],
        ['FAQ-17', 'Costs and cover', 'Start', 'What happens if I drive more than my included kilometres?', 'Your quote determines the extra-kilometre charge. Check the total included mileage for the trip and ask whether excess distance is priced at one rate or in tiers. Give Casons your expected total distance and request an all-in estimate before travel.'],
        ['FAQ-18', 'Costs and cover', 'Start', 'Is the refundable security deposit part of the rental price?', 'The refundable security deposit is listed separately from the rental price. Ask Casons to confirm the amount, payment method, when it is collected, and the conditions for deductions or release. Get those details in writing before paying.'],
        ['FAQ-19', 'Costs and cover', 'Start', 'When will my self-drive security deposit be refunded?', 'The published self-drive terms say card deposits are refunded within 10 working days after the vehicle is safely returned. Ask Casons for the release date and reference after inspection, and confirm how any charges will be explained. If you paid another way, ask for that method’s timeline.'],
        ['FAQ-20', 'Costs and cover', 'Start', 'What does collision damage waiver cover on a Casons rental?', 'Casons’ terms say a collision waiver can be requested. Before buying it, ask for the written excess, what the waiver changes and which exclusions apply. Casons’ cover page lists tyres and certain incidents as excluded, so do not assume a waiver covers every kind of damage.'],
        ['FAQ-22', 'Costs and cover', 'Start', 'What cancellation terms apply if my Sri Lanka trip changes?', 'Check the cancellation terms for your service before paying. Casons publishes a 50% rental charge for self-drive cancellations and for confirmed with-driver cancellations. The self-drive terms also say early return does not qualify for a rental refund. Ask which rules apply to your quote and no-show scenario.'],
        ['FAQ-21', 'Costs and cover', 'Add', 'Do I pay for fuel on a self-drive rental?', 'Yes. The published self-drive terms put fuel costs on the hirer. At collection, verify the correct fuel type, the starting fuel level and the return requirement. Photograph the fuel gauge with the handover record if you want a reference.'],
        ['FAQ-23', 'Costs and cover', 'Add', 'Can I extend my Casons rental after picking up the car?', 'Contact Casons before the agreed return time to request an extension. The published self-drive terms require payment for an extension. Ask the team to confirm availability, the new return time and the extra rental cost in writing.'],
        ['FAQ-24', 'Costs and cover', 'Add', 'What should I check before I drive the rental car away?', 'Walk around the vehicle with the handover team. Record the existing condition, fuel level and odometer, then confirm the correct fuel type, support contact and return instructions. Ask for a copy of the condition record so you can compare it when you return.'],
        ['FAQ-43', 'Costs and cover', 'Add', 'Does the quoted car rental price include Sri Lankan taxes?', 'Ask for the total payable, with rental, taxes, optional extras and the refundable deposit shown separately. The published Casons terms refer to VAT and SSCL where applicable. Use your written quote rather than calculating from a social post or assuming every rate is tax-inclusive.'],
        ['FAQ-25', 'Roadside support', 'Start', 'What should I do if my rental car breaks down in Sri Lanka?', 'Once it is safe, call Casons using the number in your rental agreement and give your location and vehicle details. Casons advertises 24-hour breakdown support. The published self-drive terms distinguish major breakdown replacement from accident replacement, which may cost extra.'],
        ['FAQ-26', 'Roadside support', 'Start', 'What do I do after an accident in a Casons rental?', 'First make sure everyone is safe and seek emergency help if needed. Casons’ self-drive terms require you to notify Casons, the insurer and the nearest police station. Keep the incident documents, including the police report and insurance statement, for the claims and return process.'],
        ['FAQ-27', 'Roadside support', 'Add', 'Does Casons provide 24/7 car carrier or breakdown recovery?', 'Yes. Casons publishes a 24/7 car carrier and breakdown recovery service. Share the vehicle type, location and destination so the team can confirm dispatch and charges. A paid recovery request and coverage under a rental agreement are different.'],
        ['FAQ-28', 'Airport transfers', 'Start', 'Can I book a driver from Colombo Airport to my hotel late at night?', 'Yes. Casons advertises 24/7 airport pickup and drop-off in Sri Lanka. Pre-book a BIA transfer with your arrival time, flight number, destination, passenger count and bags. Ask for the meeting instructions and a contact number before travelling.'],
        ['FAQ-29', 'Airport transfers', 'Start', 'What if my flight to Colombo is delayed?', 'Share your flight number when you book and notify Casons when you know about the delay. The existing Casons FAQ describes flight tracking for transfers. Ask the team to confirm your new meeting time, the waiting allowance and any extra fees for your booking.'],
        ['FAQ-30', 'Airport transfers', 'Add', 'Where do I meet my driver at Bandaranaike International Airport?', 'Use the meeting point in your Casons confirmation. Confirm whether to meet in arrivals or at another pickup point, and save the contact number before landing. A chauffeur pickup, rental vehicle handover and driving-licence counter are separate steps.'],
        ['FAQ-31', 'Airport transfers', 'Add', 'Can I book airport transport from Mattala or Jaffna?', 'Yes, Mattala and Jaffna are listed in the Casons airport transfer form. Enter your airport, travel date, destination, passenger count and luggage. Confirm the vehicle and fare before travel, especially for long-distance transfers.'],
        ['FAQ-32', 'Airport transfers', 'Add', 'Which airport transfer vehicle fits my family and all our bags?', 'Choose by passengers and luggage, not seat count alone. Casons lists vehicles with seating and luggage capacity, including vans and larger vehicles. Tell the team how many large suitcases, carry-ons, prams or other bulky items you’re bringing before they confirm a vehicle.'],
        ['FAQ-33', 'Airport transfers', 'Add', 'Can I request a child seat or room for a wheelchair?', 'Ask before paying. Tell Casons the child’s age and size or explain whether the wheelchair folds and whether the passenger needs to stay seated in it. Get written confirmation of the equipment, vehicle suitability and any charge. A larger van is not automatically wheelchair-accessible.'],
        ['FAQ-45', 'Airport transfers', 'Add', 'Is an airport transfer the same as airport pickup for a self-drive car?', 'No. An airport transfer is a ride with a driver. A self-drive airport handover gives you the rental vehicle to drive yourself, subject to valid driving documents and confirmed collection details. Choose the right service when you book.'],
        ['FAQ-34', 'With driver', 'Start', 'Is self-drive or a car with driver better for a Sri Lanka road trip?', 'Choose self-drive if you have the required driving documents and want control over stops and timing. Choose a chauffeur-driven car if you would rather leave navigation, traffic and parking to a driver. Compare quotes for the same route and include all mileage, fuel, tolls and extras in the comparison.'],
        ['FAQ-35', 'With driver', 'Start', 'Does a Casons car-with-driver quote include fuel and highway tolls?', 'The published with-driver terms include the driver and fuel but exclude highway tolls and parking. They also calculate kilometres from the garage and back. Ask for the included hours and kilometres, any overnight driver costs and the rate for extra time or distance.'],
        ['FAQ-36', 'With driver', 'Add', 'Can I book a private car and driver from Colombo to Galle, Bentota or Yala?', 'Yes. Ask Casons for a chauffeur-driven itinerary with your preferred destinations, overnight stops, luggage and group size. For a multi-day trip, get the total price in writing and check mileage, tolls, parking and any driver accommodation or meal charges.'],
        ['FAQ-44', 'With driver', 'Add', 'How many hours and kilometres are included in a Colombo car-with-driver package?', 'The published terms list up to 10 hours and 100 km per day for Colombo running packages. Extra time and kilometres are charged separately. Check whether that package applies to your route and how the garage-to-garage mileage is calculated.'],
        ['FAQ-37', 'Corporate and groups', 'Start', 'Can a company arrange long-term vehicle leasing or fleet hire in Sri Lanka?', 'Casons offers corporate rental and publishes an operating lease and fleet management service. Tell the team how many vehicles you need, for how long, and where they will operate. Ask for a proposal that defines vehicle availability, maintenance, replacement arrangements and billing.'],
        ['FAQ-39', 'Corporate and groups', 'Start', 'Can I hire a 51-seater coach for a company outing in Sri Lanka?', 'Casons has advertised a 51-seater coach for corporate outings, group trips and events. Request availability for your dates and confirm the usable passenger seats, luggage space, pickup points and itinerary before booking.'],
        ['FAQ-38', 'Corporate and groups', 'Add', 'Can Casons arrange transport for a corporate event with several pickup points?', 'Yes, request a corporate transport quote with the event schedule, pickup points, passenger counts, luggage and return times. Ask Casons to recommend a mix of cars, vans or coaches and confirm how waiting, extra stops and schedule changes are charged.'],
        ['FAQ-42', 'Corporate and groups', 'Add', 'Is Rent & Own the same as a monthly rental or an operating lease?', 'No. Casons has promoted a separate Rent & Own scheme on selected vehicles. An operating lease is for use without transfer of ownership. Ask for current Rent & Own eligibility, total payments, end-of-term ownership conditions and availability in writing before committing.'],
        ['FAQ-40', 'Wedding and VIP', 'Add', 'Can I hire a wedding car with a chauffeur in Colombo?', 'Yes. Casons offers chauffeur-driven wedding and VIP car hire. Share the date, venues, photo stops and number of hours, and ask which cars are available. Confirm waiting time, decoration permissions and the final price in the package.'],
        ['FAQ-41', 'Wedding and VIP', 'Add', 'Can I book VIP transport or a limousine for a corporate guest or special event?', 'Yes. Casons offers premium chauffeur-driven transport, wedding and VIP hire, and limousine services. Share the itinerary, passenger count and luggage, then confirm the exact vehicle and any event or access requirements before booking.'],
        ['FAQ-46', 'Wedding and VIP', 'Add', 'Can we book one wedding car and a separate van or coach for guests?', 'Request a combined quote for the wedding car and guest transport. Give Casons the venues, ceremony times, passenger counts and planned trips between them. Ask the team to confirm both vehicles and whether the quote includes waiting or multiple transfers.'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $categoryIds = [];

            foreach (self::CATEGORIES as [$name, $slug, $description]) {
                $category = DB::table('faq_categories')->where('slug', $slug)->first();
                $now = now();

                if ($category) {
                    DB::table('faq_categories')->where('id', $category->id)->update([
                        'name' => $name,
                        'description' => $description,
                        'sort_order' => count($categoryIds) + 1,
                        'is_active' => true,
                        'deleted_at' => null,
                        'updated_at' => $now,
                    ]);
                    $categoryIds[$name] = $category->id;
                } else {
                    $categoryId = (string) Str::uuid();
                    DB::table('faq_categories')->insert([
                        'id' => $categoryId,
                        'name' => $name,
                        'slug' => $slug,
                        'description' => $description,
                        'sort_order' => count($categoryIds) + 1,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $categoryIds[$name] = $categoryId;
                }
            }

            foreach (self::FAQS as $index => [$sourceId, $category, $priority, $question, $answer]) {
                $now = now();
                $faqQuery = DB::table('faqs')->where('question', $question)->where('category', $category);
                $existingFaq = (clone $faqQuery)->first();
                $values = [
                    'faq_category_id' => $categoryIds[$category],
                    'answer' => $answer,
                    'sort_order' => $index + 1,
                    'is_featured' => $priority === 'Start',
                    'is_active' => true,
                    'deleted_at' => null,
                    'updated_at' => $now,
                ];

                if ($existingFaq) {
                    $faqQuery->update($values);
                } else {
                    DB::table('faqs')->insert(array_merge($values, [
                        'id' => (string) Str::uuid(),
                        'created_at' => $now,
                        'category' => $category,
                        'question' => $question,
                    ]));
                }
            }
        });
    }
}
