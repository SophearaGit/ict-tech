<?php

/*
 * Shop settings. (The categories are no longer listed here: they live in the `categories`
 * table and are managed from the admin's Categories page.)
 */
return [
    // The shop runs on Phnom Penh time (UTC+7, no daylight saving); the app and the database
    // stay on UTC. Day boundaries in the dashboard chart and the sales report use this.
    'timezone' => 'Asia/Phnom_Penh',

    // The first owner account, read by `php artisan db:seed` from the server's .env. Read here, not with
    // env() in the seeder, so it still works when the configuration is cached. The seeder only creates
    // this account when its email is not an admin yet; it never changes an existing admin or password.
    'owner' => [
        'name' => env('ADMIN_NAME', 'Admin'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    // The shop's own bank account, shown to a customer after they place a bank-transfer (ABA) order so
    // they know where to send the money and which order number to write as the note. Set these in .env;
    // while the account name or number is empty the page says the shop will get in touch with the details.
    // `qr_image` is optional: a picture of your own ABA QR code saved inside public/ (for example
    // public/assets/img/khqr.png, then PAY_QR_IMAGE=assets/img/khqr.png).
    'payment' => [
        'bank' => env('PAY_BANK_NAME', 'ABA Bank'),
        'account_name' => env('PAY_ACCOUNT_NAME'),
        'account_number' => env('PAY_ACCOUNT_NUMBER'),
        'qr_image' => env('PAY_QR_IMAGE'),
    ],

    // Brand logos are saved straight into public/ (not Laravel's storage/ folder), so no
    // `storage:link` is needed on the server. `path` is the public URL path of `dir`.
    'brand_logos' => [
        'dir' => public_path('uploads/brands'),
        'path' => 'uploads/brands',
    ],
];
