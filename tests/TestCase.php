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
            'AWS_S3_ENABLED'=>'false',
            'AWS_S3_ACCESS_KEY_ID'=>'',
            'AWS_S3_SECRET_ACCESS_KEY'=>'',
            'AWS_S3_SESSION_TOKEN'=>'',
            'AWS_S3_BUCKET'=>'',
            'AWS_S3_REGION'=>'',
            'AWS_S3_KMS_KEY_ARN'=>'',
            'DB_CONNECTION' => $mysql ? 'mysql' : 'sqlite',
            'DB_DATABASE' => $database,
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'SENDGRID_ENABLED' => 'false',
            'SENDGRID_API_KEY' => '',
            'TWILIO_WHATSAPP_ENABLED'=>'false',
            'TWILIO_ACCOUNT_SID'=>'',
            'TWILIO_AUTH_TOKEN'=>'',
            'TWILIO_WHATSAPP_CONTENT_SID'=>'',
            'TWILIO_WHATSAPP_FROM'=>'',
            'TWILIO_WHATSAPP_TEST_TO'=>'',
            'TWILIO_WHATSAPP_TEST_CONSENT'=>'false',
            'TWILIO_WHATSAPP_EVENTS_ENABLED'=>'false',
            'TWILIO_WHATSAPP_TEST_USER_ID'=>'',
            'ADAMSPAY_SANDBOX_ENABLED' => 'false',
            'ADAMSPAY_SANDBOX_API_KEY' => '',
            'ADAMSPAY_SANDBOX_APP_SECRET' => '',
            'ADAMSPAY_SANDBOX_MERCHANT_ID' => '',
            'ADAMSPAY_SANDBOX_CURRENCY' => '',
            'ADAMSPAY_SANDBOX_USD_PYG_RATE' => '',
            'LOG_CHANNEL' => 'null',
        ] as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        return parent::createApplication();
    }
}
