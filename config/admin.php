<?php

return [

    // Used ONLY by "php artisan db:seed --class=AdminSeeder" to create the first administrator.
    // Put these in .env, run the seeder once, then DELETE the ADMIN_PASSWORD line from .env.
    'name' => env('ADMIN_NAME', 'System Administrator'),
    'email' => env('ADMIN_EMAIL'),
    'phone' => env('ADMIN_PHONE'),
    'password' => env('ADMIN_PASSWORD'),

];