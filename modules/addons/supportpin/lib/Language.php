<?php

namespace SupportPin;

class Language
{
    /**
     * Load addon strings for the first candidate language that has a file, else English.
     * Candidates are WHMCS language names in any case (e.g. "Indonesian").
     */
    public static function load(array $candidates, string $dir): array
    {
        $file = $dir . '/english.php';
        foreach ($candidates as $name) {
            $name = preg_replace('/[^a-z_]/', '', strtolower((string) $name));
            if ($name !== '' && is_file($dir . '/' . $name . '.php')) {
                $file = $dir . '/' . $name . '.php';
                break;
            }
        }
        $_ADDONLANG = [];
        include $file;
        return $_ADDONLANG;
    }
}
