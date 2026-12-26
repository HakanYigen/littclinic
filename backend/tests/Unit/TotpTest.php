<?php

namespace Tests\Unit;

use App\Shared\Support\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    /** RFC 6238 SHA-1 test vektörü (secret: "12345678901234567890"). */
    public function test_rfc6238_vector(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');

        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        // RFC vektörü 8 hane: 94287082 → 6 hane: 287082
        $this->assertSame('287082', Totp::code($secret, 59));
    }

    public function test_base32_roundtrip(): void
    {
        $binary = random_bytes(20);

        $this->assertSame($binary, Totp::base32Decode(Totp::base32Encode($binary)));
    }

    public function test_verify_accepts_time_window_and_rejects_invalid(): void
    {
        $secret = Totp::generateSecret();
        $code = Totp::code($secret);

        $this->assertTrue(Totp::verify($secret, $code));
        $this->assertFalse(Totp::verify($secret, '000000') && $code !== '000000');
        $this->assertFalse(Totp::verify($secret, 'abc'));
    }

    public function test_otpauth_uri_format(): void
    {
        $uri = Totp::otpauthUri('LittClinic', 'admin@littclinic.local', 'ABC234');

        $this->assertStringStartsWith('otpauth://totp/LittClinic:admin%40littclinic.local?', $uri);
        $this->assertStringContainsString('secret=ABC234', $uri);
    }
}
