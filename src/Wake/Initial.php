<?php

namespace App\Wake;

/**
 * The first packet of a QUIC v1 connection (RFC 9001, 5). Its content is encrypted with keys that follow from the
 * packet itself, so it can be read without being the server. Comes from strangers: whatever is wrong with it throws.
 */
final class Initial
{
    private const string SALT = '38762cf7f55934b34d179ae6a4c80cadccbb7f0a';

    /** @param array<int, string> $crypto pieces of the TLS ClientHello by their offset */
    private function __construct(public readonly string $connection, public readonly array $crypto) {}

    /** @throws \UnexpectedValueException if the datagram isn't one */
    public static function parse(string $datagram): self
    {
        $in = new Reader($datagram);
        $first = $in->number(1);
        // Long header, type Initial, version 1; clients fill such datagrams up to 1200 bytes.
        if (strlen($datagram) < 1200 || ($first & 0xf0) !== 0xc0 || $in->number(4) !== 1) {
            throw new \UnexpectedValueException('not an Initial');
        }
        $connection = $in->take($in->number(1));
        $in->take($in->number(1));
        $in->take($in->varint());
        $length = $in->varint();
        $header = substr($datagram, 0, $in->position());
        $body = $in->take($length);
        if (strlen($body) < 20) {
            throw new \UnexpectedValueException('too short');
        }

        $secret = self::expand(hash_hmac('sha256', $connection, hex2bin(self::SALT), true), 'client in', 32);
        $mask = openssl_encrypt(substr($body, 4, 16), 'aes-128-ecb', self::expand($secret, 'quic hp', 16), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);
        $first ^= ord($mask[0]) & 0x0f;
        $size = ($first & 3) + 1;
        $number = substr($body, 0, $size) ^ substr($mask, 1, $size);
        $plain = openssl_decrypt(
            substr($body, $size, -16),
            'aes-128-gcm',
            self::expand($secret, 'quic key', 16),
            OPENSSL_RAW_DATA,
            self::expand($secret, 'quic iv', 12) ^ str_pad($number, 12, "\0", STR_PAD_LEFT),
            substr($body, -16),
            chr($first) . substr($header, 1) . $number,
        );
        if ($plain === false) {
            throw new \UnexpectedValueException('not decryptable');
        }
        return new self($connection, self::crypto(new Reader($plain)));
    }

    /**
     * Protocols the client offers (ALPN).
     *
     * @param array<int, string> $crypto of all packets of the connection so far
     * @return list<string> empty while pieces are missing
     */
    public static function protocols(array $crypto): array
    {
        ksort($crypto);
        $hello = '';
        foreach ($crypto as $offset => $piece) {
            if ($offset <= strlen($hello)) {
                $hello = substr($hello, 0, $offset) . $piece . substr($hello, $offset + strlen($piece));
            }
        }
        try {
            $in = new Reader($hello);
            if ($in->number(1) !== 1) {
                return [];
            }
            $in = new Reader($in->take($in->number(3)));
            $in->take(34); // version, random
            $in->take($in->number(1)); // session
            $in->take($in->number(2)); // ciphers
            $in->take($in->number(1)); // compression
            $extensions = new Reader($in->take($in->number(2)));
            while (!$extensions->done()) {
                $type = $extensions->number(2);
                $extension = new Reader($extensions->take($extensions->number(2)));
                if ($type === 16) {
                    $list = new Reader($extension->take($extension->number(2)));
                    for ($names = []; !$list->done();) {
                        $names[] = $list->take($list->number(1));
                    }
                    return $names;
                }
            }
        } catch (\UnexpectedValueException) {
        }
        return [];
    }

    /** @return array<int, string> */
    private static function crypto(Reader $frames): array
    {
        $pieces = [];
        while (!$frames->done()) {
            $type = $frames->varint();
            if ($type === 6) {
                $offset = $frames->varint();
                $pieces[$offset] = $frames->take($frames->varint());
            } elseif ($type > 1) { // 0 padding, 1 ping
                break;
            }
        }
        return $pieces;
    }

    /** HKDF-Expand-Label of TLS 1.3, enough for up to 32 bytes. */
    private static function expand(string $secret, string $label, int $length): string
    {
        $label = "tls13 $label";
        return substr(hash_hmac('sha256', pack('n', $length) . chr(strlen($label)) . "$label\0\x01", $secret, true), 0, $length);
    }
}
