<?php

use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testRequiredFieldMissingOrBlankFails(): void
    {
        $v = (new Validator(['name' => '   ']))->required('name', 'Full name')->required('email', 'Email');
        $this->assertTrue($v->fails());
        $this->assertSame('Full name is required.', $v->errors()['name']);
        $this->assertArrayHasKey('email', $v->errors());
    }

    public function testValuesAreTrimmedAndNonStringsAreEmpty(): void
    {
        $v = new Validator(['name' => '  Alice  ', 'list' => ['x']]);
        $this->assertSame('Alice', $v->value('name'));
        $this->assertSame('', $v->value('list'));
    }

    public function testMaxCountsMultibyteCharacters(): void
    {
        $this->assertFalse((new Validator(['n' => str_repeat('ශ', 10)]))->max('n', 10)->fails());
        $this->assertTrue((new Validator(['n' => str_repeat('a', 11)]))->max('n', 10)->fails());
    }

    public function testEmail(): void
    {
        $this->assertFalse((new Validator(['e' => 'alice@learnflow.demo']))->email('e')->fails());
        $this->assertTrue((new Validator(['e' => 'alice@']))->email('e')->fails());
        $this->assertFalse((new Validator(['e' => '']))->email('e')->fails(), 'Optional when empty');
    }

    public function testPhoneAcceptsSriLankanAndInternationalFormats(): void
    {
        foreach (['0771234567', '+94 77 123 4567', '(011) 234-5678'] as $ok) {
            $this->assertFalse((new Validator(['p' => $ok]))->phone('p')->fails(), $ok);
        }
        foreach (['12345', 'phone-me', '+94771234567890123'] as $bad) {
            $this->assertTrue((new Validator(['p' => $bad]))->phone('p')->fails(), $bad);
        }
    }

    public function testNicOldAndNewFormats(): void
    {
        foreach (['901234567V', '901234567x', '200012345678'] as $ok) {
            $this->assertFalse((new Validator(['n' => $ok]))->nic('n')->fails(), $ok);
        }
        foreach (['90123456V', '9012345678V', '20001234567', 'ABCDEFGHIJ'] as $bad) {
            $this->assertTrue((new Validator(['n' => $bad]))->nic('n')->fails(), $bad);
        }
    }

    public function testDateRejectsImpossibleDates(): void
    {
        $this->assertFalse((new Validator(['d' => '2024-02-29']))->date('d')->fails());
        $this->assertTrue((new Validator(['d' => '2023-02-29']))->date('d')->fails());
        $this->assertTrue((new Validator(['d' => '29/02/2024']))->date('d')->fails());
    }

    public function testTime(): void
    {
        $this->assertFalse((new Validator(['t' => '08:30']))->time('t')->fails());
        $this->assertFalse((new Validator(['t' => '23:59:59']))->time('t')->fails());
        $this->assertTrue((new Validator(['t' => '24:00']))->time('t')->fails());
    }

    public function testInIsStrict(): void
    {
        $this->assertFalse((new Validator(['r' => 'Student']))->in('r', ['Student', 'Parent'])->fails());
        $this->assertTrue((new Validator(['r' => 'Admin']))->in('r', ['Student', 'Parent'])->fails());
    }

    public function testNumericRange(): void
    {
        $this->assertFalse((new Validator(['m' => '75.5']))->numeric('m', 'Marks', 0, 100)->fails());
        $this->assertTrue((new Validator(['m' => '101']))->numeric('m', 'Marks', 0, 100)->fails());
        $this->assertTrue((new Validator(['m' => '-1']))->numeric('m', 'Marks', 0, 100)->fails());
        $this->assertTrue((new Validator(['m' => 'ten']))->numeric('m', 'Marks')->fails());
    }

    public function testPasswordPolicy(): void
    {
        $this->assertSame([], Validator::passwordProblems('Password@123'));
        $this->assertCount(3, Validator::passwordProblems('abc'), 'too short, no upper case, no number');
        $this->assertContains('must contain a number.', Validator::passwordProblems('Password'));
        $this->assertContains('must contain an upper-case letter.', Validator::passwordProblems('password1'));
        $this->assertNotEmpty(Validator::passwordProblems(null));
    }

    public function testMatchesAndCustomCheck(): void
    {
        $v = (new Validator(['p' => 'Secret123', 'c' => 'Secret124']))
            ->matches('c', 'p', 'Passwords do not match.')
            ->check(false, 'terms', 'Please accept the terms.');
        $this->assertSame(['c' => 'Passwords do not match.', 'terms' => 'Please accept the terms.'], $v->errors());
    }

    public function testOnlyTheFirstErrorPerFieldIsKept(): void
    {
        $v = (new Validator(['e' => '']))->required('e', 'Email')->check(false, 'e', 'Second message');
        $this->assertSame('Email is required.', $v->first());
        $this->assertCount(1, $v->errors());
    }
}
