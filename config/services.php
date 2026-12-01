<?php

return [

    'stock_prediction' => [
        'python_executable' => env(
            'PYTHON_EXECUTABLE',
            PHP_OS_FAMILY === 'Windows'
                ? (is_file(base_path('python/.venv/Lib/site-packages/sklearn/__init__.py'))
                    ? base_path('python/.venv/Scripts/python.exe')
                    : 'python')
                : (is_file(base_path('python/.venv/bin/python'))
                    ? base_path('python/.venv/bin/python')
                    : 'python3'),
        ),
        'timeout' => (int) env('STOCK_PREDICTION_TIMEOUT', 30),
        'batch_timeout' => (int) env('STOCK_PREDICTION_BATCH_TIMEOUT', 120),
        'minimum_history_days' => (int) env('STOCK_PREDICTION_MINIMUM_HISTORY_DAYS', 30),
        'minimum_out_transaction_days' => (int) env('STOCK_PREDICTION_MINIMUM_OUT_DAYS', 5),
        'forecast_horizon_days' => (int) env('STOCK_PREDICTION_HORIZON_DAYS', 30),
    ],

    'document_checker' => [
        'python_executable' => env(
            'PYTHON_EXECUTABLE',
            PHP_OS_FAMILY === 'Windows'
                ? (is_file(base_path('python/.venv/Lib/site-packages/pymupdf/__init__.py'))
                    ? base_path('python/.venv/Scripts/python.exe')
                    : 'python')
                : (is_file(base_path('python/.venv/bin/python'))
                    ? base_path('python/.venv/bin/python')
                    : 'python3'),
        ),
        'tesseract_executable' => env('TESSERACT_EXECUTABLE'),
        'timeout' => (int) env('DOCUMENT_CHECKER_TIMEOUT', 240),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'webhooks' => [
        'purchase_order' => [
            'url' => env('WEBHOOK_PO_URL'),
            'secret' => (string) env('WEBHOOK_PO_SECRET', ''),
            'timeout' => (int) env('WEBHOOK_PO_TIMEOUT', 5),
            'queue' => env('WEBHOOK_PO_QUEUE', 'default'),
            'max_attempts' => (int) env('WEBHOOK_PO_MAX_ATTEMPTS', 4),
            'events' => array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env('WEBHOOK_PO_EVENTS', 'approved,completed')),
            ))),
        ],
    ],

];
