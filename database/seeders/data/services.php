<?php

/*
 * The two dropdowns of "What do you need?" on the Inquire page, in the order they
 * show them, with what is shown under the service once it is chosen.
 *
 * `requires_stones` is false for a service that asks for no stones: the page
 * skips the stones question for it. `fulfillment` is how the work reaches the
 * client: `delivery_or_pickup` asks Delivery or Pickup (an address only for a
 * delivery), `installed` asks no method and needs the installation address.
 * `fields` are the questions it asks besides
 * the stones (slugs of data/detail_fields.php), in the order they are asked,
 * each with whether it has to be answered.
 *
 * `has_applications` makes a service ask which application the work is for
 * (a third dropdown), from its type's services marked `is_application`. An
 * application is offered only there, not as a service of its own: its
 * project questions (area, fascia…) and stone types are asked in place of
 * the service's, and each stone is still asked what the service asks.
 *
 * `offers_backlit` makes it ask whether each stone of a backlit type
 * (`backlit` in data/stones.php) is backlit. Every service with stones does;
 * Installation Only, with none, does not. Under an application both have to.
 *
 * `asks_property_type` false skips "Residential or commercial?" for the
 * service: the furniture services do not ask it (none: asked).
 *
 * `image` is its picture card on the Inquire page (on the public disk, the
 * name printed in); an admin's own stays. One with none shows an icon.
 *
 * `delivery_note` is the line under "How would you like to get it?",
 * `schedule_note` the line under "When do you need it?", and `lead_days` the
 * fewest days from today the client may ask for it (none: today). All three
 * are the service form's to change.
 *
 * @var list<array{slug: string, image?: string, name: string, services: list<array{slug: string, image?: string, name: string, description: string, requires_stones: bool, fulfillment: 'delivery_or_pickup'|'installed', has_applications?: bool, is_application?: bool, offers_backlit?: bool, asks_property_type?: bool, delivery_note?: string, schedule_note?: string, lead_days?: int, features: list<string>, fields: array<string, bool>}>}>
 */

// How long a delivery takes: a ready-made piece, and one made for the client. Shown only once Delivery is picked.
$deliveryNote = 'Ready-made pieces are delivered within 5 to 7 days. Custom designs take longer; we will confirm the timeline in your quotation.';

return [
    [
        'slug' => 'natural-stone-applications',
        'image' => 'service-types/1c6adf1bd165b1b5ad883e30462769bf.jpg',
        'name' => 'Natural Stone & Installation',
        'services' => [
            [
                'slug' => 'slab-supply-only',
                'image' => 'services/2db0a08da50d228bfb108f91912de337.jpg',
                'name' => 'Slab Supply Only',
                'description' => 'Premium natural stone slabs supplied for your project.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'fulfillment' => 'delivery_or_pickup',
                'features' => ['Every stone type Regray carries', 'Sourcing based on your project requirements', 'Nationwide supply'],
                // Slabs supplied alone may come uncut: the edge is asked, not required.
                'fields' => ['quantity' => true, 'slab_size' => true, 'thickness' => true, 'edge_profile' => false, 'finish' => true],
            ],
            [
                'slug' => 'slab-supply-and-installation',
                'image' => 'services/64fb67b1c8fa0a69ed993d28627728a3.jpg',
                'has_applications' => true,
                'name' => 'Slab Supply and Installation',
                'description' => 'Premium natural stone slabs supplied and installed for your project.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'fulfillment' => 'installed',
                'features' => ['Every stone type Regray carries', 'Sourcing based on your project requirements', 'Nationwide installation'],
                'fields' => ['quantity' => true, 'slab_size' => true, 'thickness' => true, 'edge_profile' => true, 'finish' => true],
            ],
            [
                'slug' => 'installation-only',
                'image' => 'services/fc2e54d4fad5db8e0abf6c17b74533c1.jpg',
                'has_applications' => true,
                'name' => 'Installation Only',
                'description' => 'Natural stone installation for your project.',
                'requires_stones' => false,
                'fulfillment' => 'installed',
                'features' => ['Nationwide installation'],
                'fields' => [],
            ],
            [
                'slug' => 'wall-cladding',
                'image' => 'services/aaf31cf58b31da89ffefd40b437b40bb.jpg',
                'is_application' => true,
                'name' => 'Wall Cladding',
                'description' => 'Natural stone cladding for accent and feature walls.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'fulfillment' => 'installed',
                'features' => ['Accent and feature walls', 'Nationwide installation'],
                // Bookmatch is asked, not required: none picked is none wanted.
                'fields' => ['finish' => true, 'bookmatch' => false],
            ],
            [
                'slug' => 'countertop-backsplash',
                'image' => 'services/c471ff2270c5c6934a9d18f7e99db8ed.jpg',
                'is_application' => true,
                'name' => 'Countertop and Backsplash',
                'description' => 'Natural stone countertops cut and finished to your dimensions.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'fulfillment' => 'installed',
                'features' => ['Precision cutting and fabrication', 'Custom dimensions', 'Edge profiling and finishing'],
                'fields' => ['edge_profile' => true, 'finish' => true, 'fascia' => true],
            ],
            [
                'slug' => 'flooring',
                'image' => 'services/42a12804c4303ab20150f1f4b8c1e8b5.jpg',
                'is_application' => true,
                'name' => 'Flooring',
                'description' => 'Natural stone flooring for your project.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'fulfillment' => 'installed',
                'features' => ['Precision cutting and fabrication', 'Nationwide installation'],
                'fields' => ['finish' => true],
            ],
            [
                'slug' => 'staircase',
                'image' => 'services/d81a5eff6ba245d47602555429958d2e.jpg',
                'is_application' => true,
                'name' => 'Staircase',
                'description' => 'Natural stone staircases, from treads to finished edges.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'fulfillment' => 'installed',
                'features' => ['Custom dimensions', 'Edge profiling and finishing'],
                'fields' => ['edge_profile' => true, 'finish' => true],
            ],
            [
                'slug' => 'kitchen-islands',
                'image' => 'services/cbf72af723b932686c16ea0cf90a71de.jpg',
                'is_application' => true,
                'name' => 'Kitchen Islands',
                'description' => 'Natural stone kitchen islands cut and finished to your dimensions.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'fulfillment' => 'installed',
                'features' => ['Precision cutting and fabrication', 'Waterfall sides on request', 'Edge profiling and finishing'],
                'fields' => ['edge_profile' => true, 'finish' => true, 'waterfall_effect' => true],
            ],
            [
                'slug' => 'lavatories',
                'image' => 'services/009da6cf949e84bfa93b329c1e4f7609.jpg',
                'is_application' => true,
                'name' => 'Lavatories',
                'description' => 'Natural stone lavatory and vanity tops for your bathrooms.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'fulfillment' => 'installed',
                'features' => ['Precision cutting and fabrication', 'Custom dimensions', 'Edge profiling and finishing'],
                'fields' => ['edge_profile' => true, 'finish' => true],
            ],
            [
                'slug' => 'reception-area',
                'image' => 'services/fc2710b1a5ed9941edd9cacf66ed470d.jpg',
                'is_application' => true,
                'name' => 'Reception Area',
                'description' => 'Natural stone for reception counters, feature walls and lobby floors.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'fulfillment' => 'installed',
                'features' => ['Reception counters and desks', 'Feature walls behind the desk', 'Nationwide installation'],
                // A counter's edges are finished; the wall behind it may be bookmatched, if the client wants it.
                'fields' => ['edge_profile' => true, 'finish' => true, 'bookmatch' => false],
            ],
        ],
    ],
    [
        'slug' => 'custom-stone-furniture',
        'image' => 'service-types/47b61b0db71fa70cdef099d22f50ece3.jpg',
        'name' => 'Custom Stone Furniture',
        'services' => [
            [
                'slug' => 'center-tables',
                'image' => 'services/0aca87b67f26b4ae20215d450f9b9d2e.jpg',
                'name' => 'Center Tables',
                'description' => 'Made-to-order stone center and coffee tables.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'asks_property_type' => false,
                'fulfillment' => 'delivery_or_pickup',
                'delivery_note' => $deliveryNote,
                'lead_days' => 5,
                'features' => ['Center and coffee tables', 'Made to order to your specifications'],
                'fields' => ['table_shape' => true, 'table_base_design_center' => true, 'size' => true, 'seaters' => true, 'edge_profile' => true, 'finish' => true],
            ],
            [
                'slug' => 'side-tables',
                'image' => 'services/78d7916de5d2169ee25b193e41b620d5.jpg',
                'name' => 'Side Tables',
                'description' => 'Made-to-order stone side tables.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'asks_property_type' => false,
                'fulfillment' => 'delivery_or_pickup',
                'delivery_note' => $deliveryNote,
                'lead_days' => 5,
                'features' => ['Side and end tables', 'Made to order to your specifications'],
                'fields' => ['table_shape' => true, 'table_base_design_side' => true, 'size' => true, 'seaters' => true, 'edge_profile' => true, 'finish' => true],
            ],
            [
                'slug' => 'dining-tables',
                'image' => 'services/70dde8c5d3bc2ccd872c11554910b30f.jpg',
                'name' => 'Dining Tables',
                'description' => 'Made-to-order stone dining tables.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'asks_property_type' => false,
                'fulfillment' => 'delivery_or_pickup',
                'delivery_note' => $deliveryNote,
                'lead_days' => 5,
                'features' => ['Dining tables for 6 to 24 seaters', 'A base in wood, steel or the same stone', 'Made to order to your specifications'],
                'fields' => ['table_shape' => true, 'table_base_design_dining' => true, 'seaters' => true, 'edge_profile' => true, 'finish' => true],
            ],
            [
                'slug' => 'other-customized-furniture',
                'image' => 'services/0f23a091173762b006969e62417f6ca9.jpg',
                'name' => 'Other Customized Furniture',
                'description' => 'Any other stone furniture, made to order. Tell us what you have in mind.',
                'requires_stones' => true,
                'offers_backlit' => true,
                'asks_property_type' => false,
                'fulfillment' => 'delivery_or_pickup',
                'delivery_note' => $deliveryNote,
                'lead_days' => 5,
                'features' => ['Custom dimensions and designs', 'Made to order to your specifications'],
                'fields' => ['size' => true, 'finish' => true],
            ],
        ],
    ],
];
