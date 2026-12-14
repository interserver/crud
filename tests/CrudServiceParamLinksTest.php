<?php

use MyCrud\Crud;
use PHPUnit\Framework\TestCase;

/**
 * A Crud built without the MyAdmin runtime (no constructor, no database) for the
 * "View <service>" link tests.
 */
class ServiceParamLinksTestCrud extends Crud
{
    public function log($message, $line = '', $file = '', $level = 'info')
    {
    }
}

class ServiceParamLinksTestDb
{
    public $Record = [];

    public function real_escape($value)
    {
        return addslashes((string) $value);
    }
}

/**
 * the "View <service>" link default_filters() puts on a list's TITLE_FIELD columns names the
 * service by the Crud::SERVICE_PARAM_FIELD fragment (uuid=<uuid>, or id=<id> for a row with no
 * usable uuid) for every list that selects <prefix>_id, not only for the lists that call
 * use_uuid_links(): once core's ALLOW_LINKING_BY_ID is off view_<prefix> refuses id=<id>, and
 * crud_vps / crud_domains linked view_vps?id=<vps_id> / view_domain?id=<domain_id>. a row
 * without a uuid keeps exactly the link it had, a list that does not select <prefix>_id keeps
 * the old template, and a list that calls use_uuid_links() renders what it did before.
 *
 * core's helpers are global stubs, so every test runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CrudServiceParamLinksTest extends TestCase
{
    private const UUID = '0196bd0a-5b4c-7e2a-91d3-f1a4c7b90e55';
    private const OTHER_UUID = '0196bd0a-1111-7222-8333-444455556666';
    private const NIL = '00000000-0000-0000-0000-000000000000';

    private static function packageDir(): string
    {
        return dirname(__DIR__);
    }

    /** core's service_link_param(): uuid=<uuid> for a usable (hyphenated, not nil) uuid, else id=<id> */
    private static function defineServiceLinkParam(): void
    {
        if (!function_exists('service_link_param')) {
            eval('function service_link_param($uuid, $id) { $GLOBALS["_test_link_params"][] = [$uuid, $id]; if (is_string($uuid) && preg_match("/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i", $uuid) === 1 && trim(str_replace("-", "", $uuid), "0") !== "") { return "uuid=" . rawurlencode($uuid); } return "id=" . $id; }');
        }
    }

    /** core's uuid_is_blank() / is_uuid(), which the use_uuid_links() path calls */
    private static function defineUuidChecks(): void
    {
        if (!function_exists('uuid_is_blank')) {
            eval('function uuid_is_blank($uuid) { return trim(str_replace("-", "", (string) $uuid), "0") === ""; }');
        }
        if (!function_exists('is_uuid')) {
            eval('function is_uuid($uuid) { return is_string($uuid) && preg_match("/^[0-9a-f]{8}-?[0-9a-f]{4}-?[0-9a-f]{4}-?[0-9a-f]{4}-?[0-9a-f]{12}$/i", $uuid) === 1; }');
        }
    }

    private static function boot(): void
    {
        if (!function_exists('has_acl')) {
            eval('function has_acl($acl) { return $GLOBALS["_test_acl"] ?? true; }');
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

    /**
     * a vps list as crud_vps builds it: the query selected these fields
     *
     * @param string[] $fields
     */
    private static function crud(array $fields): ServiceParamLinksTestCrud
    {
        $rc = new ReflectionClass(ServiceParamLinksTestCrud::class);
        /** @var ServiceParamLinksTestCrud $crud */
        $crud = $rc->newInstanceWithoutConstructor();
        $crud->db = new ServiceParamLinksTestDb();
        $crud->type = 'query';
        $crud->module = 'vps';
        $crud->admin = true;
        $crud->settings = ['TABLE' => 'vps', 'PREFIX' => 'vps', 'TITLE' => 'VPS', 'TITLE_FIELD' => 'vps_hostname', 'TITLE_FIELD2' => 'vps_ip'];
        $crud->fields = $fields;
        $crud->query_fields = array_combine($fields, $fields);
        $crud->primary_key = 'vps_id';
        return $crud;
    }

    /** @return array the record the list hands its links for this db row */
    private static function record(Crud $crud, array $row): array
    {
        $crud->db->Record = $row;
        return $crud->get_record();
    }

    public function testTheTitleLinksOfAListThatSelectsItsUuidNameTheServiceByIt(): void
    {
        self::defineServiceLinkParam();
        self::boot();
        $crud = self::crud(['vps_id', 'vps_uuid', 'vps_hostname', 'vps_ip']);
        $crud->default_filters();
        foreach (['vps_hostname', 'vps_ip'] as $field) {
            $this->assertStringContainsString('href="view_vps?%' . Crud::SERVICE_PARAM_FIELD . '%"', $crud->filters[$field][0]['value'], $field);
        }
        $this->assertTrue($crud->default_service_param);
        $this->assertTrue($crud->is_hidden_field(Crud::SERVICE_PARAM_FIELD), 'the fragment is no column of its own');
        $this->assertFalse($crud->is_hidden_field('vps_uuid'), 'the list keeps showing its uuid column');
        $this->assertSame('', $crud->uuid_key, 'the %uuid% row buttons are left as they were');

        $record = self::record($crud, ['vps_id' => 55, 'vps_uuid' => self::UUID, 'vps_hostname' => 'host.example.com', 'vps_ip' => '192.0.2.5']);
        $this->assertSame('uuid=' . self::UUID, $record[Crud::SERVICE_PARAM_FIELD]);
        $this->assertSame([[self::UUID, 55]], $GLOBALS['_test_link_params']);
        $this->assertStringContainsString('<a href="view_vps?uuid=' . self::UUID . '"', $crud->decorate_field('vps_hostname', $record));
        $this->assertStringContainsString('>host.example.com</a>', $crud->decorate_field('vps_hostname', $record));
        $this->assertStringContainsString('<a href="view_vps?uuid=' . self::UUID . '"', $crud->decorate_field('vps_ip', $record));
        // an ajax refill pastes the fragment from the row's cells into the template
        $this->assertSame('uuid=' . self::UUID, $crud->ajax_cells($record)[Crud::SERVICE_PARAM_FIELD]);
    }

    /** a `bin_to_uuid(<prefix>_uuid) as service_uuid` column names the service just the same */
    public function testAServiceUuidColumnIsUsedToo(): void
    {
        self::defineServiceLinkParam();
        self::boot();
        $crud = self::crud(['vps_id', 'vps_hostname', 'service_uuid']);
        $crud->default_filters();
        $record = self::record($crud, ['vps_id' => 55, 'vps_hostname' => 'host.example.com', 'service_uuid' => self::OTHER_UUID]);
        $this->assertSame('uuid=' . self::OTHER_UUID, $record[Crud::SERVICE_PARAM_FIELD]);
        $this->assertFalse($crud->is_hidden_field('service_uuid'));
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function rowsWithoutAUsableUuid(): array
    {
        return [
            'nil uuid' => [['vps_id' => 55, 'vps_uuid' => self::NIL, 'vps_hostname' => 'host.example.com']],
            'no uuid selected' => [['vps_id' => 55, 'vps_hostname' => 'host.example.com']],
            'null uuid' => [['vps_id' => 55, 'vps_uuid' => null, 'vps_hostname' => 'host.example.com']],
        ];
    }

    /**
     * a row with no usable uuid links by its id, exactly as the old `&id=%vps_id%` link did
     *
     * @dataProvider rowsWithoutAUsableUuid
     */
    public function testARowWithoutAUsableUuidKeepsItsIdLink(array $row): void
    {
        self::defineServiceLinkParam();
        self::boot();
        $crud = self::crud(array_keys($row));
        $crud->default_filters();
        $record = self::record($crud, $row);
        $this->assertSame('id=55', $record[Crud::SERVICE_PARAM_FIELD]);
        $this->assertStringContainsString('<a href="view_vps?id=55"', $crud->decorate_field('vps_hostname', $record));
    }

    public function testACoreWithoutServiceLinkParamKeepsTheIdLink(): void
    {
        self::boot();
        $this->assertFalse(function_exists('service_link_param'));
        $crud = self::crud(['vps_id', 'vps_uuid', 'vps_hostname']);
        $crud->default_filters();
        $record = self::record($crud, ['vps_id' => 55, 'vps_uuid' => self::UUID, 'vps_hostname' => 'host.example.com']);
        $this->assertSame('id=55', $record[Crud::SERVICE_PARAM_FIELD]);
        $this->assertStringContainsString('<a href="view_vps?id=55"', $crud->decorate_field('vps_hostname', $record));
    }

    /** a query that does not select <prefix>_id keeps the old template and the old row payload */
    public function testAListWithoutTheServiceIdKeepsTheOldLink(): void
    {
        self::defineServiceLinkParam();
        self::boot();
        $crud = self::crud(['vps_hostname', 'history_new_value']);
        $crud->default_filters();
        $this->assertStringContainsString('href="view_vps?id=%vps_id%"', $crud->filters['vps_hostname'][0]['value']);
        $this->assertFalse($crud->default_service_param);
        $this->assertFalse($crud->is_hidden_field(Crud::SERVICE_PARAM_FIELD));
        $record = self::record($crud, ['vps_hostname' => 'host.example.com', 'history_new_value' => 'x']);
        $this->assertArrayNotHasKey(Crud::SERVICE_PARAM_FIELD, $record);
        $this->assertArrayNotHasKey('_test_link_params', $GLOBALS);
    }

    /** without the view_service acl the column is plain text, and the rows carry no fragment */
    public function testWithoutTheAclThereIsNoLinkAndNoFragment(): void
    {
        self::defineServiceLinkParam();
        self::boot();
        $GLOBALS['_test_acl'] = false;
        $crud = self::crud(['vps_id', 'vps_uuid', 'vps_hostname']);
        $crud->default_filters();
        $this->assertSame('%value%', $crud->filters['vps_hostname'][0]['value']);
        $this->assertFalse($crud->default_service_param);
        $record = self::record($crud, ['vps_id' => 55, 'vps_uuid' => self::UUID, 'vps_hostname' => 'host.example.com']);
        $this->assertArrayNotHasKey(Crud::SERVICE_PARAM_FIELD, $record);
    }

    /**
     * the lists that call use_uuid_links() (after init() ran default_filters()) render what they
     * did before: the fragment from their service_uuid, the uuid column hidden, the %uuid% row
     * buttons reading the fragment
     */
    public function testAListThatCallsUseUuidLinksIsUnchanged(): void
    {
        self::defineServiceLinkParam();
        self::defineUuidChecks();
        self::boot();
        $crud = self::crud(['vps_id', 'vps_hostname', 'service_uuid']);
        $crud->default_filters();
        $crud->use_uuid_links();
        $this->assertSame('service_uuid', $crud->uuid_key);
        $this->assertTrue($crud->is_hidden_field('service_uuid'));
        $this->assertTrue($crud->is_hidden_field(Crud::SERVICE_PARAM_FIELD));
        $this->assertStringContainsString('href="view_vps?%' . Crud::SERVICE_PARAM_FIELD . '%"', $crud->filters['vps_hostname'][0]['value']);
        $record = self::record($crud, ['vps_id' => 55, 'vps_hostname' => 'host.example.com', 'service_uuid' => self::UUID]);
        $this->assertSame('uuid=' . self::UUID, $record[Crud::SERVICE_PARAM_FIELD]);
        $this->assertArrayNotHasKey('_test_link_params', $GLOBALS, 'use_uuid_links() builds the fragment itself, as before');
        $this->assertSame('id=55', self::record($crud, ['vps_id' => 55, 'vps_hostname' => 'h', 'service_uuid' => self::NIL])[Crud::SERVICE_PARAM_FIELD]);
    }

    /** a link default_filters() did not build is left alone */
    public function testOtherLinksAreNotRewritten(): void
    {
        self::defineServiceLinkParam();
        self::boot();
        $crud = self::crud(['vps_id', 'vps_uuid', 'vps_hostname', 'vps_comment']);
        $crud->default_filters();
        $crud->add_filter_link('vps_comment', 'index.php?choice=none.vps_queue&id=%vps_id%', 'Queue');
        $this->assertStringContainsString('href="vps_queue?id=%vps_id%"', $crud->filters['vps_comment'][0]['value']);
    }

    /**
     * crud_new_vps and crud_pending_vps_list select no vps_uuid, so they select it as service_uuid
     * and call use_uuid_links() (both queries also hold an expression the bundled sql parser
     * cannot read, so they are checked by their source)
     */
    public function testTheVpsSignupListsLinkByUuid(): void
    {
        foreach (['crud_new_vps', 'crud_pending_vps_list'] as $list) {
            $source = (string) file_get_contents(self::packageDir() . '/src/crud/' . $list . '.php');
            $this->assertStringContainsString('bin_to_uuid(vps.vps_uuid) as service_uuid from vps', $source, $list);
            $this->assertStringContainsString('->use_uuid_links()', $source, $list);
        }
    }

    public function testTheSameDomainAccountsSampleNamesTheCustomerByAccountRef(): void
    {
        self::boot();
        eval('function account_ref($id, $uuid = null) { return (int) $id === 358805 ? "' . self::UUID . '" : (string) $id; }');
        require_once self::packageDir() . '/src/crud/cruds.php';
        $this->assertSame('same_domain_accounts&id=' . self::UUID, get_crud_funcs()['success']['same_domain_accounts']['function']);
    }

    public function testTheSameDomainAccountsSampleKeepsTheIdOnACoreWithoutAccountRef(): void
    {
        self::boot();
        $this->assertFalse(function_exists('account_ref'));
        require_once self::packageDir() . '/src/crud/cruds.php';
        $this->assertSame('same_domain_accounts&id=358805', get_crud_funcs()['success']['same_domain_accounts']['function']);
    }
}
