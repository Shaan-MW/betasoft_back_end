<?php

return [
    'bank' => [
        'account_name' => env('BETASOFT_BANK_ACCOUNT_NAME', 'K.Chandra Balan'),
        'accounts' => [
            [
                'bank' => 'Hatton National Bank',
                'account_number' => env('BETASOFT_HNB_ACCOUNT', '033020201753'),
            ],
            [
                'bank' => "People's Bank",
                'account_number' => env('BETASOFT_PEOPLES_ACCOUNT', '016200130030773'),
            ],
        ],
    ],
];
