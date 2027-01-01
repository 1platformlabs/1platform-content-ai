<?php

namespace ContAI\Tests\Unit\Database;

use ContaiAddFailedStatusToKeywordsTable;
use ContaiDatabase;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

require_once __DIR__ . '/../../../includes/database/migrations/AddFailedStatusToKeywordsTable.php';

class AddFailedStatusToKeywordsTableTest extends TestCase
{
    public function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function migration($db): ContaiAddFailedStatusToKeywordsTable
    {
        $reflection = new ReflectionClass(ContaiAddFailedStatusToKeywordsTable::class);
        $migration = $reflection->newInstanceWithoutConstructor();
        $property = $reflection->getProperty('db');
        $property->setAccessible(true);
        $property->setValue($migration, $db);
        return $migration;
    }

    public function test_it_widens_the_column_before_repairing_the_blank_rows(): void
    {
        $queries = [];
        $db = Mockery::mock(ContaiDatabase::class);
        $db->shouldReceive('tableExists')->andReturn(true);
        $db->shouldReceive('getTableName')->andReturn('wp_contai_keywords');
        $db->shouldReceive('query')->twice()->andReturnUsing(function ($sql) use (&$queries) {
            $queries[] = $sql;
            return true;
        });

        $this->assertTrue($this->migration($db)->up());
        $this->assertStringContainsString("'done', 'failed')", $queries[0]);
        $this->assertSame("UPDATE wp_contai_keywords SET status = 'failed' WHERE status = ''", $queries[1]);
    }

    public function test_rows_are_left_alone_when_the_column_cannot_be_changed(): void
    {
        $db = Mockery::mock(ContaiDatabase::class);
        $db->shouldReceive('tableExists')->andReturn(true);
        $db->shouldReceive('getTableName')->andReturn('wp_contai_keywords');
        $db->shouldReceive('query')->once()->andReturn(false);

        $this->assertFalse($this->migration($db)->up());
    }

    public function test_it_fails_without_the_table_and_never_narrows_it_back(): void
    {
        $db = Mockery::mock(ContaiDatabase::class);
        $db->shouldReceive('tableExists')->andReturn(false);
        $db->shouldNotReceive('query');

        $this->assertFalse($this->migration($db)->up());
        $this->assertTrue($this->migration($db)->down());
        $this->assertSame('contai_keywords', $this->migration($db)->getTableName());
    }
}
