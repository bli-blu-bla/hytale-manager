<?php

namespace Tests\Unit;

use App\Auth\Password;
use App\Auth\RateLimiter;
use PHPUnit\Framework\TestCase;
use Tests\TempDirectory;

class AuthTest extends TestCase
{
    use TempDirectory { setUp as makeDirectory; }

    protected function setUp(): void
    {
        $this->makeDirectory();
        $_SESSION = [];
    }

    public function testPasswordSignsInUntilItChanges(): void
    {
        $password = new Password("$this->dir/hash");
        self::assertFalse($password->attempt(''));

        $password->set('richtig-lang');
        self::assertFalse($password->attempt('falsch'));
        self::assertFalse($password->signedIn());
        self::assertTrue($password->attempt('richtig-lang'));
        self::assertTrue($password->signedIn());
        self::assertSame('0600', substr(sprintf('%o', fileperms("$this->dir/hash")), -4));

        $password->set('ein-neues-passwort');
        self::assertFalse($password->signedIn());
    }

    public function testLimiterBlocksAfterTooManyFailures(): void
    {
        $limiter = new RateLimiter("$this->dir/limits.json", max: 2);
        $limiter->hit('a');
        self::assertSame(0, $limiter->blockedFor('a'));
        $limiter->hit('a');
        self::assertGreaterThan(0, $limiter->blockedFor('a'));
        self::assertSame(0, $limiter->blockedFor('b'));
        $limiter->clear('a');
        self::assertSame(0, $limiter->blockedFor('a'));
    }
}
