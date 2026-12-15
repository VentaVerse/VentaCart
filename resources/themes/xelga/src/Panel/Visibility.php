<?php

namespace Themes\Xelga\Panel;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Whether something with a Status (a module, a row, a column, a slide, a
 * layer, a product extra) shows to this visitor now. Status settings:
 * enabled, admin_only, show_from / show_until (store dates, inclusive),
 * devices (desktop, tablet, phone), customers (all, signed_in, guests) and
 * customer_groups (empty means every group).
 *
 * Who is visiting is read from core's sign-ins (an admin on the web guard,
 * a customer and their group on the customer guard); nothing is written.
 * Devices are not decided here: the store draws the part and hides it with
 * deviceClasses() on screens it is off for, so cached pages stay correct.
 */
final class Visibility
{
    public static function shows(array $status, ?Carbon $now = null): bool
    {
        if (! (bool) ($status['enabled'] ?? true)) {
            return false;
        }
        if ((bool) ($status['admin_only'] ?? false) && Auth::guard('web')->user() === null) {
            return false;
        }

        $today = ($now ?? Carbon::now())->toDateString();
        $from = (string) ($status['show_from'] ?? '');
        $until = (string) ($status['show_until'] ?? '');
        if (($from !== '' && $today < $from) || ($until !== '' && $today > $until)) {
            return false;
        }

        $customer = Auth::guard('customer')->user();
        $who = (string) ($status['customers'] ?? 'all');
        if (($who === 'signed_in' && $customer === null) || ($who === 'guests' && $customer !== null)) {
            return false;
        }
        $groups = array_map('intval', (array) ($status['customer_groups'] ?? []));
        if ($groups !== [] && $who !== 'guests') {
            $group = $customer?->customer_group_id;
            if ($group === null || ! in_array((int) $group, $groups, true)) {
                return false;
            }
        }

        return (bool) array_intersect(['desktop', 'tablet', 'phone'], (array) ($status['devices'] ?? ['desktop', 'tablet', 'phone']));
    }

    /** CSS classes that hide the part on the screens it is off for ("hide-phone hide-tablet"). */
    public static function deviceClasses(array $status): string
    {
        $on = (array) ($status['devices'] ?? ['desktop', 'tablet', 'phone']);

        return implode(' ', array_map(fn ($d) => 'hide-' . $d, array_values(array_diff(['desktop', 'tablet', 'phone'], $on))));
    }
}
