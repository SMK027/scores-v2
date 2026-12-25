<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HelpersTest extends TestCase
{
    public function test_format_duration(): void
    {
        $this->assertSame('0s', format_duration(0));
        $this->assertSame('45s', format_duration(45));
        $this->assertSame('2min', format_duration(120));
        $this->assertSame('1h 23min 45s', format_duration(5025));
    }

    public function test_truncate(): void
    {
        $this->assertSame('Bonjour', truncate('Bonjour', 10));
        $this->assertSame('Bonj...', truncate('Bonjour', 4));
        $this->assertSame('Éé…', truncate('Éécole', 2, '…'));
    }

    public function test_format_date(): void
    {
        $this->assertSame('-', format_date(null));
        $this->assertSame('25/12/2026 10:30', format_date('2026-12-25 10:30:00'));
        $this->assertSame('2026', format_date('2026-12-25', 'Y'));
    }

    public function test_time_ago_now(): void
    {
        $this->assertSame("à l'instant", time_ago(date('Y-m-d H:i:s')));
        $this->assertSame('-', time_ago(null));
    }

    public static function labels(): array
    {
        return [
            ['game_status_label', 'in_progress', 'En cours'],
            ['game_status_label', 'unknown', 'unknown'],
            ['game_status_class', 'completed', 'badge-primary'],
            ['win_condition_label', 'lowest_score', 'Score le plus bas'],
            ['space_role_label', 'manager', 'Gestionnaire'],
            ['global_role_label', 'superadmin', 'Super Admin'],
            ['round_status_label', 'paused', 'En pause'],
            ['round_status_class', 'completed', 'badge-success'],
        ];
    }

    #[DataProvider('labels')]
    public function test_labels(string $fn, string $value, string $expected): void
    {
        $this->assertSame($expected, $fn($value));
    }

    public function test_normalize_email(): void
    {
        $this->assertSame('john@example.com', User::normalizeEmail('  John@Example.COM '));
        $this->assertSame('johndoe@gmail.com', User::normalizeEmail('John.Doe+promo@googlemail.com'));
        $this->assertSame('jo.hn+x@outlook.fr', User::normalizeEmail('jo.hn+x@outlook.fr'));
    }
}
