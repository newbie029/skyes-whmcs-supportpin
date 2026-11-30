<?php

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/lib/Config.php';
require_once __DIR__ . '/lib/Schema.php';
require_once __DIR__ . '/lib/PinService.php';
require_once __DIR__ . '/lib/SearchResults.php';
require_once __DIR__ . '/lib/Language.php';

use SupportPin\Config;
use SupportPin\Language;
use SupportPin\PinService;
use SupportPin\SearchResults;
use WHMCS\Database\Capsule;

function supportpin_settings_config()
{
    return Config::fromAddonVars(
        Capsule::table('tbladdonmodules')->where('module', 'supportpin')->pluck('value', 'setting')->all()
    );
}

/**
 * True only when the logged-in user owns the active client account.
 * CurrentUser (user(), client()) is documented for WHMCS 8; the owner check is not,
 * so it fails closed (no PIN) if neither known API exists.
 */
function supportpin_is_owner()
{
    if (!class_exists('\WHMCS\Authentication\CurrentUser')) {
        return false;
    }
    $current = new \WHMCS\Authentication\CurrentUser();
    $user = $current->user();
    $client = $current->client();
    if (!$user || !$client) {
        return false;
    }
    if (method_exists($user, 'isOwner')) {
        return (bool) $user->isOwner($client);
    }
    if (method_exists($client, 'owner')) {
        $owner = $client->owner();
        return $owner && (int) $owner->id === (int) $user->id;
    }
    // Log once per session so a missing API is visible without flooding the Activity Log.
    if (empty($_SESSION['supportpin_owner_api_logged'])) {
        $_SESSION['supportpin_owner_api_logged'] = true;
        logActivity('Support PIN: owner check API unavailable on this WHMCS version; PIN panel hidden.');
    }
    return false;
}

/** Active language name from a WHMCS language facade (Lang / AdminLang), or null. */
function supportpin_active_lang($facade)
{
    try {
        return class_exists($facade) ? $facade::getName() : null;
    } catch (\Throwable $e) {
        return null;
    }
}

/** Addon strings in the client-area language: active language, session, user, client, system default. */
function supportpin_client_lang($client)
{
    $current = new \WHMCS\Authentication\CurrentUser();
    $user = $current->user();
    return Language::load([
        supportpin_active_lang('Lang'),
        $_SESSION['Language'] ?? null,
        $user ? $user->language : null,
        $client ? $client->language : null,
        $GLOBALS['CONFIG']['Language'] ?? null,
    ], __DIR__ . '/lang');
}

/** Addon strings in the admin's language. */
function supportpin_admin_lang()
{
    return Language::load([
        supportpin_active_lang('AdminLang'),
        $_SESSION['adminlang'] ?? null,
    ], __DIR__ . '/lang');
}

add_hook('ClientAreaHomepagePanels', 1, function ($homePagePanels) {
    try {
        if (!supportpin_is_owner()) {
            return;
        }
        $client = (new \WHMCS\Authentication\CurrentUser())->client();

        $config = supportpin_settings_config();
        $now = time();
        $pin = (new PinService(Capsule::connection(), $config))->getOrRotate((int) $client->id, $now);
        $lang = supportpin_client_lang($client);
        $e = function ($s) {
            return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        };
        $left = max(0, $pin['expires_at'] - $now);

        $body = '<div style="padding:15px;text-align:center">'
            . '<div style="font-family:monospace;font-size:2.2em;letter-spacing:.2em;font-weight:bold">' . $e($pin['pin']) . '</div>'
            . '<div>' . $e($lang['panel_changes_in']) . ' <span id="supportpin-countdown" data-left="' . $left . '">'
            . sprintf('%02d:%02d', intdiv($left, 60), $left % 60) . '</span></div>'
            . '<div class="text-muted" style="margin-top:8px">' . $e($lang['panel_hint']) . '</div>'
            . '</div>'
            . '<script>(function(){var el=document.getElementById("supportpin-countdown");if(!el)return;'
            . 'var end=Date.now()+parseInt(el.getAttribute("data-left"),10)*1000;'
            . 'function tick(){var ms=end-Date.now(),s=Math.max(0,Math.ceil(ms/1000));'
            . 'el.textContent=("0"+Math.floor(s/60)).slice(-2)+":"+("0"+s%60).slice(-2);'
            // Reload ~1s past expiry so the server already sees the PIN as expired.
            . 'if(ms<=-1000){location.reload();return;}setTimeout(tick,250);}tick();})();</script>';

        $panel = $homePagePanels->addChild('supportpin', [
            'label' => $lang['panel_title'],
            'icon' => 'fas fa-key',
            'order' => 5,
            'bodyHtml' => $body,
        ]);
        // bodyHtml option is not in the public docs example; set it explicitly too when supported.
        if ($panel && method_exists($panel, 'setBodyHtml')) {
            $panel->setBodyHtml($body);
        }
    } catch (\Throwable $e) {
        logActivity('Support PIN error: ' . $e->getMessage());
    }
});

// Admin global search: params searchTerm, numResults; returns [{title, href, subTitle, icon}].
add_hook('IntelligentSearch', 1, function ($vars) {
    try {
        $pin = PinService::normalize((string) ($vars['searchTerm'] ?? ''));
        if ($pin === null) {
            return [];
        }
        $rows = (new PinService(Capsule::connection(), supportpin_settings_config()))->search($pin, time());
        return SearchResults::forIntelligentSearch($rows, supportpin_admin_lang());
    } catch (\Throwable $e) {
        logActivity('Support PIN search error: ' . $e->getMessage());
        return [];
    }
});
