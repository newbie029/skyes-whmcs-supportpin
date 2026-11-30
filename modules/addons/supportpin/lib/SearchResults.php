<?php

namespace SupportPin;

class SearchResults
{
    /**
     * Map PinService::search() rows to the IntelligentSearch hook result format
     * (title, href, subTitle, icon). Values are escaped: WHMCS may render them as HTML.
     */
    public static function forIntelligentSearch(array $rows, array $lang): array
    {
        $e = function ($s) {
            return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
        };
        $out = [];
        foreach ($rows as $r) {
            $label = $r['label'] === 'active' ? $lang['label_active'] : $lang['label_previous'];
            $out[] = [
                'title' => 'Support PIN: ' . $e(trim($r['firstname'] . ' ' . $r['lastname'])),
                'href' => 'clientssummary.php?userid=' . (int) $r['client_id'],
                'subTitle' => $e($r['email'] . ' - ' . $label),
                'icon' => 'fas fa-key',
            ];
        }
        return $out;
    }
}
