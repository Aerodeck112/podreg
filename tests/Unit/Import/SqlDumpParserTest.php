<?php

namespace Tests\Unit\Import;

use App\Domain\Import\Crm\CrmImporter;
use App\Domain\Import\Crm\SqlDumpParser;
use PHPUnit\Framework\TestCase;

class SqlDumpParserTest extends TestCase
{
    public function test_parses_inserts_with_and_without_column_lists_escapes_and_nulls(): void
    {
        $sql = <<<'SQL'
        -- comentariu; cu punct și virgulă
        /*!40101 SET NAMES utf8mb4 */;
        CREATE TABLE `leads` (
          `id` int unsigned NOT NULL AUTO_INCREMENT,
          `name` varchar(190) NOT NULL,
          `message` text,
          `estimate_total` decimal(12,2) DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_name` (`name`)
        ) ENGINE=InnoDB;
        INSERT INTO `leads` VALUES (1,'Ana; \'test\'','Linia 1\nLinia 2 (cu paranteze), și virgule',1234.50),(2,'O''Neil',NULL,NULL);
        INSERT INTO `leads` (`id`,`message`,`name`) VALUES (3,'x\\y','Trei'), (4, 0x414243, "ghilimele \"duble\"");
        INSERT INTO other_table (a) VALUES (-5.25);
        SQL;
        $parser = new SqlDumpParser;
        $parser->parse($sql);

        $rows = $parser->rows('leads');
        $this->assertCount(4, $rows);
        $this->assertSame(['id' => '1', 'name' => "Ana; 'test'", 'message' => "Linia 1\nLinia 2 (cu paranteze), și virgule", 'estimate_total' => '1234.50'], $rows[0]);
        $this->assertSame("O'Neil", $rows[1]['name']);
        $this->assertNull($rows[1]['message']);
        $this->assertNull($rows[1]['estimate_total']);
        $this->assertSame('x\\y', $rows[2]['message']);
        $this->assertSame('Trei', $rows[2]['name']);
        $this->assertSame('ABC', $rows[3]['message']);
        $this->assertSame('ghilimele "duble"', $rows[3]['name']);
        $this->assertSame('-5.25', $parser->rows('other_table')[0]['a']);
        $this->assertTrue($parser->hasTable('leads'));
        $this->assertSame([], $parser->rows('nu_exista'));
    }

    public function test_fixture_dump_is_readable_without_a_mysql_server(): void
    {
        $parser = SqlDumpParser::fromFile(dirname(__DIR__, 3).'/database/fixtures/import/crm_v031_sample.sql');
        $this->assertCount(10, $parser->rows('leads'));
        $this->assertCount(5, $parser->rows('offers'));
        $this->assertCount(8, $parser->rows('offer_items'));
        $this->assertCount(3, $parser->rows('lead_documents'));
    }

    public function test_decimal_amounts_become_minor_units_without_float_math(): void
    {
        $this->assertSame(2250000, CrmImporter::minor('22500.00'));
        $this->assertSame(1331250, CrmImporter::minor('13312.50'));
        $this->assertSame(2795161, CrmImporter::minor('27951.61'));
        $this->assertSame(100, CrmImporter::minor('1'));
        $this->assertSame(110, CrmImporter::minor('1.1'));
        $this->assertSame(-1999, CrmImporter::minor('-19.99'));
        $this->assertSame(0, CrmImporter::minor('0.00'));
        $this->assertNull(CrmImporter::minor(null));
        $this->assertNull(CrmImporter::minor(''));
    }
}
