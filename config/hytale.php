<?php

return [
    // The folder with start.sh, Assets.zip and Server/.
    'directory' => rtrim((string) env('HYTALE_DIR', ''), '/'),
    // core.sock from process.toml.
    'socket' => (string) env('PROCD_SOCKET', root('var', 'procd.sock')),
];
