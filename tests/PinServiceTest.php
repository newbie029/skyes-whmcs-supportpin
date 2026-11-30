<?php

use Illuminate\Database\Connection;
use PHPUnit\Framework\TestCase;
use SupportPin\Config;
use SupportPin\PinService;
use SupportPin\Schema;

class PinServiceTest extends TestCase
{
    /** @var Connection */
    private $db;
    /** @var Config */
    private $cfg;

    protected function setUp(): void
    {
        $this->db = test_db();
        Schema::create($this->db);
        $this->db->table('tblclients')->insert([
            ['id' => 1, 'firstname' => 'Ani', 'lastname' => 'A', 'email' => 'a@example.test'],
            ['id' => 2, 'firstname' => 'Budi', 'lastname' => 'B', 'email' => 'b@example.test'],
        ]);
        $this->cfg = Config::fromAddonVars([]);
    }

    /** PinService whose RNG returns $seq in order. */
    private function svc(array $seq): PinService
    {
        return new PinService($this->db, $this->cfg, function () use (&$seq) {
            if (!$seq) {
                throw new \LogicException('RNG sequence exhausted');
            }
            return array_shift($seq);
        });
    }

    public function test_normalize(): void
    {
        $this->assertSame('123456', PinService::normalize(' 123 456 '));
        $this->assertSame('123456', PinService::normalize('123-456'));
        $this->assertSame('004217', PinService::normalize('004217'));
        $this->assertNull(PinService::normalize('12345'));
        $this->assertNull(PinService::normalize('1234567'));
        $this->assertNull(PinService::normalize(''));
        $this->assertNull(PinService::normalize('PIN:123456'));
        $this->assertNull(PinService::normalize('12a3b456'));
    }

    public function test_duplicate_written_by_racing_client_is_replaced(): void
    {
        // Another client grabs 555555 right after our uniqueness check passes.
        $raced = false;
        $this->db->listen(function ($q) use (&$raced) {
            if (!$raced && strpos($q->sql, 'exists') !== false && in_array('555555', $q->bindings, true)) {
                $raced = true;
                $this->db->table('mod_supportpin')->insert(['client_id' => 2, 'pin' => '555555', 'expires_at' => 1900]);
            }
        });
        $r = $this->svc([555555, 666666])->getOrRotate(1, 1000);
        $this->assertTrue($raced);
        $this->assertSame('666666', $r['pin']);
        $this->assertCount(1, $this->svc([])->search('555555', 1000));
    }

    public function test_first_call_creates_pin(): void
    {
        $r = $this->svc([4217])->getOrRotate(1, 1000);
        $this->assertSame(['pin' => '004217', 'expires_at' => 1000 + 900], $r);
    }

    public function test_same_pin_before_expiry(): void
    {
        $s = $this->svc([111111, 222222]);
        $a = $s->getOrRotate(1, 1000);
        $this->assertSame($a, $s->getOrRotate(1, 1899));
    }

    public function test_rotates_at_expiry_and_keeps_previous(): void
    {
        $s = $this->svc([111111, 222222]);
        $s->getOrRotate(1, 1000);
        $this->assertSame(['pin' => '222222', 'expires_at' => 1900 + 900], $s->getOrRotate(1, 1900));
        $row = $this->db->table('mod_supportpin')->where('client_id', 1)->first();
        $this->assertSame(['111111', 1900], [$row->prev_pin, (int) $row->prev_expires_at]);
    }

    public function test_interval_change_does_not_touch_existing_expiry(): void
    {
        $this->svc([111111])->getOrRotate(1, 1000);
        $s30 = new PinService($this->db, Config::fromAddonVars(['interval_minutes' => '30']), function () {
            return 222222;
        });
        $this->assertSame(1900, $s30->getOrRotate(1, 1500)['expires_at']);
        $this->assertSame(1900 + 1800, $s30->getOrRotate(1, 1900)['expires_at']);
    }

    public function test_skips_pin_searchable_by_other_client(): void
    {
        $s = $this->svc([111111, 111111, 333333]);
        $s->getOrRotate(1, 1000);
        $this->assertSame('333333', $s->getOrRotate(2, 1000)['pin']);
    }

    public function test_skips_own_previous_pin_in_grace(): void
    {
        $s = $this->svc([111111, 111111, 222222]);
        $s->getOrRotate(1, 1000);
        $this->assertSame('222222', $s->getOrRotate(1, 1900)['pin']);
    }

    public function test_reuses_pin_once_out_of_grace(): void
    {
        $s = $this->svc([111111, 111111]);
        $s->getOrRotate(1, 1000); // expires 1900, searchable until 2020
        $this->assertSame('111111', $s->getOrRotate(2, 2020)['pin']);
    }

    public function test_throws_after_10_collisions(): void
    {
        $s = $this->svc(array_fill(0, 11, 111111));
        $s->getOrRotate(1, 1000);
        $this->expectException(\RuntimeException::class);
        $s->getOrRotate(2, 1000);
    }

    public function test_concurrent_rotation_returns_winner_pin(): void
    {
        $this->svc([111111])->getOrRotate(1, 1000);
        $other = $this->svc([222222]);
        $calls = 0;
        $s = new PinService($this->db, $this->cfg, function () use (&$calls, $other) {
            if ($calls++ === 0) {
                $other->getOrRotate(1, 1900); // competitor rotates first
            }
            return 999999;
        });
        $this->assertSame('222222', $s->getOrRotate(1, 1900)['pin']);
    }

    public function test_search_active_match(): void
    {
        $this->svc([111111])->getOrRotate(1, 1000);
        $r = $this->svc([])->search('111111', 1500);
        $this->assertSame([1, 'active', 1900], [$r[0]['client_id'], $r[0]['label'], $r[0]['expires_at']]);
        $this->assertSame('Ani', $r[0]['firstname']);
    }

    public function test_search_expired_unrotated_pin_is_previous_within_grace(): void
    {
        $this->svc([111111])->getOrRotate(1, 1000);
        $this->assertSame('previous', $this->svc([])->search('111111', 2019)[0]['label']);
        $this->assertSame([], $this->svc([])->search('111111', 2020));
    }

    public function test_search_prev_pin_match_within_grace(): void
    {
        $s = $this->svc([111111, 222222]);
        $s->getOrRotate(1, 1000);
        $s->getOrRotate(1, 1900);
        $this->assertSame('previous', $s->search('111111', 2000)[0]['label']);
        $this->assertSame([], $s->search('111111', 2020));
        $this->assertSame('active', $s->search('222222', 2000)[0]['label']);
    }

    public function test_search_long_stale_pin_not_found(): void
    {
        $this->svc([111111])->getOrRotate(1, 1000);
        $this->assertSame([], $this->svc([])->search('111111', 1000 + 86400));
    }

    public function test_search_deleted_client_excluded(): void
    {
        $this->svc([111111])->getOrRotate(1, 1000);
        $this->db->table('tblclients')->where('id', 1)->delete();
        $this->assertSame([], $this->svc([])->search('111111', 1500));
    }

    public function test_search_leading_zero_pin_found(): void
    {
        $this->svc([4217])->getOrRotate(1, 1000);
        $this->assertCount(1, $this->svc([])->search('004217', 1500));
    }

    public function test_concurrent_first_insert_returns_winner_pin(): void
    {
        $other = $this->svc([222222]);
        $calls = 0;
        $s = new PinService($this->db, $this->cfg, function () use (&$calls, $other) {
            if ($calls++ === 0) {
                $other->getOrRotate(1, 1000); // competitor inserts first
            }
            return 999999;
        });
        $this->assertSame('222222', $s->getOrRotate(1, 1000)['pin']);
    }
}
