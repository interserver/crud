<?php

use MyCrud\DnsRecordCrud;
use PHPUnit\Framework\TestCase;

// the powerdns plugin functions the edit is written through, recording their calls
// (the real ones and their tests are in detain/myadmin-powerdns)
if (!function_exists('function_requirements')) {
    function function_requirements($function)
    {
    }
}
if (!function_exists('update_dns_record')) {
    function update_dns_record($domain_id, $record_id, $name, $content, $type, $ttl, $prio, &$error = '')
    {
        DnsRecordEditTestPlugin::$calls[] = ['update_dns_record', $domain_id, $record_id, $name, $content, $type, $ttl, $prio];
        $error = DnsRecordEditTestPlugin::$updateError;
        return DnsRecordEditTestPlugin::$updateError === '';
    }
}
if (!function_exists('set_dns_record_disabled')) {
    function set_dns_record_disabled($domain_id, $record_id, $disabled, &$error = '', $admin = null)
    {
        DnsRecordEditTestPlugin::$calls[] = ['set_dns_record_disabled', $domain_id, $record_id, $disabled, $admin];
        $error = DnsRecordEditTestPlugin::$disabledError;
        return DnsRecordEditTestPlugin::$disabledError === '';
    }
}

class DnsRecordEditTestPlugin
{
    /** @var array[] */
    public static $calls = [];
    public static $updateError = '';
    public static $disabledError = '';
}

class DnsRecordEditTestCrud extends DnsRecordCrud
{
    public $logged = [];
    public $csrfOk = true;

    public function log($message, $line = '', $file = '', $level = 'info')
    {
        $this->logged[] = $message;
    }

    protected function verify_write_csrf()
    {
        return $this->csrfOk;
    }
}

/** init() with the steps that need the MyAdmin app recorded instead of run */
class DnsRecordInitProbeCrud extends DnsRecordCrud
{
    public $ran = [];

    public function __construct()
    {
    }

    public function apply_module_info($module = 'default')
    {
        $this->ran[] = 'apply_module_info';
    }

    public function set_title($title = false)
    {
        $this->ran[] = 'set_title';
        return $this;
    }

    public function apply_request_data()
    {
        $this->ran[] = 'apply_request_data';
    }

    public function parse_tables()
    {
        $this->ran[] = 'parse_tables';
    }

    public function default_filters($fields = false)
    {
        $this->ran[] = 'default_filters';
    }
}

class DnsRecordEditTestDb
{
    public $queries = [];

    public function real_escape($value)
    {
        return addslashes((string) $value);
    }

    public function query($query, $line = '', $file = '')
    {
        $this->queries[] = $query;
        return true;
    }
}

/**
 * crud_dns_editor's admin edit used to be the generic column update: any name, type,
 * content, ttl, prio, domain_id, ordername or auth an admin typed went into records
 * unchecked (the only unvalidated dns write). DnsRecordCrud writes it through the
 * powerdns plugin instead and runs no sql of its own.
 */
class CrudDnsRecordEditTest extends TestCase
{
    private $post;

    protected function setUp(): void
    {
        $this->post = $_POST;
        DnsRecordEditTestPlugin::$calls = [];
        DnsRecordEditTestPlugin::$updateError = '';
        DnsRecordEditTestPlugin::$disabledError = '';
    }

    protected function tearDown(): void
    {
        $_POST = $this->post;
    }

    /** the crud over "select * from records where domain_id='7'", as the edit request builds it */
    private function crud(bool $admin = true, int $domainId = 7): DnsRecordEditTestCrud
    {
        $rc = new ReflectionClass(DnsRecordEditTestCrud::class);
        /** @var DnsRecordEditTestCrud $crud */
        $crud = $rc->newInstanceWithoutConstructor();
        $crud->db = new DnsRecordEditTestDb();
        $crud->admin = $admin;
        $crud->choice = 'crud_dns_editor';
        $crud->primary_key = 'id';
        $columns = ['id', 'domain_id', 'name', 'type', 'content', 'ttl', 'prio', 'disabled', 'ordername', 'auth'];
        $crud->tables = ['records' => array_fill_keys($columns, ['Type' => 'varchar(255)', 'Key' => ''])];
        $crud->tables['records']['id']['Key'] = 'PRI';
        $crud->query_fields = array_combine($columns, $columns);
        $crud->validations = array_fill_keys($columns, []);
        $crud->query_where = [];
        $crud->disabled_fields = [];
        $crud->set_dns_domain_id($domainId);
        return $crud;
    }

    private function edit(DnsRecordEditTestCrud $crud, array $post): string
    {
        $_POST = $post;
        ob_start();
        $crud->ajax_edit_handler();
        return (string) ob_get_clean();
    }

    /** what the edit modal posts for record 55 */
    private function post(array $changes = []): array
    {
        return array_merge([
            'id' => '55', 'domain_id' => '7', 'name' => 'www.example.com', 'type' => 'A', 'content' => '192.0.2.10',
            'ttl' => '3600', 'prio' => '0', 'disabled' => '0', 'ordername' => '', 'auth' => '1', 'csrf_token' => 't',
        ], $changes);
    }

    public function testAnEditIsWrittenByThePluginAndRunsNoSqlOfItsOwn(): void
    {
        $crud = $this->crud();
        $out = $this->edit($crud, $this->post(['domain_id' => '8', 'ordername' => 'x', 'auth' => '0']));
        $this->assertSame('ok<br>updated', $out);
        $this->assertSame([
            ['update_dns_record', 7, 55, 'www.example.com', '192.0.2.10', 'A', '3600', '0'],
            ['set_dns_record_disabled', 7, 55, '0', true],
        ], DnsRecordEditTestPlugin::$calls, 'the zone is the page\'s, never the posted domain_id');
        $this->assertSame([], $crud->db->queries);
    }

    public function testDomainIdOrdernameAndAuthAreReadOnly(): void
    {
        $this->assertSame(['domain_id', 'ordername', 'auth'], $this->crud()->disabled_fields);
    }

    public function testThePluginsValidationErrorIsShownEscapedAndNothingElseIsWritten(): void
    {
        DnsRecordEditTestPlugin::$updateError = 'Invalid IPv4 <address>.';
        $out = $this->edit($this->crud(), $this->post(['content' => '999.1.1.1', 'disabled' => '1']));
        $this->assertSame('There was an error with validation:<br>Invalid IPv4 &lt;address&gt;.', $out);
        $this->assertCount(1, DnsRecordEditTestPlugin::$calls, 'disabled is not written after a refused edit');
    }

    /** @return array<string, array{mixed}> */
    public static function badDisabled(): array
    {
        return ['2' => ['2'], 'yes' => ['yes'], 'list' => [['1']], 'padded' => [' 1']];
    }

    /** @dataProvider badDisabled */
    #[\PHPUnit\Framework\Attributes\DataProvider('badDisabled')]
    public function testABadDisabledValueIsRefusedBeforeAnythingIsWritten($value): void
    {
        $out = $this->edit($this->crud(), $this->post(['disabled' => $value]));
        $this->assertSame('There was an error with validation:<br>Disabled must be 0 or 1.', $out);
        $this->assertSame([], DnsRecordEditTestPlugin::$calls);
    }

    public function testANullDisabledPostedBackIsLeftAsItIs(): void
    {
        $out = $this->edit($this->crud(), $this->post(['disabled' => '']));
        $this->assertSame('ok<br>updated', $out);
        $this->assertSame(['update_dns_record'], array_column(DnsRecordEditTestPlugin::$calls, 0));
    }

    public function testADisabledErrorSaysTheRecordWasSaved(): void
    {
        DnsRecordEditTestPlugin::$disabledError = 'The SOA record can not be turned off.';
        $out = $this->edit($this->crud(), $this->post(['disabled' => '1']));
        $this->assertSame('The record was saved, but its disabled setting was not:<br>The SOA record can not be turned off.', $out);
    }

    /** @return array<string, array{array}> */
    public static function badPosts(): array
    {
        return [
            'no id' => [['id' => null]],
            'id 0' => [['id' => '0']],
            'id list' => [['id' => ['55']]],
            'id with sql' => [['id' => "55' or 1=1"]],
            'id with a newline' => [['id' => "55\n"]],
        ];
    }

    /** @dataProvider badPosts */
    #[\PHPUnit\Framework\Attributes\DataProvider('badPosts')]
    public function testAnEditWithoutAValidRecordIdWritesNothing(array $changes): void
    {
        $post = $this->post($changes);
        if ($post['id'] === null) {
            unset($post['id']);
        }
        $this->assertSame('There was nothing to update', $this->edit($this->crud(), $post));
        $this->assertSame([], DnsRecordEditTestPlugin::$calls);
    }

    public function testAMissingOrListFieldIsRefused(): void
    {
        $post = $this->post(['content' => ['192.0.2.10']]);
        unset($post['ttl']);
        $out = $this->edit($this->crud(), $post);
        $this->assertSame('There was an error with validation:<br>Missing or invalid content, ttl', $out);
        $this->assertSame([], DnsRecordEditTestPlugin::$calls);
    }

    public function testASubstitutedValueIsNotSavedOverTheStoredBytes(): void
    {
        $out = $this->edit($this->crud(), $this->post(['type' => 'TXT', 'content' => "\"caf\xEF\xBF\xBD\""]));
        $this->assertSame('This row cannot be edited here.', $out);
        $this->assertSame([], DnsRecordEditTestPlugin::$calls);
    }

    public function testTheParentsGuardsStillComeFirst(): void
    {
        $client = $this->crud(false);
        $this->assertSame('Not Authorized', $this->edit($client, $this->post()));
        $noToken = $this->crud();
        $noToken->csrfOk = false;
        $this->assertStringContainsString('form token', $this->edit($noToken, $this->post()));
        $disabled = $this->crud();
        $disabled->edit_row = false;
        $this->assertSame('Editing Disabled', $this->edit($disabled, $this->post()));
        $this->assertSame([], DnsRecordEditTestPlugin::$calls);
    }

    public function testNoZoneSetMeansNoEdit(): void
    {
        $crud = $this->crud(true, 0);
        $this->assertSame('Editing Disabled', $this->edit($crud, $this->post()));
        $this->assertSame([], DnsRecordEditTestPlugin::$calls);
    }

    public function testInitBuildsTheSubclassItIsCalledOn(): void
    {
        // init() used "new self()": DnsRecordCrud::init() built a plain Crud, whose edit is the
        // generic column update
        $crud = DnsRecordInitProbeCrud::init('dns_records_function', 'pdns', 'function');
        $this->assertInstanceOf(DnsRecordInitProbeCrud::class, $crud);
        $this->assertSame(['apply_module_info', 'set_title', 'apply_request_data', 'parse_tables', 'default_filters'], $crud->ran);
    }
}
