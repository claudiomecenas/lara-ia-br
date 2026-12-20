<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestCache;

abstract class TestCase extends BaseTestCase
{
    /**
     * The cache lives in Redis, so it outlives the test that wrote it: every test starts empty.
     */
    protected function setUp(): void
    {
        parent::setUp();

        TestCache::flush();
    }
}
