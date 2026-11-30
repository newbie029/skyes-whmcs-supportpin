<?php

require __DIR__ . '/../vendor/autoload.php';

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Connection;

/**
 * Fresh in-memory SQLite connection with a minimal tblclients table.
 */
function test_db(): Connection
{
    $capsule = new Manager();
    $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    $capsule->setEventDispatcher(new \Illuminate\Events\Dispatcher(new \Illuminate\Container\Container()));
    $db = $capsule->getConnection();
    $db->getSchemaBuilder()->create('tblclients', function ($t) {
        $t->increments('id');
        $t->string('firstname')->default('');
        $t->string('lastname')->default('');
        $t->string('companyname')->default('');
        $t->string('email')->default('');
        $t->string('status')->default('Active');
    });
    return $db;
}
