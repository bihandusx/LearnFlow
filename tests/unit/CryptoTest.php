<?php

use PHPUnit\Framework\TestCase;

final class CryptoTest extends TestCase
{
    public function testEncryptDecryptRoundTrip(): void
    {
        $plain = 'Allergic to penicillin; asthma (uses inhaler)';
        $stored = Crypto::encrypt($plain);

        $this->assertStringStartsWith('enc:v1:', $stored);
        $this->assertStringNotContainsString('penicillin', $stored);
        $this->assertTrue(Crypto::isEncrypted($stored));
        $this->assertSame($plain, Crypto::decrypt($stored));
    }

    public function testUnicodeRoundTrip(): void
    {
        $plain = 'වෛද්‍ය නිලන්ත - 077 123 4567';
        $this->assertSame($plain, Crypto::decrypt(Crypto::encrypt($plain)));
    }

    public function testEachEncryptionUsesAFreshIv(): void
    {
        $this->assertNotSame(Crypto::encrypt('same text'), Crypto::encrypt('same text'));
    }

    public function testNullAndEmptyAreLeftAlone(): void
    {
        $this->assertNull(Crypto::encrypt(null));
        $this->assertSame('', Crypto::encrypt(''));
        $this->assertNull(Crypto::decrypt(null));
    }

    public function testLegacyPlainTextIsReturnedUnchanged(): void
    {
        $this->assertSame('Dr. Silva', Crypto::decrypt('Dr. Silva'));
        $this->assertFalse(Crypto::isEncrypted('Dr. Silva'));
    }

    public function testTamperedCiphertextIsRejected(): void
    {
        $stored = Crypto::encrypt('Blood group O+');
        $raw = base64_decode(substr($stored, 7));
        $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);

        $this->assertNull(Crypto::decrypt('enc:v1:' . base64_encode($raw)));
        $this->assertNull(Crypto::decrypt('enc:v1:not-base64!!'));
        $this->assertNull(Crypto::decrypt('enc:v1:' . base64_encode('short')));
    }

    public function testEncryptedLengthFitsTheFamilyDoctorColumn(): void
    {
        // student_emergency_contacts.family_doctor_contact is VARCHAR(512);
        // the form allows 350 bytes of plain text.
        $this->assertLessThanOrEqual(512, strlen(Crypto::encrypt(str_repeat('x', 350))));
    }

    public function testBlindIndexIsDeterministicAndCaseInsensitive(): void
    {
        $this->assertSame(Crypto::blindIndex('901234567v'), Crypto::blindIndex(' 901234567V '));
        $this->assertNotSame(Crypto::blindIndex('901234567V'), Crypto::blindIndex('901234568V'));
        $this->assertSame(64, strlen(Crypto::blindIndex('x')));
    }
}
