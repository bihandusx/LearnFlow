<?php

use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    public function testEscapeBlocksHtmlInjection(): void
    {
        $this->assertSame('&lt;script&gt;alert(&#039;x&#039;)&lt;/script&gt;', e("<script>alert('x')</script>"));
        $this->assertSame('&quot;a&quot; &amp; b', e('"a" & b'));
        $this->assertSame('', e(null));
    }

    public function testConfigDotNotation(): void
    {
        $this->assertSame('LearnFlow', config('name'));
        $this->assertSame(5, config('login.max_attempts'));
        $this->assertSame('fallback', config('login.missing', 'fallback'));
    }

    public function testUrlBuilding(): void
    {
        $this->assertSame('/student/dashboard.php', url('student/dashboard.php'));
        $this->assertSame('/payments/checkout.php?type=course&id=4', url('payments/checkout.php', ['type' => 'course', 'id' => 4]));
    }

    public function testMoneyAndAmount(): void
    {
        $this->assertSame('LKR 18,000.00', money(18000));
        $this->assertSame('LKR 0.00', money(null));
        $this->assertSame('1,250.50', amount('1250.5'));
    }

    public function testFormatDate(): void
    {
        $this->assertSame('05 Mar 2026', format_date('2026-03-05'));
        $this->assertSame('-', format_date(null));
        $this->assertSame('-', format_date('0000-00-00'));
    }

    public function testInitials(): void
    {
        $this->assertSame('AP', initials('Alice Perera'));
        $this->assertSame('KJ', initials('kavindi jayasinghe silva'));
        $this->assertSame('U', initials(''));
    }

    public function testRoleLabel(): void
    {
        $this->assertSame('Academic Coordinator', role_label('AcademicCoordinator'));
        $this->assertSame('Administrator', role_label('Admin'));
    }

    public function testStatusBadgeTones(): void
    {
        $this->assertStringContainsString('badge-success', status_badge('Paid'));
        $this->assertStringContainsString('badge-warning', status_badge('pending'));
        $this->assertStringContainsString('badge-danger', status_badge('declined'));
        $this->assertStringContainsString('badge-neutral', status_badge('something-else'));
        $this->assertStringContainsString('badge-danger', status_badge('danger', 'Overdue'));
        $this->assertStringContainsString('>In Progress<', status_badge('in_progress'));
        $this->assertStringContainsString('&lt;b&gt;', status_badge('x', '<b>'), 'Labels are escaped');
    }

    public function testInlineSafeMime(): void
    {
        foreach (['application/pdf', 'image/png', 'image/jpeg', 'video/mp4', 'text/plain'] as $safe) {
            $this->assertTrue(inline_safe_mime($safe), $safe);
        }
        foreach (['text/html', 'image/svg+xml', 'application/javascript', 'application/zip'] as $unsafe) {
            $this->assertFalse(inline_safe_mime($unsafe), $unsafe);
        }
    }

    public function testIntendedUrlOnlyAllowsTheUsersOwnPortal(): void
    {
        $_SESSION['_intended'] = '/student/grades.php?term=2';
        $this->assertSame('/student/grades.php?term=2', Auth::intendedUrl('Student'));
        $this->assertArrayNotHasKey('_intended', $_SESSION, 'Used only once');

        foreach (['/admin/dashboard.php', 'https://evil.example/student/', '/student//evil.example', ''] as $bad) {
            $_SESSION['_intended'] = $bad;
            $this->assertSame('/student/dashboard.php', Auth::intendedUrl('Student'), $bad);
        }
    }

    public function testLuhnCheckForDemoCards(): void
    {
        $this->assertTrue(PaymentRepository::luhnValid('4242424242424242'));
        $this->assertTrue(PaymentRepository::luhnValid('5555555555554444'));
        $this->assertFalse(PaymentRepository::luhnValid('4242424242424241'));
    }
}
