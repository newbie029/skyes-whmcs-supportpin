<?php

namespace SupportPin;

use Illuminate\Database\ConnectionInterface;

class Schema
{
    const TABLE = 'mod_supportpin';

    public static function create(ConnectionInterface $db): void
    {
        $schema = $db->getSchemaBuilder();
        if ($schema->hasTable(self::TABLE)) {
            return;
        }
        $schema->create(self::TABLE, function ($t) {
            $t->increments('id');
            $t->unsignedInteger('client_id')->unique();
            $t->char('pin', 6)->index();
            $t->unsignedInteger('expires_at');
            $t->char('prev_pin', 6)->nullable()->index();
            $t->unsignedInteger('prev_expires_at')->nullable();
        });
    }

    public static function drop(ConnectionInterface $db): void
    {
        $db->getSchemaBuilder()->dropIfExists(self::TABLE);
    }
}
