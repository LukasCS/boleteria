<?php

namespace Tests\Unit;

use App\Services\TicketCodes;
use PHPUnit\Framework\TestCase;

class TicketCodesTest extends TestCase
{
    private function codes(string $key = 'base64:'): TicketCodes
    {
        return new TicketCodes($key === 'base64:' ? 'base64:'.base64_encode(str_repeat('k', 32)) : $key);
    }

    public function test_payload_round_trips(): void
    {
        $codes = $this->codes();
        $code = $codes->newCode();
        $this->assertSame(26, strlen($code));
        $this->assertSame($code, $codes->parse($codes->payload($code)));
        $this->assertSame($code, $codes->parse('  '.$codes->payload($code)."\n"));
    }

    public function test_changed_code_or_signature_is_rejected(): void
    {
        $codes = $this->codes();
        $payload = $codes->payload($codes->newCode());
        [$prefix, $code, $sig] = explode('.', $payload);

        $otherCode = $code[0] === 'A' ? 'B'.substr($code, 1) : 'A'.substr($code, 1);
        $this->assertNull($codes->parse("$prefix.$otherCode.$sig"));
        $this->assertNull($codes->parse("$prefix.$code.".strrev($sig)));
        $this->assertNull($codes->parse("BOL2.$code.$sig"));
        $this->assertNull($codes->parse($code));
        $this->assertNull($codes->parse(''));
    }

    public function test_signature_depends_on_app_key(): void
    {
        $a = $this->codes();
        $b = $this->codes('base64:'.base64_encode(str_repeat('z', 32)));
        $code = $a->newCode();
        $this->assertNull($b->parse($a->payload($code)));
    }

    public function test_codes_are_unique(): void
    {
        $codes = $this->codes();
        $seen = [];
        for ($i = 0; $i < 5000; $i++) {
            $seen[$codes->newCode()] = true;
        }
        $this->assertCount(5000, $seen);
    }
}
