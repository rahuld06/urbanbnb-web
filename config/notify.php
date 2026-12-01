<?php

/*
| SMS, WhatsApp and push notifications.
|
| Every driver defaults to "log": messages are written to the log and nothing
| leaves the server, so a fresh deploy cannot text anyone by accident. Switch a
| channel on by changing its driver and filling in that provider's keys.
|
|   SMS_DRIVER=msg91|twilio|log
|   WHATSAPP_DRIVER=meta|log
|   PUSH_DRIVER=fcm|log
*/
return [
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),

        // India requires every SMS template and sender ID to be registered (DLT).
        // MSG91 identifies the registered template by its flow/template id.
        'msg91' => [
            'authkey' => env('MSG91_AUTHKEY'),
            'sender' => env('MSG91_SENDER'),
            'country_code' => '91',
            // key (see the notifications) => MSG91 flow/template id. A key with no id is not sent.
            'templates' => array_filter([
                'booking_request' => env('MSG91_TPL_BOOKING_REQUEST'),
                'booking_confirmed' => env('MSG91_TPL_BOOKING_CONFIRMED'),
                'payout_sent' => env('MSG91_TPL_PAYOUT_SENT'),
                'refund_issued' => env('MSG91_TPL_REFUND_ISSUED'),
            ]),
        ],

        'twilio' => [
            'sid' => env('TWILIO_SID'),
            'token' => env('TWILIO_TOKEN'),
            'from' => env('TWILIO_FROM'),
        ],
    ],

    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER', 'log'),

        // WhatsApp Cloud API (Meta). Business-initiated messages must use an approved template.
        'meta' => [
            'token' => env('WHATSAPP_TOKEN'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'version' => env('WHATSAPP_API_VERSION', 'v21.0'),
            'language' => env('WHATSAPP_LANGUAGE', 'en'),
            // key => approved template name. Parameters are filled in order from the notification.
            'templates' => array_filter([
                'booking_request' => env('WHATSAPP_TPL_BOOKING_REQUEST'),
                'booking_confirmed' => env('WHATSAPP_TPL_BOOKING_CONFIRMED'),
                'payout_sent' => env('WHATSAPP_TPL_PAYOUT_SENT'),
                'refund_issued' => env('WHATSAPP_TPL_REFUND_ISSUED'),
                'booking_declined' => env('WHATSAPP_TPL_BOOKING_DECLINED'),
                // Every other booking event (guest, host and admin): Hi {{1}}, update on UrbanBNB booking {{2}} ({{3}}, {{4}}): {{5}}
                'booking_update' => env('WHATSAPP_TPL_BOOKING_UPDATE'),
            ]),
        ],
    ],

    'push' => [
        'driver' => env('PUSH_DRIVER', 'log'),

        // Firebase Cloud Messaging, HTTP v1. Needs a service account with the
        // "Firebase Cloud Messaging API Admin" role; keep its JSON outside the web root.
        'fcm' => [
            'project_id' => env('FCM_PROJECT_ID', env('FIREBASE_PROJECT_ID')),
            'credentials' => env('FCM_CREDENTIALS'),   // absolute path to the service-account JSON
            // Android notification channel the apps create for these alerts.
            'android_channel' => env('FCM_ANDROID_CHANNEL', 'urbanbnb_default'),
        ],
        'max_tokens_per_user' => 10,
    ],

    // Channels a person gets by default until they choose otherwise.
    // Extra addresses told about every booking event, besides admin accounts (comma separated).
    'admin_emails' => env('NOTIFY_ADMIN_EMAILS'),

    'defaults' => [
        'push' => true,
        'sms' => true,         // transactional only, and only to a verified number
        'whatsapp' => false,   // WhatsApp requires an explicit opt-in
    ],
];
