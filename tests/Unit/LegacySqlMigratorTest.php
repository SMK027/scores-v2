<?php

namespace Tests\Unit;

use App\Support\LegacySqlMigrator;
use PHPUnit\Framework\TestCase;

class LegacySqlMigratorTest extends TestCase
{
    public function test_split_ignores_semicolons_in_strings_and_comments(): void
    {
        $sql = "-- commentaire ; ignoré\nINSERT INTO t VALUES ('a;b');\n/* bloc ; */ UPDATE t SET x = 'it''s';";

        $statements = LegacySqlMigrator::splitStatements($sql);

        $this->assertCount(2, $statements);
        $this->assertSame("INSERT INTO t VALUES ('a;b')", $statements[0]);
        $this->assertStringContainsString("'it''s'", $statements[1]);
    }

    public function test_split_handles_delimiter_blocks(): void
    {
        $sql = "DELIMITER //\nCREATE PROCEDURE p()\nBEGIN\n  SELECT 1;\n  SELECT 2;\nEND //\nDELIMITER ;\nSELECT 3;";

        $statements = LegacySqlMigrator::splitStatements($sql);

        $this->assertCount(2, $statements);
        $this->assertStringContainsString('SELECT 1;', $statements[0]);
        $this->assertStringContainsString('SELECT 2;', $statements[0]);
        $this->assertSame('SELECT 3', $statements[1]);
    }
}
