<?php

use PHPUnit\Framework\TestCase;
use SupportPin\SearchResults;

class SearchResultsTest extends TestCase
{
    public function test_maps_rows_to_intelligent_search_format(): void
    {
        $rows = [[
            'client_id' => 7, 'firstname' => 'Ani', 'lastname' => '<b>A</b>', 'companyname' => '',
            'email' => 'a@example.test', 'status' => 'Active', 'label' => 'previous', 'expires_at' => 1,
        ]];
        $lang = ['label_active' => 'Active PIN', 'label_previous' => 'Previous PIN'];
        $this->assertSame([[
            'title' => 'Support PIN: Ani &lt;b&gt;A&lt;/b&gt;',
            'href' => 'clientssummary.php?userid=7',
            'subTitle' => 'a@example.test - Previous PIN',
            'icon' => 'fas fa-key',
        ]], SearchResults::forIntelligentSearch($rows, $lang));
    }
}
