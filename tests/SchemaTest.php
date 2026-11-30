<?php

use PHPUnit\Framework\TestCase;
use SupportPin\Schema;

class SchemaTest extends TestCase
{
    public function test_create_is_idempotent_and_drop_removes(): void
    {
        $db = test_db();
        Schema::create($db);
        Schema::create($db);
        $this->assertTrue($db->getSchemaBuilder()->hasTable('mod_supportpin'));
        Schema::drop($db);
        $this->assertFalse($db->getSchemaBuilder()->hasTable('mod_supportpin'));
    }
}
