<?php

namespace Tests\Unit;

use App\Support\SecureToken;
use PHPUnit\Framework\TestCase;

class SecureTokenTest extends TestCase
{
    public function test_tokens_are_url_safe_and_long_enough(): void
    {
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', SecureToken::forQrCode());
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', SecureToken::forCustomerSession());
        $this->assertNotSame(SecureToken::forQrCode(), SecureToken::forQrCode());
    }

    public function test_references_avoid_characters_that_look_alike(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $this->assertMatchesRegularExpression('/^PX-[2-9A-HJKMNP-TV-Z]{8}$/', SecureToken::reference('PX'));
        }
    }
}
