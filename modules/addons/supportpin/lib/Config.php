<?php

namespace SupportPin;

/**
 * Validated addon settings. Invalid values fall back to defaults with a warning.
 */
class Config
{
    const DEFAULT_INTERVAL = 15;
    const DEFAULT_GRACE = 2;
    const MAX_INTERVAL = 1440;

    /** @var int minutes */
    public $interval;
    /** @var int minutes */
    public $grace;
    /** @var array<int, array{key: string, minutes: int}> lang key (sprintf with minutes) */
    public $warnings = [];

    public static function fromAddonVars(array $vars): Config
    {
        $c = new self();

        $interval = self::toInt($vars['interval_minutes'] ?? null);
        if ($interval === null || $interval < 1 || $interval > self::MAX_INTERVAL) {
            if (isset($vars['interval_minutes']) && $vars['interval_minutes'] !== '') {
                $c->warnings[] = ['key' => 'warn_interval', 'minutes' => self::DEFAULT_INTERVAL];
            }
            $interval = self::DEFAULT_INTERVAL;
        }

        $graceSet = isset($vars['grace_minutes']) && $vars['grace_minutes'] !== '';
        $grace = self::toInt($vars['grace_minutes'] ?? null);
        if ($grace === null) {
            if ($graceSet) {
                $c->warnings[] = ['key' => 'warn_grace', 'minutes' => self::DEFAULT_GRACE];
            }
            $grace = self::DEFAULT_GRACE;
        }
        if ($grace >= $interval) {
            $fallback = min(self::DEFAULT_GRACE, $interval - 1);
            $c->warnings[] = ['key' => 'warn_grace_too_long', 'minutes' => $fallback];
            $grace = $fallback;
        }

        $c->interval = $interval;
        $c->grace = $grace;
        return $c;
    }

    /** Non-negative integer from a setting string, or null. */
    private static function toInt($v)
    {
        $v = trim((string) $v);
        return ctype_digit($v) ? (int) $v : null;
    }
}
