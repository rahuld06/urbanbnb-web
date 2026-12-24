<?php

return [
    // Appears on every invoice and in the site footer.
    'legal_name' => env('COMPANY_LEGAL_NAME', 'UrbanBNB Technologies Private Limited'),
    'trading_name' => env('COMPANY_TRADING_NAME', 'UrbanBNB'),
    'address' => env('COMPANY_ADDRESS', 'Registered office address, City, State, PIN'),
    'state' => env('COMPANY_STATE', 'Karnataka'),
    'state_code' => env('COMPANY_STATE_CODE', '29'),   // GST state code
    'gstin' => env('COMPANY_GSTIN'),                   // leave empty until registered
    'pan' => env('COMPANY_PAN'),
    'cin' => env('COMPANY_CIN'),

    // One number and one inbox for everyone. Guests and hosts never exchange
    // personal contact details through us.
    'support' => [
        'phone' => env('SUPPORT_PHONE', '+91 80 4718 2200'),
        // Digits only, with country code: used to build wa.me links.
        'whatsapp' => env('SUPPORT_WHATSAPP', '918047182200'),
        'email' => env('SUPPORT_EMAIL', 'help@urbanbnb.in'),
        'hours' => env('SUPPORT_HOURS', '9am to 9pm IST, every day'),
    ],

    /*
    | Grievance Officer, shown at /grievance-officer. The Consumer Protection
    | (E-Commerce) Rules, 2020 and the IT Rules, 2021 require a named officer
    | with contact details. Must be a real person, resident in India.
    */
    'grievance' => [
        'name' => env('GRIEVANCE_OFFICER_NAME'),
        'designation' => env('GRIEVANCE_OFFICER_DESIGNATION', 'Grievance Officer'),
        'email' => env('GRIEVANCE_OFFICER_EMAIL'),
        'phone' => env('GRIEVANCE_OFFICER_PHONE'),
    ],

    'invoice' => [
        // Series prefix per document type.
        'booking_prefix' => env('INVOICE_BOOKING_PREFIX', 'INV'),
        'credit_prefix' => env('INVOICE_CREDIT_PREFIX', 'CRN'),
        'payout_prefix' => env('INVOICE_PAYOUT_PREFIX', 'STM'),

        /*
        | GST on the platform's own fees (guest service fee and host commission).
        | 1800 = 18%. Whether GST also applies to the stay itself, and whether
        | you must collect TCS under section 194-O, depends on your registration
        | and turnover. Confirm both with a chartered accountant before issuing
        | these to real customers.
        */
        'fee_gst_bps' => (int) env('INVOICE_FEE_GST_BPS', 1800),
        'place_of_supply_note' => env('INVOICE_POS_NOTE', 'Place of supply: location of the property'),
    ],
];
