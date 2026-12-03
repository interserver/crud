<?php

use MyCrud\Crud;
use PHPUnit\Framework\TestCase;

if (!defined('MYSQL_ASSOC')) {
    define('MYSQL_ASSOC', 1);
}

/**
 * answers like a mysql server: a bare explain gets the server's explain_format (TREE on the
 * mysql 9.x powerdns server: one EXPLAIN text column, no table column), explain
 * format=traditional gets the table rows, 'show full columns from <t>' gets one column
 */
class ExplainFormatTestDb
{
    /** @var string[] */
    public static $queries = [];
    /** @var array[] the traditional rows */
    public static $traditional = [];
    public $Record = [];
    private $pending = [];

    public function query($query, $line = '', $file = '')
    {
        self::$queries[] = $query;
        if (preg_match('/^explain format=traditional /i', $query)) {
            $this->pending = self::$traditional;
        } elseif (preg_match('/^explain /i', $query)) {
            $this->pending = [['EXPLAIN' => "-> Table scan on domains  (cost=8370 rows=82657)\n"]];
        } elseif (preg_match('/^show full columns from (\w+)$/', $query, $m)) {
            $this->pending = [['Field' => $m[1] . '_id', 'Type' => 'int(11)', 'Key' => 'PRI', 'Comment' => '']];
        } else {
            throw new \RuntimeException('unexpected query: ' . $query);
        }
        return true;
    }

    public function next_record($type = null)
    {
        if (count($this->pending) == 0) {
            return false;
        }
        $this->Record = array_shift($this->pending);
        return true;
    }

    public function num_rows()
    {
        return count($this->pending);
    }
}

/**
 * get_tables_from_query() read the table column of a bare explain; on a server whose
 * explain_format is TREE (the powerdns server, mysql 9.7) there is none, so /dns_manager ran
 * "show full columns from " (1064) after five undefined-key warnings
 */
class CrudExplainFormatTest extends TestCase
{
    private function crud(): Crud
    {
        $rc = new ReflectionClass(Crud::class);
        /** @var Crud $crud */
        $crud = $rc->newInstanceWithoutConstructor();
        $crud->db = new ExplainFormatTestDb();
        ExplainFormatTestDb::$queries = [];
        return $crud;
    }

    public function testTablesComeFromATraditionalExplain(): void
    {
        ExplainFormatTestDb::$traditional = [['table' => 'domains'], ['table' => 'records']];
        $crud = $this->crud();
        $crud->get_tables_from_query("select domains.id from domains left join records on domains.id=records.domain_id");
        $this->assertSame('explain format=traditional select domains.id from domains left join records on domains.id=records.domain_id', ExplainFormatTestDb::$queries[0]);
        $this->assertSame('domains', $crud->table);
        $this->assertSame(['domains', 'records'], array_keys($crud->tables));
        $this->assertSame(['show full columns from domains', 'show full columns from records'], array_slice(ExplainFormatTestDb::$queries, 1));
    }

    public function testARowWithNoTableIsSkipped(): void
    {
        ExplainFormatTestDb::$traditional = [['table' => null], ['table' => 'domains']];
        $crud = $this->crud();
        $crud->get_tables_from_query('select 1 union select id from domains');
        $this->assertSame('domains', $crud->table);
        $this->assertSame(['domains'], array_keys($crud->tables));
        $this->assertNotContains('show full columns from ', ExplainFormatTestDb::$queries);
    }
}
