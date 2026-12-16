<?php

/*
 * Regray's public details, as search engines read them on the landing, About
 * and Contact pages (App\Support\PageMeta). The pages themselves show theirs
 * from resources/js/components/public/public-links.ts: change both together.
 */
return [

    'name' => 'Regray Design Group',
    'also_known_as' => ['Regray', 'Regray Stone'],
    'registered_name' => 'Regray Stone & Furnitures Corp',

    'email' => 'info@regraystone.com',
    'phone' => '+639454361056',

    'address' => [
        'street' => 'Calcan Building, 1195 Chino Roces Avenue, corner Yakal Street, San Antonio',
        'city' => 'Makati City',
        'region' => 'Metro Manila',
        'country' => 'PH',
    ],

    // Every day, showroom hours.
    'hours' => ['opens' => '10:00', 'closes' => '18:00'],

    'price_range' => '₱5,000 to ₱3,000,000',

    'socials' => [
        'https://www.instagram.com/regraystoneph/',
        'https://www.facebook.com/Regraystone',
        'https://ph.pinterest.com/regraystone/',
        'https://www.youtube.com/@regraystone',
        'https://www.tiktok.com/@regraystone',
        'https://ph.linkedin.com/company/regraystone',
    ],

];
