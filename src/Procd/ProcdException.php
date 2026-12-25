<?php

namespace App\Procd;

use RuntimeException;

/** An error answer from procd (code = its JSON-RPC error code) or no answer at all. */
class ProcdException extends RuntimeException
{
    /** Our own code: socket missing, refused or silent. */
    public const UNREACHABLE = -1;
    public const UNKNOWN_KEY = -32001;
    public const READONLY = -32002;
    public const PROCESS_READONLY = -32003;
    /** Start on a running / stop on a stopped process. */
    public const ALREADY = -32004;
    public const NO_CONSOLE = -32005;
    /** Not running, or it doesn't read its stdin. */
    public const INPUT_REJECTED = -32006;

    /** Message for the page (German, like the rest of the UI). */
    public function userMessage(): string
    {
        return match ($this->getCode()) {
            self::UNKNOWN_KEY => 'procd kennt keinen Prozess „hytale“ (process.toml prüfen).',
            self::READONLY => 'procd läuft nur lesend, Starten und Stoppen ist abgeschaltet.',
            self::PROCESS_READONLY => 'Dieser Prozess ist in der process.toml geschützt.',
            self::ALREADY => 'Der Server ist schon in diesem Zustand.',
            self::NO_CONSOLE => 'Für diesen Prozess fehlt „console = true“ in der process.toml.',
            self::INPUT_REJECTED => 'Der Server nimmt gerade keine Befehle an.',
            default => $this->getMessage(),
        };
    }
}
