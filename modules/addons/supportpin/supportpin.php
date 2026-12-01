<?php

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/Config.php';
require_once __DIR__ . '/lib/Schema.php';
require_once __DIR__ . '/lib/PinService.php';

use SupportPin\Config;
use SupportPin\PinService;
use SupportPin\Schema;
use WHMCS\Database\Capsule;

function supportpin_config()
{
    return [
        'name' => 'Support PIN',
        'description' => 'Rotating Support PIN shown to the account owner in the client area, searchable by staff.',
        'version' => '1.0.4',
        'author' => 'Aneryan',
        'language' => 'english',
        'fields' => [
            'interval_minutes' => [
                'FriendlyName' => 'PIN interval (minutes)',
                'Type' => 'text',
                'Size' => '5',
                'Default' => (string) Config::DEFAULT_INTERVAL,
                'Description' => 'How often the PIN changes. 1-1440.',
            ],
            'grace_minutes' => [
                'FriendlyName' => 'Grace period (minutes)',
                'Type' => 'text',
                'Size' => '5',
                'Default' => (string) Config::DEFAULT_GRACE,
                'Description' => 'How long an old PIN stays searchable after it changes. Must be less than the interval. '
                    . 'PINs issued before an interval change keep their old lifetime until they rotate.',
            ],
        ],
    ];
}

function supportpin_activate()
{
    try {
        Schema::create(Capsule::connection());
        return ['status' => 'success', 'description' => 'Support PIN activated.'];
    } catch (\Exception $e) {
        return ['status' => 'error', 'description' => 'Unable to create table: ' . $e->getMessage()];
    }
}

function supportpin_deactivate()
{
    try {
        Schema::drop(Capsule::connection());
        return ['status' => 'success', 'description' => 'Support PIN deactivated and its table removed.'];
    } catch (\Exception $e) {
        return ['status' => 'error', 'description' => 'Unable to drop table: ' . $e->getMessage()];
    }
}

function supportpin_output($vars)
{
    $lang = $vars['_lang'];
    $e = function ($s) {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    };
    $config = Config::fromAddonVars($vars);
    $now = time();

    foreach ($config->warnings as $w) {
        echo '<div class="alert alert-warning">' . $e(sprintf($lang[$w['key']], $w['minutes'])) . '</div>';
    }

    $input = isset($_GET['pin']) && is_string($_GET['pin']) ? $_GET['pin'] : '';

    echo '<h2>' . $e($lang['search_title']) . '</h2>'
        . '<form method="get" action="addonmodules.php" class="form-inline" style="margin-bottom:20px">'
        . '<input type="hidden" name="module" value="supportpin">'
        . '<input type="text" name="pin" value="' . $e($input) . '" class="form-control" inputmode="numeric" autocomplete="off" autofocus placeholder="000000"> '
        . '<button type="submit" class="btn btn-primary">' . $e($lang['search_button']) . '</button>'
        . '</form>';

    if ($input === '') {
        return;
    }

    $pin = PinService::normalize($input);
    if ($pin === null) {
        echo '<div class="alert alert-danger">' . $e($lang['search_invalid']) . '</div>';
        return;
    }

    $results = (new PinService(Capsule::connection(), $config))->search($pin, $now);
    if (!$results) {
        echo '<div class="alert alert-info">' . $e($lang['search_not_found']) . '</div>';
        return;
    }

    echo '<table class="table table-striped"><thead><tr>'
        . '<th>' . $e($lang['col_client']) . '</th><th>' . $e($lang['col_company']) . '</th>'
        . '<th>' . $e($lang['col_email']) . '</th><th>' . $e($lang['col_status']) . '</th>'
        . '<th>' . $e($lang['col_pin']) . '</th><th>' . $e($lang['col_remaining']) . '</th>'
        . '</tr></thead><tbody>';
    foreach ($results as $r) {
        $left = max(0, $r['expires_at'] + $config->grace * 60 - $now);
        $label = $r['label'] === 'active' ? $lang['label_active'] : $lang['label_previous'];
        echo '<tr>'
            . '<td><a href="clientssummary.php?userid=' . (int) $r['client_id'] . '">'
            . $e(trim($r['firstname'] . ' ' . $r['lastname'])) . '</a></td>'
            . '<td>' . $e($r['companyname']) . '</td>'
            . '<td>' . $e($r['email']) . '</td>'
            . '<td>' . $e($r['status']) . '</td>'
            . '<td>' . $e($label) . '</td>'
            . '<td>' . sprintf('%02d:%02d', intdiv($left, 60), $left % 60) . '</td>'
            . '</tr>';
    }
    echo '</tbody></table>';
}
