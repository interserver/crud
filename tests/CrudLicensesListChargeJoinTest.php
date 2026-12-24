<?php

use MyCrud\Crud;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/** a Crud of crud_licenses_list's statement, built without the MyAdmin runtime (no constructor) */
class LicensesListChargeJoinTestCrud extends Crud
{
    /** @var string[] */
    public $logged = [];

    public function log($message, $line = '', $file = '', $level = 'info')
    {
        $this->logged[] = $level . ': ' . $message;
    }
}

/** the session the crud reads (App::session()->account_id) */
class LicensesListChargeJoinTestSession implements \MyAdmin\App\Contracts\SessionInterface
{
    public $account_id = 0;

    public function verify()
    {
        return true;
    }

    public function create($accountId, $ima, $browser = true, $expire = 0, $dir = false, $sessionid = false, $sudo = false)
    {
    }

    public function destroy($sessionid = false)
    {
        return true;
    }

    public function update_dla()
    {
    }

    public function appsession($location = 'default', $value = '##NOTHING##')
    {
        return '';
    }

    public function appnocache($location, $data)
    {
    }

    public function delappsession($location)
    {
    }

    public function appcache()
    {
        return [];
    }

    public function get_csrf($unique_form_name, $onetime = false)
    {
        return 'test-csrf';
    }

    public function verify_csrf($unique_form_name, $token_value)
    {
        return true;
    }
}

/**
 * the crud's db, backed by an in-memory SQLite database: the statements run for real.
 * 'explain format=traditional' names each table of the statement as mysql's table column
 * does (by its alias, when it has one: the subquery's table too), and 'show full columns from'
 * answers the mysql columns of the four tables, refusing any other name as mysql would
 * (1146). get_table_details() runs on a clone, so the log is static.
 */
class LicensesListChargeJoinTestDb
{
    /** @var string[] */
    public static $queries = [];
    /** @var \SQLite3 */
    public static $sqlite;
    /** @var array<string, array<int, array{0: string, 1: string, 2: string}>> table => [field, mysql type, key] */
    public const COLUMNS = [
        'licenses' => [
            ['license_id', 'int(10) unsigned', 'PRI'],
            ['license_uuid', 'binary(16)', 'UNI'],
            ['license_type', 'int(11)', 'MUL'],
            ['license_custid', 'int(11)', 'MUL'],
            ['license_invoice', 'int(11)', 'MUL'],
            ['license_status', 'varchar(20)', ''],
            ['license_ip', 'varchar(255)', ''],
            ['license_hostname', 'varchar(255)', ''],
        ],
        'repeat_invoices' => [
            ['repeat_invoices_id', 'int(10) unsigned', 'PRI'],
            ['repeat_invoices_module', 'varchar(64)', ''],
            ['repeat_invoices_custid', 'int(11)', 'MUL'],
            ['repeat_invoices_cost', 'decimal(10,2)', ''],
            ['repeat_invoices_currency', 'char(3)', ''],
        ],
        'invoices' => [
            ['invoices_id', 'int(10) unsigned', 'PRI'],
            ['invoices_type', 'int(11)', ''],
            ['invoices_extra', 'int(11)', 'MUL'],
            ['invoices_module', 'varchar(64)', ''],
            ['invoices_custid', 'int(11)', 'MUL'],
            ['invoices_date', 'datetime', ''],
            ['invoices_paid', 'int(1)', ''],
        ],
        'services' => [
            ['services_id', 'int(10) unsigned', 'PRI'],
            ['services_name', 'varchar(255)', ''],
        ],
    ];

    public $Record = [];
    private $pending = [];

    public function real_escape($value)
    {
        return addslashes((string) $value);
    }

    public function query($query, $line = '', $file = '')
    {
        self::$queries[] = $query;
        $this->pending = [];
        if (preg_match('/^explain format=traditional (.*)$/s', $query, $m)) {
            preg_match_all('/\b(?:from|join)\s+([a-z_]+)(?:\s+(?!on\b|where\b|left\b|inner\b|join\b|group\b|order\b|limit\b)([a-z_]+))?/i', $m[1], $tables, PREG_SET_ORDER);
            foreach ($tables as $t) {
                $this->pending[] = ['id' => 1, 'select_type' => 'SIMPLE', 'table' => $t[2] ?? $t[1]];
            }
            return true;
        }
        if (preg_match('/^show full columns from (\S+)$/', $query, $m)) {
            if (!isset(self::COLUMNS[$m[1]])) {
                throw new \RuntimeException("Table 'my.{$m[1]}' doesn't exist");
            }
            foreach (self::COLUMNS[$m[1]] as [$field, $type, $key]) {
                $this->pending[] = ['Field' => $field, 'Type' => $type, 'Null' => 'YES', 'Key' => $key, 'Default' => null, 'Extra' => '', 'Comment' => ''];
            }
            return true;
        }
        $result = self::$sqlite->query($query);
        while (($row = $result->fetchArray(SQLITE3_ASSOC)) !== false) {
            $this->pending[] = $row;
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

    public function f($field)
    {
        return $this->Record[$field] ?? array_values($this->Record)[$field] ?? 0;
    }

    public function num_rows()
    {
        return count($this->pending);
    }
}

/**
 * crud_licenses_list (the "Licenses List" page clients and admins open) joined each license to
 * an invoice by `invoices_extra=license_invoice and invoices_id=(select max(invoices_id) from
 * invoices where invoices_type=1 and invoices_extra=license_invoice)`: no module, no account.
 * a license without a repeat invoice (license_invoice 0, the column default) so took the paid
 * flag and date of the newest one-off charge of anyone, and a license naming another module's
 * or another account's repeat invoice took that invoice's.
 *
 * the paid flag and date now come only from the license's own latest charge: the newest charge
 * invoice (type 1) raised by its own licenses repeat invoice (the repeat_invoices row the cost
 * comes from), of the licenses module and of the license's account, every check inside the
 * max() subquery. these are the checks of core's native licenses list
 * (\MyAdmin\Api\ServiceListHandler::STATEMENTS['licenses']); the subquery takes no alias:
 * get_tables_from_query() reads the columns of every table explain names, and an alias is no
 * table.
 *
 * the statement is read from the page's own source and run through the crud as init() runs a
 * query (parse_query(), get_tables_from_query(), parse_tables(), the page's limit role, the list
 * and count queries with their tenant terms), against SQLite. the main cases also run through the
 * removed statement, to show the leak.
 *
 * accounts: 1008 is the caller, 1001 another account.
 *
 * core's helpers are global stubs, so every test runs in its own process.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
#[RequiresPhpExtension('sqlite3')]
class CrudLicensesListChargeJoinTest extends TestCase
{
    private const OWN = 1008;
    private const OTHER = 1001;

    /** the statement before the fix, as the page built it for the licenses module */
    private const LEGACY = "select license_id, license_hostname, license_ip, services_name, CONCAT(repeat_invoices_currency, ' ', repeat_invoices_cost) as cost, license_status, invoices_paid, invoices_date, bin_to_uuid(licenses.license_uuid) as service_uuid from licenses left join repeat_invoices on repeat_invoices_id=license_invoice and repeat_invoices_module='licenses' left join invoices on invoices_extra=license_invoice and invoices_id=(select max(invoices_id) from invoices where invoices_type=1 and  invoices_extra=license_invoice) left join services on services_id=license_type";

    private static function packageDir(): string
    {
        return dirname(__DIR__);
    }

    /**
     * the first argument of the page's Crud::init(), as the page builds it: the double quoted
     * string read from the source and evaluated with the licenses module's settings
     */
    private static function statement(): string
    {
        $tokens = \PhpToken::tokenize((string) file_get_contents(self::packageDir() . '/src/crud/crud_licenses_list.php'));
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]->text === 'Crud' && ($tokens[$i + 1]->text ?? '') === '::' && ($tokens[$i + 2]->text ?? '') === 'init' && ($tokens[$i + 3]->text ?? '') === '(') {
                $literal = '';
                $j = $i + 4;
                if ($tokens[$j]->text !== '"') {
                    break;
                }
                do {
                    $literal .= $tokens[$j]->text;
                    $j++;
                } while ($j < $count && $tokens[$j]->text !== '"');
                $literal .= '"';
                $module = 'licenses';
                $settings = ['PREFIX' => 'license', 'TABLE' => 'licenses', 'TITLE' => 'Licenses'];
                return eval('return ' . $literal . ';');
            }
        }
        throw new \RuntimeException('no Crud::init("...") in crud_licenses_list.php');
    }

    private static function boot(bool $admin, int $custid): void
    {
        if (!function_exists('has_acl')) {
            eval('function has_acl($acl) { return $GLOBALS["_test_has_acl"] ?? true; }');
        }
        if (!function_exists('function_requirements')) {
            eval('function function_requirements($function) { return true; }');
        }
        if (!defined('MYSQL_ASSOC')) {
            define('MYSQL_ASSOC', 1);
        }
        if (!defined('MYSQL_NUM')) {
            define('MYSQL_NUM', 2);
        }
        $tf = new class () {
            public $ima = 'client';

            public function function_requirements($function)
            {
                return true;
            }
        };
        $tf->ima = $admin ? 'admin' : 'client';
        $session = new LicensesListChargeJoinTestSession();
        $session->account_id = $custid;
        $_REQUEST = ['choice' => 'none.crud_licenses_list'];
        \MyAdmin\App::setContainer(
            \MyAdmin\App\Testing\TestContainerBuilder::make()
                ->withTf($tf)
                ->withSession($session)
                ->withVariables(new \MyAdmin\Variables())
                ->build()
        );
        self::seed();
    }

    private static function seed(): void
    {
        LicensesListChargeJoinTestDb::$queries = [];
        $db = new \SQLite3(':memory:');
        $db->enableExceptions(true);
        $db->createFunction('bin_to_uuid', static function ($bin) {
            return $bin === null ? null : 'uuid-' . $bin;
        }, 1);
        $db->createFunction('concat', static function (...$parts) {
            return in_array(null, $parts, true) ? null : implode('', $parts);
        });
        $db->exec('create table licenses (license_id integer primary key, license_uuid text, license_type integer, license_custid integer, license_invoice integer, license_status text, license_ip text, license_hostname text)');
        $db->exec('create table repeat_invoices (repeat_invoices_id integer primary key, repeat_invoices_module text, repeat_invoices_custid integer, repeat_invoices_cost text, repeat_invoices_currency text)');
        $db->exec('create table invoices (invoices_id integer primary key, invoices_type integer, invoices_extra integer, invoices_module text, invoices_custid integer, invoices_date text, invoices_paid integer)');
        $db->exec('create table services (services_id integer primary key, services_name text)');
        $db->exec("insert into services values (5000, 'cPanel')");
        $own = self::OWN;
        $other = self::OTHER;
        foreach ([
            // the caller's licenses repeat invoices, another module's, and the other account's
            [12401, 'licenses', $own, '10.00'],
            [12402, 'vps', $own, '20.00'],
            [12403, 'licenses', $other, '30.00'],
            [12404, 'licenses', $other, '40.00'],
            [12405, 'licenses', $own, '50.00'],
            [12406, 'licenses', $own, '60.00'],
            [12407, 'licenses', $own, '70.00'],
        ] as [$id, $module, $custid, $cost]) {
            $db->exec("insert into repeat_invoices values ($id, '$module', $custid, '$cost', 'USD')");
        }
        foreach ([
            [12501, $own, 12401, 'active'],    // its own repeat invoice, with newer invoices of others on the same extra
            [12502, $own, 0, 'active'],        // no repeat invoice
            [12503, $own, 12402, 'active'],    // names another module's repeat invoice
            [12504, $other, 12403, 'active'],  // the other account's license
            [12505, $own, 12404, 'active'],    // names the other account's repeat invoice
            [12506, $own, 12405, 'pending'],   // a second license of the caller's, with a newer charge
            [12507, $own, 12406, 'active'],    // its own repeat invoice, which has raised no charge yet
            [12508, $own, 12407, 'active'],    // its own repeat invoice, whose newest invoice is another account's
        ] as [$id, $custid, $invoice, $status]) {
            $db->exec("insert into licenses values ($id, 'u$id', 5000, $custid, $invoice, '$status', '10.0.0." . ($id - 12500) . "', 'lic$id.example')");
        }
        foreach ([
            // id, type, extra, module, custid, date, paid
            [12601, 1, 12401, 'licenses', $own, '2026-10-01 10:00:00', 1],   // 12501's own charge
            [12600, 1, 12401, 'licenses', $own, '2026-09-01 10:00:00', 0],   // 12501's older own charge
            [12602, 1, 12401, 'licenses', $other, '2026-12-01 10:00:00', 0], // another account's, newer, same extra
            [12603, 1, 12401, 'vps', $own, '2026-11-15 10:00:00', 0],        // another module's, newer, same extra
            [12604, 2, 12401, 'licenses', $own, '2026-11-20 10:00:00', 1],   // a payment, not a charge
            [12605, 1, 0, 'licenses', $own, '2026-11-01 10:00:00', 1],       // the caller's one-off licenses charge
            [12613, 1, 0, 'licenses', $other, '2026-12-10 10:00:00', 0],     // another account's one-off, newest
            [12607, 1, 12402, 'licenses', $own, '2026-11-10 10:00:00', 1],   // a licenses charge on a vps repeat invoice
            [12608, 1, 12402, 'vps', $own, '2026-11-12 10:00:00', 1],        // that vps repeat invoice's real charge
            [12609, 1, 12403, 'licenses', $other, '2026-10-05 10:00:00', 1], // 12504's own charge
            [12610, 1, 12404, 'licenses', $other, '2026-10-06 10:00:00', 1], // the charge 12505's repeat invoice raised, for 1001
            [12612, 1, 12405, 'licenses', $own, '2026-11-25 10:00:00', 0],   // 12506's own charge
            [12615, 1, 12407, 'licenses', $own, '2026-11-05 10:00:00', 1],   // 12508's own charge
            [12616, 1, 12407, 'licenses', $other, '2026-11-06 10:00:00', 0], // 1001's invoice of the same extra, newer
        ] as [$id, $type, $extra, $module, $custid, $date, $paid]) {
            $db->exec("insert into invoices values ($id, $type, $extra, '$module', $custid, '$date', $paid)");
        }
        LicensesListChargeJoinTestDb::$sqlite = $db;
    }

    /** the crud as init() sets up a query crud, then the page's limit role and order */
    private static function crud(string $query): LicensesListChargeJoinTestCrud
    {
        $rc = new ReflectionClass(LicensesListChargeJoinTestCrud::class);
        /** @var LicensesListChargeJoinTestCrud $crud */
        $crud = $rc->newInstanceWithoutConstructor();
        $crud->db = new LicensesListChargeJoinTestDb();
        $crud->apply_request_data();
        $crud->all_fields = false;
        $crud->query = $query;
        $crud->type = 'query';
        $crud->parse_query();
        $crud->get_tables_from_query();
        $crud->parse_tables();
        $crud->set_limit_custid_role('list_all');
        $crud->set_order('license_status', 'asc');
        return $crud;
    }

    /**
     * the list the crud runs, license id => [invoices_paid, invoices_date, cost], and its count
     *
     * @return array{0: array<int, array{0: mixed, 1: mixed, 2: mixed}>, 1: int}
     */
    private static function listed(string $query): array
    {
        $crud = self::crud($query);
        $crud->run_list_query();
        $rows = [];
        while ($crud->db->next_record(MYSQL_ASSOC)) {
            $rows[(int) $crud->db->Record['license_id']] = [$crud->db->Record['invoices_paid'], $crud->db->Record['invoices_date'], $crud->db->Record['cost']];
        }
        ksort($rows);
        $count = (int) $crud->get_count();
        TestCase::assertSame([], $crud->logged, 'the crud reads the statement without a warning');
        return [$rows, $count];
    }

    public function testTheStatementIsTheNativeListsJoinOnThePagesColumns(): void
    {
        $this->assertSame(
            "select license_id, license_hostname, license_ip, services_name, CONCAT(repeat_invoices_currency, ' ', repeat_invoices_cost) as cost, license_status, invoices_paid, invoices_date, bin_to_uuid(licenses.license_uuid) as service_uuid from licenses"
            . " left join repeat_invoices on repeat_invoices_id=license_invoice and repeat_invoices_module='licenses'"
            . " left join invoices on invoices.invoices_id=(select max(invoices_id) from invoices where invoices_type=1 and invoices_extra=repeat_invoices.repeat_invoices_id and invoices_module='licenses' and invoices_custid=licenses.license_custid)"
            . " left join services on services_id=license_type",
            self::statement()
        );
    }

    public function testTheCrudReadsTheStatementsColumnsAndTables(): void
    {
        self::boot(true, self::OWN);
        $crud = self::crud(self::statement());
        $this->assertSame(['licenses', 'repeat_invoices', 'invoices', 'services'], array_keys($crud->tables));
        $this->assertSame('license_id', $crud->primary_key);
        $this->assertSame(['license_id', 'license_hostname', 'license_ip', 'services_name', 'cost', 'license_status', 'invoices_paid', 'invoices_date', 'service_uuid'], array_keys($crud->query_fields));
        $this->assertSame([], $crud->logged);
    }

    public function testAnAdminSeesEachLicensesOwnLatestCharge(): void
    {
        self::boot(true, self::OWN);
        [$rows, $count] = self::listed(self::statement());
        $this->assertSame([
            12501 => [1, '2026-10-01 10:00:00', 'USD 10.00'],   // not 1001's newer one, not the vps one, not the payment, not its older one
            12502 => [null, null, null],                        // no repeat invoice: nobody's one-off charge
            12503 => [null, null, null],                        // another module's repeat invoice: none of its charges (no cost, as before)
            12504 => [1, '2026-10-05 10:00:00', 'USD 30.00'],   // 1001's license, 1001's own charge
            12505 => [null, null, 'USD 40.00'],                 // 1001's repeat invoice: not its charge, the cost as before
            12506 => [0, '2026-11-25 10:00:00', 'USD 50.00'],   // its own, not 12501's
            12507 => [null, null, 'USD 60.00'],                 // no charge yet: listed, with no paid flag and no date
            12508 => [1, '2026-11-05 10:00:00', 'USD 70.00'],   // its own, not 1001's newer one
        ], $rows);
        $this->assertSame(8, $count);
    }

    public function testTheRemovedStatementShowedAnAdminOtherAccountsAndModulesCharges(): void
    {
        self::boot(true, self::OWN);
        [$rows] = self::listed(self::LEGACY);
        $this->assertSame([0, '2026-11-15 10:00:00'], array_slice($rows[12501], 0, 2), '12501 took the vps invoice of its extra (the highest id)');
        $this->assertSame([0, '2026-12-10 10:00:00'], array_slice($rows[12502], 0, 2), "12502 took 1001's newest one-off charge");
        $this->assertSame([1, '2026-11-12 10:00:00'], array_slice($rows[12503], 0, 2), "12503 took the vps repeat invoice's charge");
        $this->assertSame([1, '2026-10-06 10:00:00'], array_slice($rows[12505], 0, 2), "12505 took the charge 1001's repeat invoice raised for 1001");
        $this->assertSame([0, '2026-11-06 10:00:00'], array_slice($rows[12508], 0, 2), "12508 took 1001's newer invoice of its extra");
    }

    /**
     * a client's list carries the crud's tenant terms: one per account column of the statement's
     * tables, so the joined repeat invoice and invoice must be the client's too. a license with
     * no charge of its own (null invoices_custid) is not listed for a client, before the fix as
     * after it; that is the crud's tenant limit, not this join
     */
    public function testAClientSeesOnlyTheirLicensesWithTheirOwnCharges(): void
    {
        self::boot(false, self::OWN);
        [$rows, $count] = self::listed(self::statement());
        $this->assertSame([
            12501 => [1, '2026-10-01 10:00:00', 'USD 10.00'],
            12506 => [0, '2026-11-25 10:00:00', 'USD 50.00'],
            12508 => [1, '2026-11-05 10:00:00', 'USD 70.00'],
        ], $rows);
        $this->assertSame(3, $count);
        $list = '';
        foreach (LicensesListChargeJoinTestDb::$queries as $query) {
            if (strpos($query, 'select license_id,') === 0) {
                $list = $query;
            }
        }
        $this->assertStringEndsWith(' where license_custid=1008 and repeat_invoices_custid=1008 and invoices_custid=1008 order by license_status asc limit 0, 100', $list);
    }

    /**
     * under the removed statement a client's own license whose newest invoice of its extra was
     * another account's vanished from the list (the tenant term dropped the row), and one whose
     * newest was another module's showed that invoice
     */
    public function testTheRemovedStatementHidOrMisstatedTheClientsOwnLicenses(): void
    {
        self::boot(false, self::OWN);
        [$rows] = self::listed(self::LEGACY);
        $this->assertSame([12501, 12506], array_keys($rows), '12508 is missing');
        $this->assertSame([0, '2026-11-15 10:00:00'], array_slice($rows[12501], 0, 2), "12501 showed the vps invoice of its extra");
    }

    public function testAnotherAccountSeesOnlyItsOwn(): void
    {
        self::boot(false, self::OTHER);
        [$rows, $count] = self::listed(self::statement());
        $this->assertSame([12504 => [1, '2026-10-05 10:00:00', 'USD 30.00']], $rows);
        $this->assertSame(1, $count);
    }
}
