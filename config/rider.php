<?php

return [

    // Most food deliveries and Buy-for-Me requests one rider may be working on at once.
    'max_active_deliveries' => 3,

    // A rider is never sent more than this many UNREAD "new job" alerts at a time.
    'max_unread_job_alerts' => 5,

    // Youngest age a rider may apply at.
    'minimum_age' => 18,

    // The choices in the "Vehicle type" drop-down. Edit this list freely.
    'vehicle_types' => ['Motorcycle', 'Scooter', 'Tricycle'],

    // Largest upload sizes, in kilobytes (5120 = 5 MB, 3072 = 3 MB).
    'document_max_kb' => 5120,
    'photo_max_kb' => 3072,

];