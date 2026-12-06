<?php

use App\Enums\Role;

return [
    /*
     * Where each role lands after signing in.
     *
     * A role that is missing here falls through to `default` below, which is
     * also where a user with no role at all ends up.
     */
    'redirects' => [
        Role::Client->value => '/dashboard/home',
        Role::Admin->value => '/dashboard/insight',
        Role::Owner->value => '/dashboard/insight',
        Role::Inspector->value => '/dashboard/insight',
        Role::Accounting->value => '/dashboard/insight',
        Role::Technical->value => '/dashboard/insight',
        Role::Marketing->value => '/dashboard/insight',
        Role::Logistics->value => '/dashboard/insight',
        Role::Sales->value => '/dashboard/insight',
        // Its day starts on the back jobs; its Insight is a click away.
        Role::ServiceCoordinator->value => '/dashboard/backlog',
    ],

    'default' => '/dashboard/insight',
];
