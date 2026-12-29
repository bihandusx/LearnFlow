<?php

use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testTokenIsRandomAndStablePerSession(): void
    {
        $token = Csrf::token();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertSame($token, Csrf::token());

        $_SESSION = [];
        $this->assertNotSame($token, Csrf::token(), 'A new session gets a new token');
    }

    public function testFieldPrintsTheHiddenInput(): void
    {
        $html = Csrf::field();
        $this->assertStringContainsString('type="hidden"', $html);
        $this->assertStringContainsString('name="csrf_token"', $html);
        $this->assertStringContainsString('value="' . Csrf::token() . '"', $html);
    }

    public function testIsValid(): void
    {
        $token = Csrf::token();
        $this->assertTrue(Csrf::isValid($token));
        $this->assertFalse(Csrf::isValid(strrev($token)));
        $this->assertFalse(Csrf::isValid(''));
        $this->assertFalse(Csrf::isValid(null));
    }

    public function testNoTokenInSessionNeverValidates(): void
    {
        $this->assertFalse(Csrf::isValid(''));
        $this->assertFalse(Csrf::isValid('anything'));
    }

    public function testGetRequestsAreNotChecked(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        Csrf::verifyRequest();
        $this->addToAssertionCount(1); // reaching here means no abort()
    }
}
