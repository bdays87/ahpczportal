<?php

return [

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

    'sendgrid' => [
        'api_key' => env('SENDGRID_API_KEY'),
    ],

    'sms' => [
        'gateway' => env('SMS_GATEWAY', 'log'), // log, twilio, africastalking
    ],

    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'from_number' => env('TWILIO_FROM_NUMBER'),
    ],

    'africastalking' => [
        'username' => env('AFRICASTALKING_USERNAME'),
        'api_key' => env('AFRICASTALKING_API_KEY'),
        'from' => env('AFRICASTALKING_FROM'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'esolutions' => [
        'username' => env('ESOLUTION_USERNAME'),
        'password' => env('ESOLUTION_PASSWORD'),
        'base_url' => env('ESOLUTION_BASEURL'),
        'sender' => env('ESOLUTION_SENDER'),
    ],

    'nhume' => [
        'api_key' => env('NHUME_API_KEY'),
        'base_url' => 'https://api.nhume.co.zw/api/v1',
        'sender'   => env('NHUME_SENDER', 'MLCSCZ'),
        // The address emails are sent from; it must be a verified sender in Nhume
        'from' => env('NHUME_FROM'),
        'from_name' => env('NHUME_FROM_NAME', env('APP_NAME')),
    ],

    'sms_provider' => env('SMS_PROVIDER', 'esolutions'),

    // WhatsApp Business Cloud API (Meta). See WHATSAPP_BOT_SETUP.md
    'whatsapp' => [
        'enabled' => env('WHATSAPP_ENABLED', false),
        'display_number' => env('WHATSAPP_DISPLAY_NUMBER'),  // number shown to practitioners in the public guide, e.g. +263 77 123 4567
        'token' => env('WHATSAPP_TOKEN'),                    // permanent system-user access token
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),      // any secret string you also give Meta for the webhook
        'app_secret' => env('WHATSAPP_APP_SECRET'),          // used to check each webhook really came from Meta
        'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        'status_template' => env('WHATSAPP_STATUS_TEMPLATE'),  // approved template (one {{1}} variable) for updates outside the 24-hour window
    ],

    'sage_connector' => [
        'api_key' => env('SAGE_CONNECTOR_API_KEY'),
        'enabled' => env('SAGE_CONNECTOR_ENABLED', false),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
