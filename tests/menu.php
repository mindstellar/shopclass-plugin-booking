<?php
/*
 * This file is part of the Booking Calendar plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

/**
 * The account menu entry: only for a user who takes part in bookings.
 */

require __DIR__ . '/lib/bootstrap.php';

use mindstellar\booking\Plugin;

$GLOBALS['bookingUser'] = 5;
function osc_logged_user_id()
{
    return $GLOBALS['bookingUser'];
}
function osc_route_url($id, $args = array())
{
    return 'https://example.test/booking/account';
}

$base = array(array('name' => 'Dashboard', 'url' => 'x', 'class' => 'opt_dashboard'));
$yes  = static fn (int $id): bool => true;
$no   = static fn (int $id): bool => false;

pin('a user with no bookings and no bookable listing gets no entry', $base, Plugin::menu($base, $no));
$menu = Plugin::menu($base, $yes);
pin('a user who takes part gets it after the others', array('opt_dashboard', 'opt_booking'), array_column($menu, 'class'));
pin('under Selling with the calendar icon', array('selling', 'calendar'), array($menu[1]['group'], $menu[1]['icon']));
$asked = array();
Plugin::menu($base, static function (int $id) use (&$asked): bool {
    $asked[] = $id;

    return false;
});
pin('the check is asked about the signed-in user', array(5), $asked);
$GLOBALS['bookingUser'] = 0;
pin('a signed-out visitor gets none', $base, Plugin::menu($base, $yes));
pin('a menu that is not a list comes back as it was', 'x', Plugin::menu('x', $yes));

exit(harness_result());
