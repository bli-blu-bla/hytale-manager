<?php

namespace Tests\Unit;

use App\Wake\Initial;
use App\Wake\Knocks;
use PHPUnit\Framework\TestCase;

class KnocksTest extends TestCase
{
    private const string GAME = '192.168.1.5:50000';

    public function testAGameThatKnocksTwiceIsAJoin(): void
    {
        $knocks = new Knocks();
        self::assertFalse($knocks->add(self::GAME, self::packet(0, self::hello('hytale/3', 'hytale/2')), 100));
        self::assertFalse($knocks->add(self::GAME, self::packet(1, self::hello('hytale/3', 'hytale/2')), 100.01));
        self::assertTrue($knocks->add(self::GAME, self::packet(2, self::hello('hytale/3', 'hytale/2')), 101));
    }

    public function testAHelloInTwoPiecesInAnyOrder(): void
    {
        $hello = self::hello('hytale/3');
        $knocks = new Knocks();
        self::assertFalse($knocks->add(self::GAME, self::packet(1, substr($hello, 50), 50), 100));
        self::assertFalse($knocks->add(self::GAME, self::packet(2, substr($hello, 50), 50), 101));
        self::assertTrue($knocks->add(self::GAME, self::packet(3, substr($hello, 0, 50)), 103));
    }

    public function testScannersDoNotWake(): void
    {
        $knocks = new Knocks();
        $web = self::packet(0, self::hello('h3'));
        $game = self::packet(0, self::hello('hytale/3'));
        foreach (['', "\0", 'hallo', str_repeat("\xff", 1200), str_repeat("\xc0", 1200), "\xc0\0\0\0\1" . str_repeat("\0", 1195), substr($game, 0, 1199), substr_replace($game, 'x', 600, 1), $web] as $i => $datagram) {
            self::assertFalse($knocks->add('scanner:1', $datagram, 100), "$i");
            self::assertFalse($knocks->add('scanner:1', $datagram, 101), "$i again");
        }
        // One packet each from many places, or the second only much later
        self::assertFalse($knocks->add('scanner:2', $game, 100));
        self::assertFalse($knocks->add('scanner:3', $game, 101));
        self::assertFalse($knocks->add('scanner:2', $game, 200));
    }

    public function testDamagedPacketsOnlyEverThrowTheExpected(): void
    {
        mt_srand(1);
        $game = self::packet(0, self::hello('hytale/3'));
        $hello = self::hello('hytale/3');
        for ($i = 0; $i < 3000; $i++) {
            $broken = $game;
            $broken[mt_rand(0, 40)] = chr(mt_rand(0, 255));
            self::assertFalse(new Knocks()->add('x', $broken, 1));
            $hello[mt_rand(0, strlen($hello) - 1)] = chr(mt_rand(0, 255));
            Initial::protocols([0 => $hello]);
        }
    }

    private static function hello(string ...$protocols): string
    {
        $names = implode('', array_map(fn($name) => chr(strlen($name)) . $name, $protocols));
        $extensions = pack('nn', 10, 2) . 'xx' . pack('nnn', 16, strlen($names) + 2, strlen($names)) . $names;
        $body = "\x03\x03" . str_repeat('r', 32) . "\0" . pack('n', 2) . "\x13\x01" . "\x01\0" . pack('n', strlen($extensions)) . $extensions;
        return "\x01" . substr(pack('N', strlen($body)), 1) . $body;
    }

    /** An Initial as a client sends it, with the connection ID and keys of RFC 9001, appendix A.1. */
    private static function packet(int $number, string $crypto, int $offset = 0): string
    {
        $plain = str_pad("\x06" . pack('n', $offset | 0x4000) . pack('n', strlen($crypto) | 0x4000) . $crypto, 1162, "\0");
        $header = "\xc3\0\0\0\1\x08" . hex2bin('8394c8f03e515708') . "\0\0" . pack('n', (strlen($plain) + 20) | 0x4000);
        $pn = pack('N', $number);
        $sealed = openssl_encrypt($plain, 'aes-128-gcm', hex2bin('1f369613dd76d5467730efcbe3b1a22d'), OPENSSL_RAW_DATA, hex2bin('fa044b2f42a3fd3b46fb255c') ^ str_pad($pn, 12, "\0", STR_PAD_LEFT), $tag, $header . $pn);
        $mask = openssl_encrypt(substr($sealed . $tag, 0, 16), 'aes-128-ecb', hex2bin('9f50449e04a0e810283a1e9933adedd2'), OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING);
        $header[0] = chr(ord($header[0]) ^ (ord($mask[0]) & 0x0f));
        return $header . ($pn ^ substr($mask, 1, 4)) . $sealed . $tag;
    }
}
