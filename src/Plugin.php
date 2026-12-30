<?php

/*
 * This file is part of the Booking Calendar plugin for Shopclass.
 * Copyright (c) 2026 Navjot Tomer (Mindstellar) and contributors
 *
 * Distributed under the GNU General Public License v3.0 or later. See LICENSE.
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

namespace mindstellar\booking;

use mindstellar\http\CurlHttpClient;
use mindstellar\job\Job;
use mindstellar\migration\MigrationRunner;
use RuntimeException;

/**
 * The wiring: install, upgrade and uninstall, routes, jobs and cron.
 */
final class Plugin
{
    public const VERSION = '0.2.5';

    /** Bump with every new migration file. */
    public const SCHEMA = 2;

    /** The plugin's folder, its migrations' scope in core's ledger, and its key-value group. */
    public const FOLDER = 'booking';

    public const ROUTE_AVAILABILITY = 'booking-availability';
    public const ROUTE_REQUEST      = 'booking-request';
    public const ROUTE_GUEST        = 'booking-guest';
    public const ROUTE_MANAGE       = 'booking-manage';
    public const ROUTE_ICAL         = 'booking-ical';
    public const ROUTE_ACCOUNT      = 'booking-account';
    public const ROUTE_ADMIN        = 'booking-admin';

    /** Flash section for a request's result, shown inside the calendar box the page jumps to. */
    public const FLASH = 'booking';

    /** Hourly job that expires unanswered requests. */
    public const JOB_EXPIRE = 'booking.expire';

    /** Job that imports sellers' other calendars: hourly in batches, or one listing after a save. */
    public const JOB_IMPORT = 'booking.import';

    private static ?BookingService $service = null;

    /**
     * Create the tables.
     */
    public static function install(): void
    {
        self::migrate();
    }

    /**
     * Run migrations an update added. A request with nothing to do costs one preference read.
     */
    public static function upgrade(): void
    {
        if ((int) osc_get_preference('schema', Config::PAGE) >= self::SCHEMA) {
            return;
        }
        self::migrate();
    }

    /**
     * Drop the tables, the settings and the stored guest requests: every booking is gone.
     */
    public static function uninstall(): void
    {
        foreach (BookingStore::TABLES as $table) {
            osc_db_execute('DROP TABLE IF EXISTS ' . DB_TABLE_PREFIX . $table);
        }
        // Before Shopclass 7.0 there is no plugin ledger to clear.
        if (class_exists(MigrationRunner::class) && method_exists(MigrationRunner::class, 'forPlugin')) {
            MigrationRunner::forPlugin(self::FOLDER)->forget();
        }
        osc_db_execute('DELETE FROM ' . DB_TABLE_PREFIX . 't_preference WHERE s_section = ?', array(Config::PAGE));
        osc_reset_preferences();
        if (function_exists('osc_kv_delete_group')) {
            osc_kv_delete_group(self::FOLDER);
        }
    }

    /**
     * Apply the plugin's migrations and record the schema version. A failure is logged and
     * tried again on the next request.
     */
    public static function migrate(): void
    {
        $runner = MigrationRunner::forPlugin(self::FOLDER);
        $runner->ensureLedger();
        $result = $runner->run();
        if ($result['ok']) {
            osc_set_preference('schema', (string) self::SCHEMA, Config::PAGE, 'INTEGER');
            osc_reset_preferences();

            return;
        }
        if ($result['failed'] !== null) {
            error_log('Booking Calendar: migration ' . $result['failed'] . ' failed: ' . $result['error']);
        }
    }

    /**
     * The service on this site's settings and database.
     */
    public static function service(): BookingService
    {
        if (self::$service === null) {
            $config        = Config::get();
            $locale        = function_exists('osc_current_user_locale') ? (string) osc_current_user_locale() : '';
            self::$service = new BookingService($config, new BookingStore($locale), new Notifier($config->tz()));
        }

        return self::$service;
    }

    /**
     * The calendar import on this site's settings, reading over HTTPS.
     */
    public static function calendarSync(): CalendarSync
    {
        $service = self::service();

        return new CalendarSync($service->store(), $service->config(), new CurlHttpClient(), CalendarSync::siteHost());
    }

    /**
     * Replace the service, in tests.
     */
    public static function setService(?BookingService $service): void
    {
        self::$service = $service;
    }

    /**
     * Register the routes. File routes render inside the theme; hook routes answer on their own.
     */
    public static function routes(string $folder): void
    {
        $end = '(?:\?.*)?$';
        osc_add_route_hook(self::ROUTE_AVAILABILITY, 'booking/availability/([0-9]+)' . $end, 'booking/availability/{item}');
        osc_add_route_hook(self::ROUTE_REQUEST, 'booking/request' . $end, 'booking/request');
        osc_add_route_hook(self::ROUTE_GUEST, 'booking/guest' . $end, 'booking/guest');
        osc_add_route_hook(self::ROUTE_MANAGE, 'booking/manage' . $end, 'booking/manage');
        osc_add_route_hook(self::ROUTE_ICAL, 'booking/ical/([0-9]+)/([a-f0-9]{32})\.ics' . $end, 'booking/ical/{item}/{key}.ics');
        osc_add_route(
            self::ROUTE_ACCOUNT,
            'booking/account' . $end,
            'booking/account',
            $folder . 'views/account.php',
            true,
            'custom',
            'custom',
            __('Bookings', 'booking')
        );
        osc_add_route(self::ROUTE_ADMIN, 'booking/admin/bookings' . $end, 'booking/admin/bookings', $folder . 'admin/bookings.php');
    }

    /** Values that go into a route's path, by route; the rest go in the query string. */
    private const PATH_ARGS = array(
        self::ROUTE_AVAILABILITY => array('item'),
        self::ROUTE_ICAL         => array('item', 'key'),
    );

    /**
     * A route's address with $query added, encoded.
     *
     * @param array<string,scalar> $query
     */
    public static function url(string $route, array $query = array()): string
    {
        $path = array();
        foreach (self::PATH_ARGS[$route] ?? array() as $name) {
            if (isset($query[$name])) {
                $path[$name] = rawurlencode((string) $query[$name]);
                unset($query[$name]);
            }
        }
        $url = (string) osc_route_url($route, $path);
        if ($query === array()) {
            return $url;
        }

        return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * A file of the plugin's, as a web address.
     */
    public static function asset(string $path): string
    {
        return osc_asset_url_versioned(osc_plugin_url(dirname(__DIR__) . '/index.php') . $path);
    }

    /**
     * Register the job handlers. Cron does not run init, so each builds what it needs itself.
     */
    public static function registerJobs(): void
    {
        osc_job_register_handler(Notifier::JOB, static function (Job $job): void {
            $mail = (array) $job->payload();
            if (empty($mail['to'])) {
                return;
            }
            if (!osc_sendMail($mail)) {
                throw new RuntimeException('the mail could not be sent');
            }
        });
        osc_job_register_handler(self::JOB_EXPIRE, static function (Job $job): void {
            self::service()->expire();
        });
        osc_job_register_handler(self::JOB_IMPORT, static function (Job $job): void {
            self::importJob($job, self::calendarSync());
        });
        osc_job_describe(Notifier::JOB, __('Send a booking e-mail', 'booking'), static function (array $payload): string {
            return (string) ($payload['subject'] ?? '');
        });
        osc_job_describe(self::JOB_EXPIRE, __('Expire unanswered booking requests', 'booking'));
        osc_job_describe(self::JOB_IMPORT, __('Import sellers\' other calendars', 'booking'), static function (array $payload): string {
            return !empty($payload['item']) ? sprintf(__('Listing %d', 'booking'), (int) $payload['item']) : '';
        });
    }

    /**
     * One run of the import job: the listing in its payload, or the next batch. A full batch
     * hands the rest to another run, so no run holds the queue for long.
     */
    public static function importJob(Job $job, CalendarSync $sync): void
    {
        $itemId = (int) $job->get('item', 0);
        $sync->run($itemId);
        if ($itemId === 0 && $sync->more()) {
            $job->repeat(array());
        }
    }

    /**
     * Queue the expiry check and the calendar import, once each.
     */
    public static function hourly(): void
    {
        osc_job_ensure(self::JOB_EXPIRE);
        if (Config::get()->import) {
            osc_job_ensure(self::JOB_IMPORT);
        }
    }

    /**
     * A deleted listing takes its bookings and settings with it.
     *
     * @param mixed $itemId
     */
    public static function itemDeleted($itemId): void
    {
        self::service()->forgetListing((int) $itemId);
    }

    /**
     * The account nav icon and page spacing. Only signed-in members see the account nav, and their pages are never cached.
     */
    public static function accountStyle(): void
    {
        if (osc_is_web_user_logged_in()) {
            osc_register_style('booking-account', self::asset('assets/account.css'));
            osc_enqueue_style('booking-account');
        }
    }

    /**
     * The account nav entry, for a user with a booking or a listing in a category that takes bookings.
     * It sits under Selling for a seller only.
     *
     * @param mixed                       $items
     * @param (callable(int):string)|null $part stand-in for the database check in tests
     *
     * @return mixed
     */
    public static function menu($items, ?callable $part = null)
    {
        if (!is_array($items)) {
            return $items;
        }
        $userId = function_exists('osc_logged_user_id') ? (int) osc_logged_user_id() : 0;
        $role   = $userId > 0 ? ($part ?? array(self::class, 'part'))($userId) : '';
        if ($role === '') {
            return $items;
        }
        $items[] = array(
            'name'  => __('Bookings', 'booking'),
            'url'   => osc_route_url(self::ROUTE_ACCOUNT),
            'class' => 'opt_booking',
            'group' => $role === Status::SELLER ? 'selling' : '',
            'order' => 40,
            'icon'  => 'calendar',
        );

        return $items;
    }

    /**
     * What $userId does with bookings: Status::SELLER, Status::BUYER or '' for nothing.
     */
    private static function part(int $userId): string
    {
        static $known = array();
        if (!isset($known[$userId])) {
            $store  = self::service()->store();
            $parts  = $store->partsOf($userId);
            $seller = $parts['seller'] || $store->hasItemIn($userId, self::bookableCategories());
            $known[$userId] = $seller ? Status::SELLER : ($parts['buyer'] ? Status::BUYER : '');
        }

        return $known[$userId];
    }

    /**
     * The enabled categories that take bookings, from the category tree core keeps cached.
     *
     * @return int[]
     */
    public static function bookableCategories(): array
    {
        $config = self::service()->config();
        if ($config->categories === array()) {
            return array();
        }
        $parents = array();
        $queue   = (array) \Category::getInstance()->toTree();
        while ($queue !== array()) {
            $row = array_pop($queue);
            $parents[(int) $row['pk_i_id']] = (int) ($row['fk_i_parent_id'] ?? 0);
            array_push($queue, ...array_values((array) ($row['categories'] ?? array())));
        }

        return $config->bookableIds($parents);
    }

    public static function homeUrl(): string
    {
        return function_exists('osc_home_url') ? osc_home_url() : osc_base_url();
    }

    public static function languageField(): string
    {
        return function_exists('osc_language_field') ? osc_language_field() : '';
    }
}
