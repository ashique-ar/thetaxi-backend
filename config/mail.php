<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', 'Example'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Customer Copy and Global BCC
    |--------------------------------------------------------------------------
    |
    | Customer emails are copied to these addresses, and every outgoing email
    | is BCCed to the configured recipients.
    |
    */

    'customer_cc' => array_filter(explode(',', env('MAIL_CUSTOMER_CC', ''))),

    'bcc_all' => array_filter(explode(',', env('MAIL_BCC_ALL', ''))),

    'corporate_transport_admin' => env('CORPORATE_TRANSPORT_ADMIN_EMAIL', ''),

    /*
    |--------------------------------------------------------------------------
    | Inquiry Routing Rules
    |--------------------------------------------------------------------------
    |
    | Define CC/BCC recipients per inquiry type. These rules apply to
    | customer-facing inquiry confirmation emails and can be overridden per
    | inquiry service page via settings.email_routing.
    |
    */
    'inquiry_routing' => [
        'default' => [
            'cc' => array_filter(explode(',', env('MAIL_INQUIRY_DEFAULT_CC', ''))),
            'bcc' => array_filter(explode(',', env('MAIL_INQUIRY_DEFAULT_BCC', ''))),
            'include_default_cc' => true,
            'include_default_bcc' => true,
        ],
        'corporate' => [
            'cc' => array_filter(explode(',', env('MAIL_INQUIRY_CORPORATE_CC', ''))),
            'bcc' => array_filter(explode(',', env('MAIL_INQUIRY_CORPORATE_BCC', ''))),
            'include_default_cc' => false,
            'include_default_bcc' => false,
        ],
        'hotel_transfer' => [
            'cc' => array_filter(explode(',', env('MAIL_INQUIRY_HOTEL_TRANSFER_CC', ''))),
            'bcc' => array_filter(explode(',', env('MAIL_INQUIRY_HOTEL_TRANSFER_BCC', ''))),
            'include_default_cc' => true,
            'include_default_bcc' => true,
        ],
    ],
];
