<?php

use PHPUnit\Framework\TestCase;
use SupportPin\Language;

class LanguageTest extends TestCase
{
    private $dir = __DIR__ . '/../modules/addons/supportpin/lang';

    public function test_first_existing_candidate_wins_case_insensitive(): void
    {
        $lang = Language::load([null, '', 'Indonesian', 'english'], $this->dir);
        $this->assertSame('Sebutkan PIN ini saat menghubungi tim support.', $lang['panel_hint']);
    }

    public function test_whmcs_indonesia_name_loads_indonesian(): void
    {
        $lang = Language::load(['indonesia'], $this->dir);
        $this->assertSame('Berganti dalam', $lang['panel_changes_in']);
    }

    public function test_unknown_language_falls_back_to_english(): void
    {
        $lang = Language::load(['klingon'], $this->dir);
        $this->assertSame('Changes in', $lang['panel_changes_in']);
    }

    public function test_path_characters_are_ignored(): void
    {
        $lang = Language::load(['../../../etc/passwd'], $this->dir);
        $this->assertSame('Changes in', $lang['panel_changes_in']);
    }
}
