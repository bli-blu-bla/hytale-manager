<?php

return [
    'cookie' => 'hytale_session',
    // Minutes a sign-in lasts (30 days).
    'lifetime' => 30 * 24 * 60,
    // Only with HTTPS in front of the app; browsers drop secure cookies on plain http.
    'secure' => (bool) env('SESSION_SECURE', false),
];
