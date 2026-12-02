<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\GameCode;
use Tests\TestCase;

final class GameCodeTest extends TestCase
{
    public function test_code_is_eight_characters_from_safe_alphabet(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $code = GameCode::generate();

            $this->assertMatchesRegularExpression('/^[2-9A-HJ-NP-Z]{8}$/', $code);
        }
    }

    public function test_normalize_removes_spaces_and_lowercase(): void
    {
        $this->assertSame('ABC123', GameCode::normalize(' abc-123 '));
        $this->assertSame('ABC123', GameCode::normalize('abc123'));
    }

    public function test_display_groups_six_and_eight_character_codes(): void
    {
        $this->assertSame('ABC 123', GameCode::display('abc123'));
        $this->assertSame('ABCD EFGH', GameCode::display('abcdefgh'));
    }
}
