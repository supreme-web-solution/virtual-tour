<?php

namespace Database\Seeders;

use App\Models\AgencyResource;
use Illuminate\Database\Seeder;

/**
 * Starter content for the resource centre. "{agency}" is replaced with the
 * reader's agency name. Admins can change or add to these afterwards.
 */
class AgencyResourceSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->resources() as $position => [$category, $title, $summary, $body]) {
            AgencyResource::firstOrCreate(
                ['title' => $title],
                ['category' => $category, 'summary' => $summary, 'body' => $body, 'position' => $position],
            );
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: string}>
     */
    protected function resources(): array
    {
        return [
            ['guide', 'Win your first client in two weeks', 'A simple daily plan from nothing to a signed job.', <<<'TEXT'
Days 1-2: Pick one kind of business
Choose hotels, restaurants, real estate, schools, gyms or event venues. One kind means one pitch you get good at.

Days 3-4: Make one sample tour
Tour a place you can get into for free: a friend's shop, a church hall, a cafe. This is what you show.

Days 5-6: Set up shop
Publish your website and add two or three services with clear prices.

Days 7-9: Build a list
Find businesses in your area and save 30 of them as prospects.

Days 10-12: Reach out
Contact 10 a day. Walking in works best, then a call, then a message. Show the sample on your phone.

Days 13-14: Follow up
Send a proposal to everyone who showed interest, the same day. Follow up two days later.

What to expect
Most will not answer. Two or three real conversations out of 30 is normal and enough to start.
TEXT],
            ['guide', 'Capture a space well', 'How to photograph rooms so the tour looks professional.', <<<'TEXT'
Before you go
- Charge the camera and phone, and clear storage.
- Ask the client to tidy, open curtains and turn lights on.
- Agree which rooms are in and which are private.

On site
- Shoot when daylight is good and the place is quiet.
- Keep the camera level, at about chest height (1.4 m).
- Stand near the middle of the room, not in a corner.
- Take one position per room, two for large rooms, and one in each doorway you walk through.
- Stay out of the frame and keep people out unless they agreed to be in it.

Before you leave
- Check every photo for blur and for faces, documents or screens that should not be public.
- Note the order of rooms so you can link them.
TEXT],
            ['guide', 'Price your work', 'Charge for the value, cover your costs, keep earning monthly.', <<<'TEXT'
Three parts to a price
1. Setup: a fee for the visit, the capture and building the tour.
2. Size: a price for each room or space beyond the first few.
3. Care: a monthly or yearly fee to keep the tour online and up to date.

Work out your floor
Add up transport, your time (including editing and meetings) and the software you pay for. Never go below that.

Offer three options
Basic, Standard and Premium. Most people pick the middle one.

Take a deposit
Ask for 50% before you shoot and 50% when the client approves.
TEXT],
            ['guide', 'Deliver a job and get paid', 'The order that avoids unpaid work and endless changes.', <<<'TEXT'
1. Send a proposal that lists exactly what is included.
2. When it is accepted, send the deposit invoice.
3. Book the visit once the deposit arrives.
4. Build the tour and use "Request approval" so the client reviews it in their portal.
5. Make one round of changes. Further changes are extra.
6. After approval, send the balance invoice, then share the embed code.
7. Add the monthly or yearly hosting so it bills itself.
TEXT],
            ['script', 'Walk-in pitch', 'Thirty seconds at the front desk.', <<<'TEXT'
"Hello, my name is ______ from {agency}. Is the manager or owner around? I will take one minute.

We make walk-through virtual tours, so people can look inside your place on their phone before they visit. Here is one. [show it]

People who can see a place first are more comfortable booking it. Would it help if I sent you a price for yours?"

If they say yes: take their name and email or WhatsApp, and send the proposal today.
If they are busy: "When is a quieter time to come back?"
TEXT],
            ['script', 'Phone call', 'Get a meeting, do not try to sell on the call.', <<<'TEXT'
"Good morning, is that ______? My name is ______ from {agency}. Have I caught you at an okay time?

I was looking at your business online and noticed people cannot see inside before visiting. We fix that with a virtual tour they can open from Google or WhatsApp.

I am in your area on ______. Could I show you a short example for five minutes?"

If they ask the price: "It depends on the size. That is why five minutes helps: I will give you an exact figure."
TEXT],
            ['script', 'Follow-up message', 'Send two days after a visit or proposal.', <<<'TEXT'
Hi ______,

It was good to speak with you about showing ______ online. Here is the example again: ______

I have a free slot next week to capture your space. Shall I hold it for you?

______
{agency}
TEXT],
            ['script', 'When they say it is too expensive', 'Answer the worry without cutting your price straight away.', <<<'TEXT'
"I understand. Can I ask what one new booking or customer is worth to you?

If the tour brings even one or two of those, it has paid for itself, and it keeps working for as long as it is online.

If the budget is tight, we can start with your most important rooms and add the rest later. Which would you show first?"

Lower the scope before you lower the price.
TEXT],
            ['template', 'Service agreement', 'A plain agreement to adapt. Have a lawyer check it for your country.', <<<'TEXT'
SERVICE AGREEMENT

Between: {agency} ("we") and ______ ("you")
Date: ______

1. What we will deliver
A virtual tour of ______ covering these spaces: ______

2. Price and payment
Total: ______. 50% is paid before the visit and 50% when you approve the tour.

3. Timing
The visit is on ______. You will receive the tour for review within ______ days.

4. Changes
One round of changes is included. Further changes are priced separately.

5. Hosting
Hosting costs ______ per month or year. If it is not paid, the tour may be paused until it is.

6. Permission and privacy
You confirm you may allow these spaces to be photographed and published, and that people shown have agreed.

7. Ownership
Once paid in full, you may use the tour to promote your business. We may show it as an example of our work unless you ask us not to.

8. Cancelling
Either side may cancel in writing. Work already done remains payable.

Signed for {agency}: ____________
Signed by client: ____________
TEXT],
            ['template', 'Shoot-day checklist', 'Send to the client the day before.', <<<'TEXT'
Hi ______, we are looking forward to capturing ______ tomorrow at ______.

To get the best result, please:
- Tidy and clean the areas to be shown
- Put away papers, personal items and anything private
- Make sure all lights work and curtains can be opened
- Let staff know, so they can stay out of shot
- Have someone on site who can unlock rooms

See you then,
{agency}
TEXT],
            ['template', 'Handover message', 'Send when the finished tour is delivered.', <<<'TEXT'
Hi ______,

Your virtual tour is ready: ______

Three things to do today to get value from it:
1. Add it to your website with the embed code in your portal.
2. Share the link on your WhatsApp status and social pages.
3. Add the link to your Google Business Profile.

If you know another business that would like one, we would be glad to meet them.

Thank you,
{agency}
TEXT],
        ];
    }
}
