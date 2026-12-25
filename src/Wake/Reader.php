<?php

namespace App\Wake;

/** Reads bytes from front to back and throws instead of reading past the end. */
final class Reader
{
    private int $at = 0;

    public function __construct(private readonly string $bytes) {}

    public function take(int $length): string
    {
        if ($length > strlen($this->bytes) - $this->at) {
            throw new \UnexpectedValueException('ends too early');
        }
        $this->at += $length;
        return substr($this->bytes, $this->at - $length, $length);
    }

    public function number(int $bytes): int
    {
        return (int) hexdec(bin2hex($this->take($bytes)));
    }

    /** QUIC's numbers: the first two bits tell the length. */
    public function varint(): int
    {
        $first = $this->number(1);
        $more = (1 << ($first >> 6)) - 1;
        return ($first & 0x3f) << (8 * $more) | ($more ? $this->number($more) : 0);
    }

    public function position(): int
    {
        return $this->at;
    }

    public function done(): bool
    {
        return $this->at >= strlen($this->bytes);
    }
}
