<?php

use MyCrud\Crud;
use PHPUnit\Framework\TestCase;

/**
 * A Crud built without the MyAdmin runtime (no constructor, no database) for the
 * account_ref link tests.
 */
class AccountRefLinksTestCrud extends Crud
{
    public function log($message, $line = '', $file = '', $level = 'info')
    {
    }
}

class AccountRefLinksTestDb
{
    public $Record = [];

    public function real_escape($value)
    {
        return addslashes((string) $value);
    }
}

/**
 * the links into edit_customer a crud list builds per row (the account_lid "Edit Customer"
 * link of default_filters(), same_domain_accounts' row button) name the customer by core's
 * account_ref() (the account uuid), carried in the hidden Crud::ACCOUNT_REF_FIELD: once core's
 * ALLOW_LINKING_BY_ID is off edit_customer refuses customer=<account_id>, and crud's %uuid%
 * token names the parameter uuid=/id= (edit_customer reads id= as an invoice id). a core
 * without account_ref() keeps the plain account id. and the domains list's screenshot links
 * the domain by the row's identifier fragment (uuid=<uuid>), as its View button does.
 *
 * core's helpers are global stubs, so every test runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CrudAccountRefLinksTest extends TestCase
{
    private const UUID = '0196bd0a-5b4c-7e2a-91d3-f1a4c7b90e55';
    private const DOMAIN_UUID = '0196bd0a-1111-7222-8333-444455556666';

    private static function packageDir(): string
    {
        return dirname(__DIR__);
    }

    /** core's account_ref(): the uuid for account 1234 (or the uuid the row passes), the id for anything else */
    private static function defineAccountRef(): void
    {
        if (!function_exists('account_ref')) {
            eval('function account_ref($id, $uuid = null) { $GLOBALS["_test_account_refs"][] = [$id, $uuid]; if (is_string($uuid) && strlen($uuid) === 36) { return $uuid; } return (int) $id === 1234 ? "'.self::UUID.'" : (string) $id; }');
        }
    }

    private static function boot(): void
    {
        if (!function_exists('has_acl')) {
            eval('function has_acl($acl) { return true; }');
        }
        if (!function_exists('function_requirements')) {
            eval('function function_requirements($function) { return true; }');
        }
        // core's include/sanitizers.php htmlspecial(), which decorate_field() calls
        if (!function_exists('htmlspecial')) {
            eval('function htmlspecial($text) { return is_null($text) ? $text : htmlspecialchars($text, ENT_COMPAT | ENT_HTML5 | ENT_SUBSTITUTE, "UTF-8"); }');
        }
        if (!defined('MYSQL_ASSOC')) {
            define('MYSQL_ASSOC', 1);
        }
        $tf = new class () {
            public $ima = 'admin';

            public function function_requirements($function)
            {
                return true;
            }

            /** tf::link(): the pretty '<function>?...' form, as core's does with seo links on */
            public function link($page, $query = '')
            {
                return preg_replace('/^choice=none\\.([a-z_]+)&?/', '$1?', $query);
            }
        };
        \MyAdmin\App::setContainer(\MyAdmin\App\Testing\TestContainerBuilder::make()->withTf($tf)->build());
    }

    private static function crud(): AccountRefLinksTestCrud
    {
        $rc = new ReflectionClass(AccountRefLinksTestCrud::class);
        /** @var AccountRefLinksTestCrud $crud */
        $crud = $rc->newInstanceWithoutConstructor();
        $crud->db = new AccountRefLinksTestDb();
        $crud->type = 'table';
        $crud->fields = ['account_id', 'account_lid', 'account_status'];
        $crud->query_fields = ['account_id' => 'account_id', 'account_lid' => 'account_lid', 'account_status' => 'account_status'];
        $crud->primary_key = 'account_id';
        return $crud;
    }

    /** @return array the record the list hands its links for this db row */
    private static function record(Crud $crud, array $row): array
    {
        $crud->db->Record = $row;
        return $crud->get_record();
    }

    public function testTheAccountLidLinkNamesTheCustomerByTheAccountUuid(): void
    {
        self::defineAccountRef();
        self::boot();
        $crud = self::crud();
        $crud->default_filters(['account_lid']);
        $this->assertStringContainsString('href="edit_customer?customer=%account_ref%"', $crud->filters['account_lid'][0]['value']);
        $this->assertTrue($crud->is_hidden_field(Crud::ACCOUNT_REF_FIELD), 'the reference is no column of its own');

        $record = self::record($crud, ['account_id' => 1234, 'account_lid' => 'owner@example.com', 'account_status' => 'active']);
        $this->assertSame(self::UUID, $record[Crud::ACCOUNT_REF_FIELD]);
        $this->assertStringContainsString('<a href="edit_customer?customer=' . self::UUID . '"', $crud->decorate_field('account_lid', $record));
        $this->assertSame('777', self::record($crud, ['account_id' => 777, 'account_lid' => 'x@example.com', 'account_status' => 'active'])[Crud::ACCOUNT_REF_FIELD], 'an account with no uuid keeps its id');
    }

    /** a row that selected the account's uuid hands it to account_ref(), which then needs no lookup */
    public function testARowsOwnAccountUuidIsPassedOn(): void
    {
        self::defineAccountRef();
        self::boot();
        $crud = self::crud();
        $crud->default_filters(['account_lid']);
        $record = self::record($crud, ['account_id' => 55, 'account_lid' => 'x@example.com', 'account_uuid' => self::DOMAIN_UUID]);
        $this->assertSame(self::DOMAIN_UUID, $record[Crud::ACCOUNT_REF_FIELD]);
        $this->assertSame([[55, self::DOMAIN_UUID]], $GLOBALS['_test_account_refs']);
    }

    public function testACoreWithoutAccountRefKeepsTheAccountId(): void
    {
        self::boot();
        $this->assertFalse(function_exists('account_ref'));
        $crud = self::crud();
        $crud->default_filters(['account_lid']);
        $record = self::record($crud, ['account_id' => 1234, 'account_lid' => 'owner@example.com']);
        $this->assertSame('1234', $record[Crud::ACCOUNT_REF_FIELD]);
        $this->assertStringContainsString('<a href="edit_customer?customer=1234"', $crud->decorate_field('account_lid', $record));
    }

    /** a list with no account link keeps exactly the row payload it had */
    public function testAListWithoutAnAccountLinkGetsNoReference(): void
    {
        self::defineAccountRef();
        self::boot();
        $crud = self::crud();
        $record = self::record($crud, ['account_id' => 1234, 'account_lid' => 'owner@example.com']);
        $this->assertArrayNotHasKey(Crud::ACCOUNT_REF_FIELD, $record);
        $this->assertArrayNotHasKey('_test_account_refs', $GLOBALS);
    }

    public function testAnAccountRefRowButtonAppendsTheRowsReference(): void
    {
        self::defineAccountRef();
        self::boot();
        $crud = self::crud();
        $crud->add_row_button('none.edit_customer&customer=%account_ref%', 'Edit Customer', 'primary', 'user');
        $this->assertStringContainsString("onclick=\"window.location='edit_customer?customer='+get_crud_row_account_ref(this);\"", end($crud->buttons));
        $this->assertTrue($crud->is_hidden_field(Crud::ACCOUNT_REF_FIELD));
        $this->assertSame(self::UUID, self::record($crud, ['account_id' => 1234, 'account_lid' => 'owner@example.com'])[Crud::ACCOUNT_REF_FIELD]);
        // the other tokens are unchanged
        $crud->add_row_button('none.view_vps&%uuid%', 'View');
        $this->assertStringContainsString("window.location='view_vps?'+get_crud_row_uuid(this);", end($crud->buttons));
    }

    public function testSameDomainAccountsOpensTheCustomerByTheAccountRef(): void
    {
        $source = (string) file_get_contents(self::packageDir() . '/src/crud/same_domain_accounts.php');
        $this->assertStringContainsString("->add_row_button('none.edit_customer&customer=%account_ref%', _('Edit Customer'), 'primary', 'user')", $source);
        $this->assertStringNotContainsString('customer=%id%', $source);
    }

    /** crud.js's get_crud_row_account_ref(): the row's reference, else its account_id, else its primary key, url encoded */
    public function testTheRowButtonScriptReadsTheReference(): void
    {
        $node = trim((string) shell_exec('command -v node 2>/dev/null'));
        if ($node === '') {
            $this->markTestSkipped('node is not installed');
        }
        $harness = <<<'JS'
const fs = require('fs'), vm = require('vm');
const input = JSON.parse(fs.readFileSync(0, 'utf8'));
const chain = new Proxy(function () {}, { get: () => chain, apply: () => chain });
const sandbox = { jQuery: chain, $: chain, console: { log() {} }, document: { getElementById: () => null, location: { pathname: '/' } } };
vm.createContext(sandbox);
vm.runInContext(fs.readFileSync(input.file, 'utf8'), sandbox);
sandbox.crud_rows = input.rows;
sandbox.crud_primary_key = 'id';
const out = input.rows.map((row, idx) => { sandbox.get_crud_row_idx = () => idx; return sandbox.get_crud_row_account_ref({}); });
sandbox.get_crud_row_idx = () => 99;
out.push(sandbox.get_crud_row_account_ref({}));
process.stdout.write(JSON.stringify(out));
JS;
        $rows = [
            ['account_id' => 1234, 'account_ref' => self::UUID, 'id' => 1],
            ['account_id' => 777, 'account_ref' => '', 'id' => 2],
            ['id' => 'a b'],
        ];
        $proc = proc_open([$node, '-e', $harness], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($proc);
        fwrite($pipes[0], (string) json_encode(['file' => self::packageDir() . '/public_html/js/crud.js', 'rows' => $rows]));
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($proc), $stderr);
        $this->assertSame([self::UUID, '777', 'a%20b', ''], json_decode((string) $stdout, true));
    }

    /** @return array<string, array{0:array<string,mixed>, 1:string}> */
    public static function screenshotRows(): array
    {
        $row = ['screenshot' => 5, 'domain_id' => 5, 'domain_hostname' => 'example.com'];
        return [
            'uuid' => [$row + [Crud::SERVICE_PARAM_FIELD => 'uuid=' . self::DOMAIN_UUID], 'view_domain?uuid=' . self::DOMAIN_UUID],
            'no usable uuid' => [$row + [Crud::SERVICE_PARAM_FIELD => 'id=5'], 'view_domain?id=5'],
            'no fragment' => [$row, 'view_domain?id=5'],
            'not a fragment' => [$row + [Crud::SERVICE_PARAM_FIELD => 'uuid=x"><b>'], 'view_domain?id=5'],
        ];
    }

    /**
     * @dataProvider screenshotRows
     */
    public function testTheDomainsListScreenshotLinksTheDomainAsItsViewButtonDoes(array $row, string $href): void
    {
        self::boot();
        require_once self::packageDir() . '/src/crud/crud_domains_list.php';
        $GLOBALS['modules'] = ['domains' => ['TABLE' => 'domains', 'PREFIX' => 'domain', 'TITLE' => 'Domains', 'TITLE_FIELD' => 'domain_hostname']];
        $this->assertSame('<a href="' . $href . '"><img src="https://shot.sh?w=300&amp;h=100&amp;img=example.com"></a>', crud_domains_list_screenshot('screenshot', '5', $row));
    }
}
