<?php

/*
 * The demo Backlog (BackJobSeeder): the closed demo inquiries' service
 * coordinators, and back jobs in every status, each taken there step by step
 * through BackJobService by the people whose step it is.
 *
 * `coordinators`: who looks after each closed inquiry, given by the logistics
 * member who closed it, at the close. A coordinator is a person id from
 * clients.php's `people`, or `service_coordinator` for the demo account.
 * `sales`, if given, is assigned to the inquiry then by the owner (amara), as
 * its sales contact for the back jobs: sales reads only the back jobs of the
 * inquiries it handles, so this gives the demo sales@example.com account a
 * Backlog (INQ-1042 had no sales member assigned).
 *
 * Every demo role account has back jobs of its own and some under Needs my
 * action: service_coordinator@ holds INQ-1041 and INQ-1042, sales@ handles
 * INQ-1042, logistics@ (`by` => 'logistics') proposes and works some visits,
 * and accounting@ bills and records most payments.
 *
 * `back_jobs`: `shows` is the status each must end at (the seeder stops if
 * not). Each step is at `at` = [day, hour], days from today (always in the
 * past) at that hour; a visit's `visit` = [day, hour, hours long] may be in
 * the future, and must come after the step that proposes it. Who takes a step
 * is the step's own person:
 *
 * - log, handOff, approve, reject, cancel: the inquiry's coordinator;
 * - scope, quote, revise, won, declined: the inquiry's sales handler;
 * - propose, process: `by`, a logistics member (default tomas);
 * - bill, paid: `by`, an accounting member (default accounting@example.com).
 *
 * Out of scope, amounts are in pesos.
 */

return [
    'coordinators' => [
        'INQ-1041' => ['coordinator' => 'service_coordinator', 'by' => 'tomas'],
        'INQ-1042' => ['coordinator' => 'service_coordinator', 'by' => 'tomas', 'sales' => 'sales'],
        'INQ-1049' => ['coordinator' => 'carmela', 'by' => 'tomas'],
    ],

    'back_jobs' => [
        // Waiting on sales.
        [
            'inquiry' => 'INQ-1041',
            'title' => 'Hairline crack on the counter edge',
            'concern' => 'The client found a hairline crack along the front edge of the outdoor kitchen counter, near the sink cut-out. It does not catch a fingernail yet.',
            'shows' => 'awaiting_scope',
            'steps' => [
                ['at' => [-1, 10], 'do' => 'log'],
            ],
        ],

        // In scope: every step of the route, one back job per step.
        [
            'inquiry' => 'INQ-1042',
            'title' => 'Two pavers rocking by the pool gate',
            'concern' => 'Two travertine pavers by the pool gate rock when stepped on. The client thinks the bedding washed out in the last heavy rain.',
            'shows' => 'for_logistics',
            'steps' => [
                ['at' => [-3, 9], 'do' => 'log'],
                ['at' => [-2, 14], 'do' => 'scope', 'scope' => 'in_scope', 'note' => 'Within the installation warranty.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1049',
            'title' => 'Grout lifting by the window wall',
            'concern' => 'The grout is lifting in a strip along the window wall, about two metres long. Staff have taped it so chairs do not catch.',
            'shows' => 'with_logistics',
            'steps' => [
                ['at' => [-4, 11], 'do' => 'log'],
                ['at' => [-3, 10], 'do' => 'scope', 'scope' => 'in_scope', 'note' => 'Grout failure within the first year: covered.'],
                ['at' => [-2, 9], 'do' => 'handOff', 'note' => 'The cafe asks for a morning before 10, before they open.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1049',
            'title' => 'Chipped tile under the coffee station',
            'concern' => 'A corner of one floor tile under the coffee station is chipped. The cafe says it was there when the station was moved back in.',
            'shows' => 'schedule_proposed',
            'steps' => [
                ['at' => [-6, 15], 'do' => 'log'],
                ['at' => [-5, 10], 'do' => 'scope', 'scope' => 'in_scope', 'note' => 'Our crew moved the station: we replace it.'],
                ['at' => [-4, 9], 'do' => 'handOff'],
                ['at' => [-1, 16], 'do' => 'propose', 'by' => 'kenji', 'visit' => [3, 8, 2], 'note' => 'One spare tile from the original lot is in the warehouse.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1041',
            'title' => 'Loose tile on the grill surround',
            'concern' => 'One of the cladding tiles around the grill sounds hollow when tapped and has moved a little at the top corner.',
            'shows' => 'schedule_proposed',
            'steps' => [
                ['at' => [-5, 10], 'do' => 'log'],
                ['at' => [-4, 14], 'do' => 'scope', 'scope' => 'in_scope', 'note' => 'Adhesive failure on our cladding: covered.'],
                ['at' => [-3, 9], 'do' => 'handOff', 'note' => 'Keep the grill off for a day before the visit.'],
                ['at' => [-1, 11], 'do' => 'propose', 'by' => 'logistics', 'visit' => [4, 9, 3], 'note' => 'Re-fix with the original adhesive; one spare tile on the truck.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1041',
            'title' => 'Sealer wearing off on the bar top',
            'concern' => 'Water no longer beads on the bar top where the client wipes it most. They would like it resealed before the holidays.',
            'shows' => 'schedule_rejected',
            'steps' => [
                ['at' => [-8, 10], 'do' => 'log'],
                ['at' => [-7, 11], 'do' => 'scope', 'scope' => 'in_scope', 'note' => 'The first reseal is part of the care plan.'],
                ['at' => [-6, 9], 'do' => 'handOff'],
                ['at' => [-3, 14], 'do' => 'propose', 'visit' => [2, 13, 2]],
                ['at' => [-2, 10], 'do' => 'reject', 'note' => 'The client is away that week. Any day after the 15th works.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1042',
            'title' => 'Drain channel cover loose',
            'concern' => 'The stone-topped cover on the pool deck drain channel shifts when stepped on and rattles.',
            'shows' => 'scheduled',
            'steps' => [
                ['at' => [-9, 13], 'do' => 'log'],
                ['at' => [-8, 9], 'do' => 'scope', 'scope' => 'in_scope'],
                ['at' => [-7, 15], 'do' => 'handOff'],
                ['at' => [-5, 10], 'do' => 'propose', 'by' => 'logistics', 'visit' => [1, 10, 2], 'note' => 'Bringing new clips for the cover.'],
                ['at' => [-4, 11], 'do' => 'approve', 'note' => 'The client confirmed the time.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1049',
            'title' => 'Threshold tile cracked at the entrance',
            'concern' => 'The threshold tile at the front entrance has a crack across it, right where the delivery trolley comes in.',
            'shows' => 'in_progress',
            'steps' => [
                ['at' => [-12, 10], 'do' => 'log'],
                ['at' => [-11, 14], 'do' => 'scope', 'scope' => 'in_scope'],
                ['at' => [-10, 9], 'do' => 'handOff'],
                ['at' => [-7, 11], 'do' => 'propose', 'by' => 'logistics', 'visit' => [-1, 7, 3]],
                ['at' => [-6, 10], 'do' => 'approve'],
                ['at' => [-1, 8], 'do' => 'process', 'to' => 'in_progress', 'by' => 'logistics', 'note' => 'Old tile lifted; the new one sets overnight.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1042',
            'title' => 'Re-level the coping by the steps',
            'concern' => 'The coping stones beside the pool steps have dropped a few millimetres, and water pools there.',
            'shows' => 'on_hold',
            'steps' => [
                ['at' => [-15, 9], 'do' => 'log'],
                ['at' => [-14, 10], 'do' => 'scope', 'scope' => 'in_scope'],
                ['at' => [-13, 9], 'do' => 'handOff'],
                ['at' => [-11, 10], 'do' => 'propose', 'visit' => [-8, 9, 4]],
                ['at' => [-10, 14], 'do' => 'approve'],
                ['at' => [-8, 12], 'do' => 'process', 'to' => 'in_progress'],
                ['at' => [-8, 15], 'do' => 'process', 'to' => 'on_hold', 'note' => 'Two coping stones need replacing. Waiting for them from the supplier.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1041',
            'title' => 'Re-polish the island top',
            'concern' => 'Ring marks from glasses on the island top. The client asked whether the polish visit in their care plan could be brought forward.',
            'shows' => 'completed',
            'steps' => [
                ['at' => [-25, 10], 'do' => 'log'],
                ['at' => [-24, 11], 'do' => 'scope', 'scope' => 'in_scope', 'note' => 'One polish visit is in their care plan.'],
                ['at' => [-23, 9], 'do' => 'handOff'],
                ['at' => [-21, 10], 'do' => 'propose', 'by' => 'kenji', 'visit' => [-18, 9, 3]],
                ['at' => [-20, 9], 'do' => 'approve'],
                ['at' => [-18, 9], 'do' => 'process', 'to' => 'in_progress', 'by' => 'kenji'],
                ['at' => [-18, 13], 'do' => 'process', 'to' => 'completed', 'by' => 'kenji', 'note' => 'Polished and resealed. The client signed off.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1041',
            'title' => 'Stain on the side counter',
            'concern' => 'A dark ring on the side counter where a planter stood.',
            'shows' => 'cancelled',
            'steps' => [
                ['at' => [-10, 16], 'do' => 'log'],
                ['at' => [-9, 10], 'do' => 'cancel', 'note' => 'The client lifted it with the cleaner from their care kit.'],
            ],
        ],

        // Out of scope: quoted, approved and paid before logistics takes it.
        [
            'inquiry' => 'INQ-1042',
            'title' => 'A matching step for the pool shed',
            'concern' => 'The client would like a travertine step at the pool shed door, to match the deck.',
            'shows' => 'for_quotation',
            'steps' => [
                ['at' => [-2, 11], 'do' => 'log'],
                ['at' => [-1, 15], 'do' => 'scope', 'scope' => 'out_of_scope', 'note' => 'New work: to be quoted.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1042',
            'title' => 'Travertine bench by the pool',
            'concern' => 'The client would like a built-in travertine bench along the pool wall, about 2.4 metres long.',
            'shows' => 'quoted',
            'steps' => [
                ['at' => [-5, 9], 'do' => 'log'],
                ['at' => [-4, 11], 'do' => 'scope', 'scope' => 'out_of_scope', 'note' => 'New work: to be quoted.'],
                ['at' => [-2, 15], 'do' => 'quote', 'amount' => '32500', 'note' => 'Sent the quotation to the client. Waiting for their go-ahead.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1049',
            'title' => 'Extend the floor into the pantry',
            'concern' => 'The cafe is opening up the pantry and wants the dining floor carried through into it, about 9 square metres.',
            'shows' => 'revision',
            'steps' => [
                ['at' => [-9, 10], 'do' => 'log'],
                ['at' => [-8, 11], 'do' => 'scope', 'scope' => 'out_of_scope'],
                ['at' => [-6, 14], 'do' => 'quote', 'amount' => '68500', 'note' => 'Sent the quotation to the client.'],
                ['at' => [-3, 10], 'do' => 'revise', 'amount' => '64200', 'note' => 'Revised: the client supplies the skirting.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1041',
            'title' => 'Backsplash to match the counter',
            'concern' => 'The client wants a backsplash behind the grill in the same quartzite as the counter.',
            'shows' => 'awaiting_payment',
            'steps' => [
                ['at' => [-14, 9], 'do' => 'log'],
                ['at' => [-13, 10], 'do' => 'scope', 'scope' => 'out_of_scope'],
                ['at' => [-11, 15], 'do' => 'quote', 'amount' => '42000', 'note' => 'Sent the quotation to the client.'],
                ['at' => [-9, 10], 'do' => 'won', 'note' => 'The client approved the quotation in the group chat.'],
                ['at' => [-8, 14], 'do' => 'bill', 'amount' => '42000', 'note' => 'Sent the billing statement.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1042',
            'title' => 'Replace the stained coping stones',
            'concern' => 'Leaves left over the season stained four coping stones. The client would rather replace them than clean them.',
            'shows' => 'for_logistics',
            'steps' => [
                ['at' => [-16, 10], 'do' => 'log'],
                ['at' => [-15, 9], 'do' => 'scope', 'scope' => 'out_of_scope', 'note' => 'Staining from leaves is not covered.'],
                ['at' => [-13, 11], 'do' => 'quote', 'amount' => '18800', 'note' => 'Sent the quotation to the client.'],
                ['at' => [-11, 10], 'do' => 'won', 'note' => 'Approved by the client.'],
                ['at' => [-10, 14], 'do' => 'bill', 'by' => 'irene', 'amount' => '18800', 'note' => 'Sent the billing statement.'],
                ['at' => [-6, 10], 'do' => 'paid', 'to' => 'partial', 'by' => 'irene', 'amount' => '9400', 'note' => 'Half paid as down payment.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1049',
            'title' => 'Polish the bar counter front',
            'concern' => 'The cafe asked for the stone front of the bar counter to be polished to match the new floor.',
            'shows' => 'declined',
            'steps' => [
                ['at' => [-20, 10], 'do' => 'log'],
                ['at' => [-19, 11], 'do' => 'scope', 'scope' => 'out_of_scope'],
                ['at' => [-17, 9], 'do' => 'quote', 'amount' => '15500', 'note' => 'Sent the quotation to the client.'],
                ['at' => [-12, 10], 'do' => 'declined', 'note' => 'The cafe decided to leave it for next year.'],
            ],
        ],
        [
            'inquiry' => 'INQ-1049',
            'title' => 'Skirting along the hallway',
            'concern' => 'The cafe wants quartzite skirting along the hallway to the restrooms.',
            'shows' => 'completed',
            'steps' => [
                ['at' => [-30, 10], 'do' => 'log'],
                ['at' => [-29, 11], 'do' => 'scope', 'scope' => 'out_of_scope'],
                ['at' => [-27, 9], 'do' => 'quote', 'amount' => '23600', 'note' => 'Sent the quotation to the client.'],
                ['at' => [-26, 14], 'do' => 'won'],
                ['at' => [-25, 10], 'do' => 'bill', 'amount' => '23600'],
                ['at' => [-24, 15], 'do' => 'paid', 'to' => 'fully_paid', 'amount' => '23600', 'note' => 'Paid in full.'],
                ['at' => [-24, 16], 'do' => 'handOff'],
                ['at' => [-23, 10], 'do' => 'propose', 'visit' => [-20, 8, 6]],
                ['at' => [-22, 11], 'do' => 'approve'],
                ['at' => [-20, 8], 'do' => 'process', 'to' => 'in_progress'],
                ['at' => [-20, 15], 'do' => 'process', 'to' => 'completed', 'note' => 'Skirting fitted and sealed.'],
            ],
        ],
    ],
];
