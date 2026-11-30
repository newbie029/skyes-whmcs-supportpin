<?php

use PHPUnit\Framework\TestCase;
use SupportPin\Config;

class ConfigTest extends TestCase
{
    public function test_defaults_when_empty(): void
    {
        $c = Config::fromAddonVars([]);
        $this->assertSame(15, $c->interval);
        $this->assertSame(2, $c->grace);
        $this->assertSame([], $c->warnings);
    }

    public function test_valid_values(): void
    {
        $c = Config::fromAddonVars(['interval_minutes' => '30', 'grace_minutes' => '5']);
        $this->assertSame([30, 5, []], [$c->interval, $c->grace, $c->warnings]);
    }

    /** @dataProvider badInterval */
    public function test_bad_interval_falls_back($v): void
    {
        $c = Config::fromAddonVars(['interval_minutes' => $v]);
        $this->assertSame(15, $c->interval);
        $this->assertCount(1, $c->warnings);
    }

    public function badInterval(): array
    {
        return [['0'], ['1441'], ['abc'], ['-5'], ['2.5']];
    }

    public function test_bad_grace_falls_back(): void
    {
        $c = Config::fromAddonVars(['grace_minutes' => 'x']);
        $this->assertSame(2, $c->grace);
        $this->assertCount(1, $c->warnings);
    }

    public function test_grace_not_less_than_interval_falls_back(): void
    {
        $c = Config::fromAddonVars(['interval_minutes' => '5', 'grace_minutes' => '5']);
        $this->assertSame([5, 2], [$c->interval, $c->grace]);
        $this->assertSame([['key' => 'warn_grace_too_long', 'minutes' => 2]], $c->warnings);
    }

    public function test_warning_keys_are_translatable(): void
    {
        $c = Config::fromAddonVars(['interval_minutes' => 'x', 'grace_minutes' => 'y']);
        $this->assertSame([
            ['key' => 'warn_interval', 'minutes' => 15],
            ['key' => 'warn_grace', 'minutes' => 2],
        ], $c->warnings);
        foreach (['english', 'indonesian'] as $l) {
            $_ADDONLANG = [];
            include __DIR__ . "/../modules/addons/supportpin/lang/$l.php";
            foreach (['warn_interval', 'warn_grace', 'warn_grace_too_long'] as $k) {
                $this->assertStringContainsString('%d', $_ADDONLANG[$k] ?? '', "$l.$k");
            }
        }
    }

    public function test_small_interval_clamps_default_grace(): void
    {
        $c = Config::fromAddonVars(['interval_minutes' => '1']);
        $this->assertSame([1, 0], [$c->interval, $c->grace]);
        $this->assertCount(1, $c->warnings);
    }

    public function test_grace_zero_allowed(): void
    {
        $this->assertSame(0, Config::fromAddonVars(['grace_minutes' => '0'])->grace);
    }
}
