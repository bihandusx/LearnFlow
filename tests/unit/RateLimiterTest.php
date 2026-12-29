<?php

use PHPUnit\Framework\TestCase;

/**
 * Uses the real login_attempts table with addresses from the TEST-NET range
 * (192.0.2.x), which no real visitor can have, and cleans up afterwards.
 */
final class RateLimiterTest extends TestCase
{
    private mysqli $conn;
    private string $ip;

    protected function setUp(): void
    {
        $conn = learnflow_test_db();
        if (!$conn) {
            $this->markTestSkipped('MySQL is not reachable.');
        }
        $this->conn = $conn;
        $this->ip = '192.0.2.' . random_int(1, 254);
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        if (isset($this->conn)) {
            $this->cleanUp();
        }
    }

    private function cleanUp(): void
    {
        $this->conn->query("DELETE FROM login_attempts WHERE ip_address LIKE '192.0.2.%' OR email LIKE '%@ratelimit.test'");
    }

    private function fail_(string $email, int $times, ?string $ip = null): void
    {
        for ($i = 0; $i < $times; $i++) {
            RateLimiter::hit($this->conn, $email, $ip ?? $this->ip, false);
        }
    }

    public function testAccountIsLockedAfterMaxFailures(): void
    {
        $email = 'student@ratelimit.test';
        $this->fail_($email, 4);
        $this->assertFalse(RateLimiter::tooManyAttempts($this->conn, $email, $this->ip));
        $this->assertSame(4, RateLimiter::failures($this->conn, $email, $this->ip));

        $this->fail_($email, 1);
        $this->assertTrue(RateLimiter::tooManyAttempts($this->conn, $email, $this->ip));
        $this->assertGreaterThanOrEqual(1, RateLimiter::minutesUntilUnlock($this->conn, $email, $this->ip));
    }

    public function testLockedAccountIsLockedFromAnyIp(): void
    {
        $email = 'target@ratelimit.test';
        for ($i = 1; $i <= 5; $i++) {
            RateLimiter::hit($this->conn, $email, "192.0.2.$i", false);
        }
        $this->assertTrue(RateLimiter::tooManyAttempts($this->conn, $email, '192.0.2.200'));
    }

    public function testSuccessfulLoginClearsFailures(): void
    {
        $email = 'teacher@ratelimit.test';
        $this->fail_($email, 3);
        RateLimiter::hit($this->conn, $email, $this->ip, true);
        $this->assertSame(0, RateLimiter::failures($this->conn, $email, $this->ip));
    }

    public function testSharedIpIsOnlyLockedAfterTheHigherIpLimit(): void
    {
        // A computer lab: many students on one IP, each mistyping a few times.
        for ($i = 1; $i <= 19; $i++) {
            RateLimiter::hit($this->conn, "lab$i@ratelimit.test", $this->ip, false);
        }
        $this->assertFalse(RateLimiter::tooManyAttempts($this->conn, 'new@ratelimit.test', $this->ip));

        RateLimiter::hit($this->conn, 'lab20@ratelimit.test', $this->ip, false);
        $this->assertTrue(RateLimiter::tooManyAttempts($this->conn, 'new@ratelimit.test', $this->ip));
    }

    public function testPasswordResetRequestsDoNotLockLogin(): void
    {
        $email = 'parent@ratelimit.test';
        $this->fail_(RateLimiter::RESET_PREFIX . $email, 6);

        $this->assertFalse(RateLimiter::tooManyAttempts($this->conn, $email, $this->ip), 'login still allowed');
        $this->assertTrue(RateLimiter::tooManyAttempts($this->conn, RateLimiter::RESET_PREFIX . $email, $this->ip), 'reset limited');
    }
}
