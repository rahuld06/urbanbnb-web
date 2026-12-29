<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * Default content for the footer pages. Everything here is editable in the
 * admin panel afterwards; re-running this seeder will not overwrite edits.
 *
 * Privacy and Terms are marked needs_legal_review, which puts a visible warning
 * on the page. They are drafts describing what the software does, not legal
 * documents. Have a lawyer write the real ones.
 */
class PageSeeder extends Seeder
{
    public function run(): void
    {        foreach ($this->pages() as $page) {
            Page::firstOrCreate(['slug' => $page['slug']], $page);
        }

        $this->command->info('Content pages ready. Edit them at /admin/pages.');
        $this->command->warn('Privacy and Terms are drafts and are flagged for legal review on the page itself.');
    }

    private function pages(): array
    {
        return [
            [
                'slug' => 'how-urbanbnb-protection-works',
                'title' => 'How UrbanBNB Protection works',
                'excerpt' => 'Your money sits with us, not the host, until after your stay.',
                'footer_group' => 'support',
                'position' => 10,
                'body' => <<<'HTML'
<p>Booking somewhere sight unseen means trusting a stranger with your money. We take that risk off you by holding the payment ourselves until after your stay.</p>

<h2>What happens, step by step</h2>
<ol>
<li><strong>You pay when you book.</strong> The money leaves your account, but the host does not receive it. We hold the full amount.</li>
<li><strong>The host confirms within [reply_hours] hours.</strong> If they decline, or simply do not answer, you are refunded in full and nothing is charged.</li>
<li><strong>You arrive and check in.</strong> The host enters the code from your Trips page, which confirms you arrived.</li>
<li><strong>If everything is as described, the host is paid.</strong> The money moves to their verified bank account [payout_time], minus our fee.</li>
</ol>

<h2>If something is wrong</h2>
<p>Tell us within [problem_hours] hours of check-in. Raising an issue freezes the payout immediately, so the money stays with us while we look into it. Send photos if you have them. We may refund you in full, decide for the host, or split it, depending on what we find.</p>

<h2>What this does not cover</h2>
<p>Escrow protects your payment. It is not insurance, and it does not cover personal belongings, travel costs or anything that happens away from the property. For anything of that sort, use your own travel insurance.</p>

<h2>Why the host agrees to this</h2>
<p>Because it cuts both ways. Every booking a host receives is already paid for before a guest walks through the door, so they are never chasing payment after the fact.</p>
HTML,
            ],
            [
                'slug' => 'cancellation-options',
                'title' => 'Cancelling a booking',
                'excerpt' => 'Cancel any time before you check in. What comes back depends on the policy shown on the stay.',
                'footer_group' => 'support',
                'position' => 20,
                'body' => <<<'HTML'
<h2>Before you check in</h2>
<p>Cancel from your <strong>Trips</strong> page. Before you confirm, it shows exactly how much comes back. That depends on the cancellation policy the host chose, which is shown on the stay before you book:</p>
<p>[cancellation_rules]</p>
<p>A full refund includes our fee. On a partial refund our fee is not returned. A security deposit always comes back in full.</p>
<ul>
<li><strong>Before the host has confirmed:</strong> the hold on your card is released.</li>
<li><strong>After the host has confirmed:</strong> your refund goes to the card or account you paid from.</li>
</ul>
<p>Refunds usually reach your bank within five to seven working days, depending on your bank rather than on us.</p>

<h2>After you have checked in</h2>
<p>Once you are in the property, the cancel button is gone. If the place is not what was described, raise an issue instead within [problem_hours] hours of check-in. That freezes the host's payout while we look at it.</p>

<h2>If the host cancels</h2>
<p>You are refunded in full, automatically. Hosts who cancel confirmed bookings repeatedly are removed from the platform.</p>

<h2>If the host never responds</h2>
<p>A request expires after [reply_hours] hours. Nothing is charged, and you are free to book elsewhere.</p>

<h2>Serious disruptions</h2>
<p>Floods, landslides, strikes, a property that becomes unsafe: contact us. We can refund outside the normal rules when circumstances clearly warrant it.</p>
HTML,
            ],
            [
                'slug' => 'report-a-safety-concern',
                'title' => 'Report a safety concern',
                'excerpt' => 'If you are in danger, call the emergency services first. Then tell us.',
                'footer_group' => 'support',
                'position' => 30,
                'body' => <<<'HTML'
<h2>If you are in immediate danger</h2>
<p>Call <strong>112</strong>, the all-in-one emergency number in India, or <strong>100</strong> for police. Your safety comes before any booking, refund or policy. Deal with the emergency first and tell us afterwards.</p>

<h2>Tell us as soon as you can</h2>
<p>Message us on WhatsApp or call the number in the footer. Have your booking reference ready. Safety reports go to the front of the queue.</p>

<h2>What counts</h2>
<ul>
<li>The property is unsafe: exposed wiring, a gas leak, no working lock, a fire exit that is blocked.</li>
<li>The listing was seriously misrepresented, or the address does not exist.</li>
<li>Someone entered the property without warning or permission.</li>
<li>Threats, harassment or discrimination, by anyone.</li>
<li>A host or guest asked you to pay or communicate off the platform, which usually means a scam.</li>
</ul>

<h2>What we do</h2>
<p>We freeze the payment so the host is not paid while we investigate, contact both sides, and can refund you, suspend the account, or remove the listing. Serious matters are reported to the authorities.</p>

<h2>Keep it on the platform</h2>
<p>Book, pay and message through us. Anyone asking for a bank transfer, UPI payment or cash outside UrbanBNB is putting you outside every protection described here.</p>
HTML,
            ],
            [
                'slug' => 'how-and-when-you-get-paid',
                'title' => 'How and when hosts get paid',
                'excerpt' => 'Released [payout_time], straight to your bank account.',
                'footer_group' => 'hosting',
                'position' => 10,
                'body' => <<<'HTML'
<h2>The timing</h2>
<p>A guest pays when they book, and we hold that money. Your share is released [payout_time] and goes to the bank account or UPI ID you registered. Most payouts arrive the same day by IMPS or NEFT, and you will see the bank reference number against the booking.</p>

<h2>What you receive</h2>
<p>Your nightly rate plus your cleaning fee, minus our commission. The guest also pays a separate service fee on top, which does not come out of your side.</p>
<p>Example, on a five-night stay at ₹5,000 with a ₹1,000 cleaning fee: the booking is ₹26,000, our commission comes off that, and the rest is yours. Your exact figures appear on the payout statement for each stay.</p>

<h2>Before your first payout</h2>
<ul>
<li>Your account must be approved, which means your documents have been checked.</li>
<li>You must have added a bank account or UPI ID, and it must pass our ₹1 verification.</li>
<li>The name on that account must match the name on your PAN.</li>
</ul>

<h2>Why payouts can be held</h2>
<ul>
<li><strong>A guest raised an issue</strong> within [problem_hours] hours of check-in. The money stays with us until it is resolved.</li>
<li><strong>You changed your bank details.</strong> Payouts pause for [bank_pause_hours] hours, which protects you if someone gets into your account.</li>
<li><strong>A large payout</strong> is checked by a person before it goes out.</li>
</ul>

<h2>Statements and tax</h2>
<p>Every payout has a statement showing the gross amount, our commission and what reached your bank. Tax on your earnings is your responsibility. Speak to a chartered accountant about GST and income tax on rental income.</p>
HTML,
            ],
            [
                'slug' => 'hosting-responsibly',
                'title' => 'Hosting responsibly',
                'excerpt' => 'What we expect from hosts, and what will get a listing removed.',
                'footer_group' => 'hosting',
                'position' => 20,
                'body' => <<<'HTML'
<h2>Be accurate</h2>
<p>Photographs must be of the actual property, taken recently. List the real number of rooms and beds. If there is building work next door, or water comes on for two hours a day, say so. Most disputes we see come from a listing that oversold the place, not from a bad guest.</p>

<h2>Be ready</h2>
<ul>
<li>Answer booking requests within [reply_hours] hours, or they expire.</li>
<li>Keep your calendar honest, so you are not cancelling on people.</li>
<li>Be reachable on arrival day, and check your guest in promptly.</li>
<li>Clean between stays, properly.</li>
</ul>

<h2>Safety basics</h2>
<ul>
<li>Working locks on the front door and every bedroom.</li>
<li>A smoke alarm, and a fire extinguisher if you cook with gas.</li>
<li>Electrical work done by an electrician, not improvised.</li>
<li>No hidden cameras anywhere, ever. Disclose any camera outside the property.</li>
<li>Emergency numbers written down somewhere obvious.</li>
</ul>

<h2>Your legal position</h2>
<p>Check that short-term letting is allowed where you are: your society rules, your lease, your municipal rules, and state registration requirements. Some cities require you to register guests with the police. That obligation is yours, not ours.</p>

<h2>What gets you removed</h2>
<ul>
<li>Asking guests to pay outside the platform.</li>
<li>Photographs of a property that is not yours.</li>
<li>Repeatedly cancelling confirmed bookings.</li>
<li>Discrimination on caste, religion, gender, marital status, disability or where someone is from.</li>
<li>Entering an occupied property without permission.</li>
</ul>
HTML,
            ],
            [
                'slug' => 'about-us',
                'title' => 'About UrbanBNB',
                'excerpt' => 'A holiday rental marketplace built around one idea: hold the money until the stay is over.',
                'footer_group' => 'company',
                'position' => 10,
                'body' => <<<'HTML'
<p>UrbanBNB is a marketplace for holiday rentals in India. Guests book a place, we hold the payment, and the host is paid [payout_time].</p>

<h2>Why it works that way</h2>
<p>Paying a stranger in advance for a place you have never seen is the weak point in every rental marketplace. Holding the money until after check-out fixes the incentive: a host earns by delivering what they advertised.</p>

<h2>What we check</h2>
<p>Every host is verified before their first listing goes live: photo ID, PAN, and proof the property is theirs. Every listing is reviewed by a person before it is published. Payout accounts are verified with a ₹1 test credit.</p>

<h2>Talk to us</h2>
<p>One number and one inbox, for guests and hosts alike. The details are in the footer.</p>
HTML,
            ],
            [
                'slug' => 'careers',
                'title' => 'Careers',
                'excerpt' => 'We are small, and we hire slowly.',
                'footer_group' => 'company',
                'position' => 20,
                'body' => <<<'HTML'
<p>We are a small team building a marketplace where trust is the product. When we have openings, they are listed here.</p>

<h2>Interested anyway?</h2>
<p>Write to us at the support address in the footer with what you have built and what you would want to work on. We read everything, and we answer the ones that fit.</p>

<h2>What we look for</h2>
<ul>
<li>Care about the details that other people skip.</li>
<li>Comfort with the fact that mistakes here involve someone's money.</li>
<li>Plain writing and plain speaking.</li>
</ul>
HTML,
            ],
            [
                'slug' => 'privacy',
                'title' => 'Privacy policy',
                'excerpt' => 'What we collect, why, and how long we keep it.',
                'footer_group' => 'legal',
                'position' => 10,
                'needs_legal_review' => true,
                'body' => <<<'HTML'
<h2>What we collect</h2>
<ul>
<li><strong>Account details:</strong> name, email, phone number.</li>
<li><strong>From hosts:</strong> identity documents, PAN, proof of property ownership, and bank or UPI details for payouts.</li>
<li><strong>Bookings:</strong> dates, the property, the amount, and check-in records.</li>
<li><strong>Payments:</strong> handled by our payment provider. Full card numbers never reach our servers.</li>
<li><strong>Disputes:</strong> anything you send us as evidence.</li>
</ul>

<h2>What we do not store</h2>
<p>We do not store Aadhaar numbers. Hosts are asked to mask them before uploading any ID. We do not store full bank account numbers: those go to the payout provider, and we keep only the last four digits and the IFSC. We do not store card details at all.</p>

<h2>Why we collect it</h2>
<p>To operate bookings and payouts, to verify who hosts are, to resolve disputes, to meet tax and regulatory obligations, and to prevent fraud.</p>

<h2>Who we share it with</h2>
<ul>
<li><strong>Payment and payout providers</strong>, to move money.</li>
<li><strong>KYC providers</strong>, to verify identity documents.</li>
<li><strong>The other party to a booking</strong>, in limited form: a host sees a guest's name, not their phone number, and the exact address reaches a guest only once the booking is confirmed.</li>
<li><strong>Authorities</strong>, where the law requires it.</li>
</ul>
<p>We do not sell personal data.</p>

<h2>How long we keep it</h2>
<p>Financial records are kept as long as tax law requires. Verification documents are kept while the account is active and for a period afterwards. Ask us to delete your account and we will, apart from records we are legally required to retain.</p>

<h2>Your rights</h2>
<p>You can ask for a copy of your data, ask for corrections, or ask for deletion. Write to the support address in the footer.</p>
HTML,
            ],
            [
                'slug' => 'terms',
                'title' => 'Terms of service',
                'excerpt' => 'The agreement between you and us when you use UrbanBNB.',
                'footer_group' => 'legal',
                'position' => 20,
                'needs_legal_review' => true,
                'body' => <<<'HTML'
<h2>What we are</h2>
<p>UrbanBNB is a marketplace. We list properties, take payments, hold them, and pay hosts. The stay itself is an agreement between the guest and the host. We do not own, run or inspect the properties in person.</p>

<h2>Bookings and payment</h2>
<ul>
<li>A booking is confirmed only when the host accepts it, or immediately where instant booking is on.</li>
<li>The guest pays at the time of booking. We hold the money and release it to the host [payout_time].</li>
<li>Our fees are shown before you pay. The guest pays a service fee; the host pays a commission.</li>
<li>Prices are in Indian rupees.</li>
</ul>

<h2>Cancellations</h2>
<p>A guest may cancel any time before check-in. The refund follows the cancellation policy shown on the stay when it was booked. Once checked in, cancellation is replaced by raising an issue within [problem_hours] hours. Repeated cancellations by a host may cost them their account.</p>

<h2>Disputes</h2>
<p>Raise an issue within [problem_hours] hours of checking in and we will hold the payout while we look at it. We decide on the evidence both sides provide, and we may refund in full, in part, or not at all. This does not affect your right to go to court or to a consumer forum.</p>

<h2>What hosts promise</h2>
<ul>
<li>The listing is accurate, and the property is theirs to let.</li>
<li>Letting it short term is lawful where they are.</li>
<li>The property is safe, clean and available on the dates booked.</li>
<li>Their own taxes are their responsibility.</li>
</ul>

<h2>What guests promise</h2>
<ul>
<li>To treat the property with care and follow the house rules.</li>
<li>Not to exceed the number of guests booked.</li>
<li>To pay for damage they cause.</li>
</ul>

<h2>What is not allowed</h2>
<p>Paying or being paid outside the platform, listing a property that is not yours, false claims to obtain a refund, harassment, and discrimination. Any of these can end the account.</p>

<h2>Liability</h2>
<p>We are responsible for handling your money correctly and for operating this service. We are not responsible for what happens during a stay, beyond the protections described here. Nothing in these terms removes rights you have under Indian consumer law.</p>

<h2>Governing law</h2>
<p>These terms are governed by Indian law.</p>
HTML,
            ],
            // Linked in the arrival message for stays in Shillong once published (see ArrivalGuide).
            [
                'slug' => 'city-guide-shillong',
                'title' => 'Shillong city guide',
                'excerpt' => 'Getting here, getting around, and what to see and eat.',
                'footer_group' => 'none',
                'position' => 50,
                // A draft: only admins see it until someone who knows the city has checked it.
                'is_published' => false,
                'body' => <<<'HTML'
<h2>Getting here</h2>
<ul>
<li><strong>From Guwahati:</strong> most visitors fly or take the train to Guwahati and come up by road. Allow three to four hours from the airport, more if there is traffic at Jorabat or heavy rain.</li>
<li><strong>Taxis:</strong> you can take a whole car or a seat in a shared one. Shared cars leave when they are full, so mornings are quickest. Agree the fare before you set off.</li>
<li><strong>Shillong airport (Umroi):</strong> it has fewer flights. Arrange your car into town before you land.</li>
</ul>

<h2>Getting around</h2>
<ul>
<li>Shared local taxis run set routes through the city. Say where you are going before you get in.</li>
<li>For a day trip, book a car for the whole day. Your host can often suggest a driver: ask in your booking chat.</li>
<li>Traffic is slow at school and office times, so leave early.</li>
</ul>

<h2>In the city</h2>
<ul>
<li><strong>Ward's Lake:</strong> a garden and lake in the centre, good for a slow walk.</li>
<li><strong>Don Bosco Museum:</strong> the cultures of the North East over several floors, with a skywalk on the roof. Usually closed on Sundays.</li>
<li><strong>Police Bazar:</strong> the main shopping area, busiest in the evening.</li>
<li><strong>Iewduh (Bara Bazar):</strong> the large traditional market. Go in the daytime, and ask before taking photos of people.</li>
</ul>

<h2>Day trips</h2>
<ul>
<li><strong>Umiam Lake (Barapani):</strong> about 15 km north, on the road from Guwahati.</li>
<li><strong>Elephant Falls:</strong> about 12 km away, reached by steps that get slippery when wet.</li>
<li><strong>Mawphlang Sacred Grove:</strong> about 25 km away. Go with a local guide, and take nothing out of the forest, not even a leaf.</li>
<li><strong>Sohra (Cherrapunji):</strong> waterfalls, caves and living root bridges. Give it a full day, or stay a night.</li>
</ul>
<p>Opening days, tickets and access change, so check before you travel, especially for Shillong Peak.</p>

<h2>What to eat</h2>
<ul>
<li><strong>Jadoh:</strong> rice cooked with meat, usually pork.</li>
<li><strong>Dohneiiong:</strong> pork in black sesame.</li>
<li><strong>Tungrymbai:</strong> fermented soya bean, strong and worth trying.</li>
</ul>
<p>Many local dishes contain pork, so ask if you do not eat it.</p>

<h2>Good to know</h2>
<ul>
<li><strong>Weather:</strong> evenings are cool all year and winter nights are cold. The heaviest rain is from June to September. Bring a layer, a rain jacket and shoes with grip.</li>
<li><strong>Sundays:</strong> many shops and restaurants close, so plan meals ahead.</li>
<li><strong>Cash:</strong> carry some for shared taxis, markets and day trips.</li>
<li><strong>Emergencies:</strong> call 112 for police, fire or ambulance.</li>
</ul>
HTML,
            ],
        ];
    }
}
