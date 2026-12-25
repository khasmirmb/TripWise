<?php

/*
 * Everything an administrator can change under Settings. This one list drives the form, the
 * validation and the defaults: add a field here and read it with Setting::get('key').
 * Until something is saved, the default below is what the site shows.
 *
 * type: text | textarea | email | tel | url | number | percent | toggle | photo | choice (with 'options')
 * 'when' => ['other_field', 'value'] shows a field only while another one has that value.
 * photo defaults are paths inside public/. percent is the number people type (2.5 means 2.5%).
 */

$text = fn (string $label, string $default = '', array $more = []) => ['type' => 'text', 'label' => $label, 'default' => $default] + $more;
$long = fn (string $label, string $default = '', array $more = []) => ['type' => 'textarea', 'label' => $label, 'default' => $default] + $more;
$photo = fn (string $label, string $default, array $more = []) => ['type' => 'photo', 'label' => $label, 'default' => $default] + $more;
$toggle = fn (string $label, bool $default = true, array $more = []) => ['type' => 'toggle', 'label' => $label, 'default' => $default] + $more;
$percent = fn (string $label, float $default, array $more = []) => ['type' => 'percent', 'label' => $label, 'default' => $default] + $more;
$number = fn (string $label, int $default, int $min, int $max, array $more = []) => ['type' => 'number', 'label' => $label, 'default' => $default, 'min' => $min, 'max' => $max] + $more;

return [
    'tabs' => [
        'brand' => [
            'label' => 'Brand',
            'about' => 'The name, logo and short line people know you by.',
            'fields' => [
                'site_name' => $text('Name', env('APP_NAME', 'TripWise'), ['max' => 40, 'required' => true]),
                'tagline' => $long('One line about you', 'Ferry tickets across the Philippines. Search sailings, pay, pick your seats and board with your e-ticket.', ['max' => 200, 'hint' => 'Shown in the footer.']),
                'meta_description' => $long('Text for search engines', 'Book ferry tickets online: search sailings, pay, pick your seat and board with an e-ticket.', ['max' => 160]),
            ],
        ],
        'home' => [
            'label' => 'Home page',
            'about' => 'The first thing visitors see, and which sections follow it.',
            'fields' => [
                'hero_style' => ['type' => 'choice', 'label' => 'Top of the home page', 'default' => 'map', 'options' => ['map' => 'Route map', 'sea' => 'Living sea', 'photo' => 'Photo']],
                'hero_title' => $text('Headline', 'Where are you sailing?', ['max' => 80, 'required' => true, 'hint' => 'On the living sea it is not shown, only read aloud and used by search engines.']),
                'hero_photo' => $photo('Main photo', 'images/place2.jpg', ['when' => ['hero_style', 'photo']]),
                'hero_photo_alt' => $text('What the photo shows', 'A blue and white ferry crossing calm water towards the hills of Basilan Island under morning cloud', ['max' => 200, 'hint' => 'Read aloud to people who cannot see the photo.', 'when' => ['hero_style', 'photo']]),
                'hero_caption' => $text('Photo caption', 'On the way to Basilan Island', ['max' => 60, 'when' => ['hero_style', 'photo']]),
                'show_sailings' => $toggle('Show next sailings'),
                'sailings_title' => $text('Next sailings heading', 'Next sailings', ['max' => 60]),
                'show_fleet' => $toggle('Show the vessels'),
                'fleet_title' => $text('Vessels heading', 'The vessels you will board', ['max' => 60]),
                'show_steps' => $toggle('Show how booking works'),
                'steps_title' => $text('How booking works heading', 'How booking works', ['max' => 60]),
                'show_manage' => $toggle('Show find my booking'),
                'manage_title' => $text('Find my booking heading', 'Already booked?', ['max' => 60]),
            ],
        ],
        'photos' => [
            'label' => 'Photos',
            'about' => 'The pictures on the other pages.',
            'fields' => [
                'booking_photo' => $photo('Search page', 'images/bg-booking.jpg'),
                'contact_photo' => $photo('Contact page', 'images/bg-booking.jpg'),
            ],
        ],
        'contact' => [
            'label' => 'Contact details',
            'about' => 'Shown on the contact page and in the footer. Leave one empty to hide it.',
            'fields' => [
                'contact_email' => ['type' => 'email', 'label' => 'Email', 'default' => ''],
                'contact_phone' => ['type' => 'tel', 'label' => 'Phone', 'default' => ''],
                'contact_address' => $text('Ticket office address', '', ['max' => 200]),
                'office_hours' => $text('Office hours', '', ['max' => 120]),
            ],
        ],
        'notice' => [
            'label' => 'Announcement',
            'about' => 'One line at the top of every public page, for a cancelled trip or a holiday schedule.',
            'fields' => [
                'notice_on' => $toggle('Show the announcement', false),
                'notice_text' => $text('Announcement', '', ['max' => 160]),
                'notice_link' => ['type' => 'url', 'label' => 'Link for more (optional)', 'default' => ''],
            ],
        ],
        'booking' => [
            'label' => 'Booking rules',
            'about' => 'How long places are kept and how many people fit in one booking.',
            'fields' => [
                'hold_online_minutes' => $number('Time to finish paying online', 30, 5, 120, ['suffix' => 'minutes', 'hint' => 'For new bookings. Bookings already made keep their time.']),
                'hold_counter_hours' => $number('Time to pay at the port', 24, 1, 168, ['suffix' => 'hours', 'hint' => 'An unpaid booking gives its seats back after this, or when the ferry leaves. For new bookings. Bookings already made keep their time.']),
                'max_passengers' => $number('Most passengers in one booking', 20, 1, 50),
                'cutoff_minutes' => $number('Stop online booking before departure', 0, 0, 1440, ['suffix' => 'minutes', 'hint' => '0 keeps booking open until the ferry leaves.']),
            ],
        ],
        'terminal' => [
            'label' => 'Arrival and boarding',
            'about' => 'What passengers do before a ferry leaves, counted back from its departure time.',
            'fields' => [
                'checkin_opens_minutes' => $number('Check-in opens', 180, 15, 720, ['suffix' => 'minutes before']),
                'arrive_minutes' => $number('Be at the port', 120, 10, 720, ['suffix' => 'minutes before']),
                'boarding_opens_minutes' => $number('Boarding starts', 60, 5, 360, ['suffix' => 'minutes before']),
                'boarding_closes_minutes' => $number('Boarding closes', 15, 0, 120, ['suffix' => 'minutes before']),
            ],
        ],
        'payments' => [
            'label' => 'Payments',
            'about' => 'The ways customers can pay, and the charge each one adds.',
            'fields' => [
                'pay_counter' => $toggle('Pay at the port'),
                'pay_gcash' => $toggle('GCash'),
                'charge_gcash' => $percent('GCash charge', 2.5),
                'pay_paymaya' => $toggle('Maya'),
                'charge_paymaya' => $percent('Maya charge', 2.0),
                'pay_grab_pay' => $toggle('GrabPay'),
                'charge_grab_pay' => $percent('GrabPay charge', 2.2),
                'pay_card' => $toggle('Card'),
                'charge_card' => $percent('Card charge', 3.5),
            ],
        ],
        'discounts' => [
            'label' => 'Discounts',
            'about' => 'Taken off the fare of each passenger who qualifies, never off their companions. New bookings only.',
            'fields' => [
                'discount_senior' => $percent('Senior citizen', 20),
                'discount_pwd' => $percent('Person with disability (PWD)', 20),
                'discount_student' => $percent('Student', 10),
            ],
        ],
    ],
];
