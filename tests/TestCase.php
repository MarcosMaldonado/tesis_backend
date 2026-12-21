<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $mysql = getenv('QA_DB_CONNECTION') === 'mysql';
        $database = $mysql ? getenv('QA_DB_DATABASE') : ':memory:';
        if ($mysql && $database !== 'gestion_incidencias_test') {
            throw new \RuntimeException('Las pruebas MySQL solo pueden usar gestion_incidencias_test.');
        }
        foreach ([
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => $mysql ? 'mysql' : 'sqlite',
            'DB_DATABASE' => $database,
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'SENDGRID_ENABLED' => 'false',
            'SENDGRID_API_KEY' => '',
            'LOG_CHANNEL' => 'null',
        ] as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        return parent::createApplication();
    }
}
