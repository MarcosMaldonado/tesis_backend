<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('AWS_S3_ENABLED', false) ? 'aws_s3' : env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        // Independent of legacy MinIO credentials: never repoint the old "s3" disk.
        'aws_s3' => [
            'driver'=>'s3',
            'key'=>env('AWS_S3_ACCESS_KEY_ID'),
            'secret'=>env('AWS_S3_SECRET_ACCESS_KEY'),
            'token'=>env('AWS_S3_SESSION_TOKEN'),
            'region'=>env('AWS_S3_REGION'),
            'bucket'=>env('AWS_S3_BUCKET'),
            'endpoint'=>null,
            'use_path_style_endpoint'=>false,
            'throw'=>true,
            'report'=>false,
            'options'=>[
                'ACL'=>'bucket-owner-full-control',
                'ServerSideEncryption'=>env('AWS_S3_KMS_KEY_ARN') ? 'aws:kms' : 'AES256',
                ... (env('AWS_S3_KMS_KEY_ARN') ? ['SSEKMSKeyId'=>env('AWS_S3_KMS_KEY_ARN')] : []),
            ],
        ],

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
