<?php

return [
    // Inclusive cutoff for educational content, using the application's timezone.
    // Change this one value for the next semester (YYYY-MM-DD HH:MM:SS).
    // After changing it on a server with cached config, run: php artisan config:clear
    'starts_at' => '2026-12-20 00:00:00',

    // Classes whose content stays visible regardless of starts_at (school-classes IDs).
    'exempt_class_ids' => [37, 41, 42, 43, 45],
];
