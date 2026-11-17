<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Hard isolation guard: refuses to run any test whose effective
     * database environment is not SQLite in-memory.
     *
     * Runs BEFORE parent::setUp(), i.e. before the application boots,
     * before RefreshDatabase and before any migration can execute. The
     * incident of 2026-11-16 (docker-compose env silently overriding
     * phpunit.xml and migrate:fresh hitting the live MySQL database)
     * must never be repeatable.
     */
    protected function setUp(): void
    {
        $this->assertTestDatabaseIsolation();
        $this->forceTestEnvironment();

        parent::setUp();
    }

    /**
     * Third isolation layer: aligns every phpunit.xml-forced variable in
     * the $_SERVER superglobal, which Laravel's env() repository reads
     * BEFORE $_ENV/putenv. Without this, container environment variables
     * exported by docker-compose (e.g. CACHE_STORE=redis) silently win
     * over the phpunit.xml forced values even with force="true", and
     * tests would run against live infrastructure services (the rate
     * limiter, sessions, queues, mail) instead of the isolated ones.
     */
    protected function forceTestEnvironment(): void
    {
        $forced = [
            'APP_ENV',
            'APP_MAINTENANCE_DRIVER',
            'BCRYPT_ROUNDS',
            'BROADCAST_CONNECTION',
            'CACHE_STORE',
            'DB_CONNECTION',
            'DB_DATABASE',
            'DB_URL',
            'MAIL_MAILER',
            'QUEUE_CONNECTION',
            'SESSION_DRIVER',
            'PULSE_ENABLED',
            'TELESCOPE_ENABLED',
            'NIGHTWATCH_ENABLED',
        ];

        foreach ($forced as $name) {
            $value = getenv($name);
            if ($value !== false) {
                $_SERVER[$name] = $value;
            }
        }
    }

    /**
     * Second gate at the exact migration choke point: verifies the
     * booted configuration before RefreshDatabase performs migrate:fresh.
     * Signature mirrors the RefreshDatabase trait (no return type, public)
     * so the trait can still override it on test classes.
     */
    public function refreshDatabase()
    {
        $default = config('database.default');
        $database = (string) config("database.connections.{$default}.database");
        $url = config("database.connections.{$default}.url");

        if ($default !== 'sqlite' || $database !== ':memory:' || $url) {
            throw new \RuntimeException(sprintf(
                'Test database isolation violated before migration: '
                .'expected sqlite :memory: with no DB URL, got connection "%s", database "%s", url "%s". '
                .'Check phpunit.xml <env force="true"/> entries and docker-compose environment leakage.',
                $default,
                $database,
                $url === null ? '(none)' : $url,
            ));
        }

        parent::refreshDatabase();
    }

    /**
     * Environment-level check usable before the app (and config()) exist.
     */
    protected function assertTestDatabaseIsolation(): void
    {
        $connection = getenv('DB_CONNECTION');
        $database = getenv('DB_DATABASE');
        $url = getenv('DB_URL');

        if ($connection !== 'sqlite'
            || $database !== ':memory:'
            || ($url !== false && $url !== '')) {
            throw new \RuntimeException(sprintf(
                'Test database isolation violated before application boot: '
                .'expected DB_CONNECTION=sqlite, DB_DATABASE=:memory:, empty DB_URL; '
                .'got DB_CONNECTION=%s, DB_DATABASE=%s, DB_URL=%s. '
                .'Refusing to run tests against anything other than in-memory SQLite. '
                .'Check phpunit.xml <env force="true"/> entries and docker-compose environment leakage.',
                var_export($connection, true),
                var_export($database, true),
                var_export($url, true),
            ));
        }
    }
}
