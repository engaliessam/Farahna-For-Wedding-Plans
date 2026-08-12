<?php

namespace Tests\Unit;

use App\Services\IdentityNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IdentityNormalizerTest extends TestCase
{
    #[DataProvider('phones')]
    public function test_it_normalizes_egyptian_phone_formats(string $input, string $expected): void
    {
        $this->assertSame($expected, (new IdentityNormalizer)->phone($input));
    }

    public static function phones(): array
    {
        return [
            ['01012345678', '+201012345678'],
            ['+20 10 1234 5678', '+201012345678'],
            ['0020-10-1234-5678', '+201012345678'],
            ['٠١٠١٢٣٤٥٦٧٨', '+201012345678'],
        ];
    }

    public function test_it_normalizes_email_case_and_whitespace(): void
    {
        $this->assertSame('person@example.com', (new IdentityNormalizer)->email('  Person@Example.COM '));
    }
}
