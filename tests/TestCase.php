<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /** Tes tidak bergantung pada hasil npm run build. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Tes mengosongkan seluruh database, jadi hanya boleh berjalan di database khusus tes. */
    public function createApplication()
    {
        $app = parent::createApplication();
        $db = $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');
        if (! str_ends_with((string) $db, '_tes')) {
            throw new RuntimeException("Tes dihentikan: database $db bukan database tes.");
        }

        return $app;
    }
}
