<?php

return [
    // The folder with start.sh, Assets.zip and Server/.
    'directory' => rtrim((string) env('HYTALE_DIR', ''), '/'),
    // core.sock from process.toml.
    'socket' => (string) env('PROCD_SOCKET', root('var', 'procd.sock')),
    // Where players connect, as in process.toml. HYTALE_ARGS may contain another --bind; in Docker the port is fixed.
    'address' => preg_match('/(?:--bind|-b)[ =]"?([\w.\[\]:]*:\d+)/', (string) env('HYTALE_ARGS', ''), $bind)
        ? $bind[1]
        : '0.0.0.0:' . (env('HYTALE_PORT') ?: 5520),
];
