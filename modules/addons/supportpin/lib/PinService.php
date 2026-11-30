<?php

namespace SupportPin;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;

/**
 * Rotating Support PIN: lazy rotation on read, uniqueness among searchable PINs.
 * All times are Unix timestamps from PHP time(), never MySQL NOW().
 */
class PinService
{
    const MAX_ATTEMPTS = 10;

    /** @var ConnectionInterface */
    private $db;
    /** @var Config */
    private $config;
    /** @var callable(): int */
    private $rng;

    public function __construct(ConnectionInterface $db, Config $config, ?callable $rng = null)
    {
        $this->db = $db;
        $this->config = $config;
        $this->rng = $rng ?: function () {
            return random_int(0, 999999);
        };
    }

    /** Strip non-digits; return a 6-digit PIN string or null. */
    public static function normalize(string $input)
    {
        $pin = preg_replace('/[\s\-]+/', '', $input);
        return preg_match('/^\d{6}$/', $pin) ? $pin : null;
    }

    /**
     * Current PIN for a client, creating or rotating it if missing or expired.
     *
     * @return array{pin: string, expires_at: int}
     */
    public function getOrRotate(int $clientId, int $now): array
    {
        $row = $this->row($clientId);
        if ($row && (int) $row->expires_at > $now) {
            return $this->shape($row);
        }

        $pin = $this->generateUniquePin($now);
        $expiresAt = $now + $this->config->interval * 60;

        if (!$row) {
            try {
                $this->table()->insert(['client_id' => $clientId, 'pin' => $pin, 'expires_at' => $expiresAt]);
            } catch (QueryException $e) {
                // Another request created the row first (unique client_id); use its PIN.
                $winner = $this->row($clientId);
                if (!$winner) {
                    throw $e;
                }
                return $this->shape($winner);
            }
            return $this->replaceIfDuplicate($clientId, $pin, $expiresAt, $now);
        }

        // Conditional update: only the first concurrent request rotates.
        $updated = $this->table()
            ->where('client_id', $clientId)
            ->where('expires_at', $row->expires_at)
            ->update([
                'prev_pin' => $row->pin,
                'prev_expires_at' => $row->expires_at,
                'pin' => $pin,
                'expires_at' => $expiresAt,
            ]);
        if ($updated === 0) {
            return $this->shape($this->row($clientId));
        }
        return $this->replaceIfDuplicate($clientId, $pin, $expiresAt, $now);
    }

    /**
     * The uniqueness check and the write are not atomic: another client may have written the
     * same PIN in between. If so, swap ours for a fresh one (only while it is still our current PIN).
     */
    private function replaceIfDuplicate(int $clientId, string $pin, int $expiresAt, int $now): array
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS && $this->matching($pin, $now)->count() > 1; $i++) {
            $fresh = $this->generateUniquePin($now);
            $updated = $this->table()->where('client_id', $clientId)->where('pin', $pin)->update(['pin' => $fresh]);
            if ($updated === 0) {
                return $this->shape($this->row($clientId));
            }
            $pin = $fresh;
        }
        return ['pin' => $pin, 'expires_at' => $expiresAt];
    }

    /**
     * Clients whose PIN (current or previous, within grace) matches. $pin must be normalized.
     * label: 'active' if it is the current, unexpired PIN; otherwise 'previous'.
     *
     * @return array<int, array{client_id:int, firstname:string, lastname:string, companyname:string, email:string, status:string, label:string, expires_at:int}>
     */
    public function search(string $pin, int $now): array
    {
        $rows = $this->matching($pin, $now)
            ->join('tblclients', 'tblclients.id', '=', 'mod_supportpin.client_id')
            ->select([
                'mod_supportpin.client_id', 'mod_supportpin.pin', 'mod_supportpin.expires_at',
                'mod_supportpin.prev_expires_at', 'tblclients.firstname', 'tblclients.lastname',
                'tblclients.companyname', 'tblclients.email', 'tblclients.status',
            ])
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $isCurrent = (string) $r->pin === $pin;
            $expiresAt = (int) ($isCurrent ? $r->expires_at : $r->prev_expires_at);
            $out[] = [
                'client_id' => (int) $r->client_id,
                'firstname' => (string) $r->firstname,
                'lastname' => (string) $r->lastname,
                'companyname' => (string) $r->companyname,
                'email' => (string) $r->email,
                'status' => (string) $r->status,
                'label' => $isCurrent && $expiresAt > $now ? 'active' : 'previous',
                'expires_at' => $expiresAt,
            ];
        }
        return $out;
    }

    private function generateUniquePin(int $now): string
    {
        for ($i = 0; $i < self::MAX_ATTEMPTS; $i++) {
            $pin = str_pad((string) call_user_func($this->rng), 6, '0', STR_PAD_LEFT);
            if (!$this->matching($pin, $now)->exists()) {
                return $pin;
            }
        }
        throw new \RuntimeException('Unable to generate unique Support PIN');
    }

    /**
     * Rows where $pin is searchable at $now. Single source of truth for search and uniqueness.
     */
    private function matching(string $pin, int $now)
    {
        $cutoff = $now - $this->config->grace * 60; // expires_at + grace > now  <=>  expires_at > now - grace
        return $this->table()->where(function ($q) use ($pin, $cutoff) {
            $q->where(function ($q) use ($pin, $cutoff) {
                $q->where('mod_supportpin.pin', $pin)->where('mod_supportpin.expires_at', '>', $cutoff);
            })->orWhere(function ($q) use ($pin, $cutoff) {
                $q->where('mod_supportpin.prev_pin', $pin)->where('mod_supportpin.prev_expires_at', '>', $cutoff);
            });
        });
    }

    private function table()
    {
        return $this->db->table(Schema::TABLE);
    }

    private function row(int $clientId)
    {
        return $this->table()->where('client_id', $clientId)->first();
    }

    private function shape($row): array
    {
        return ['pin' => (string) $row->pin, 'expires_at' => (int) $row->expires_at];
    }
}
