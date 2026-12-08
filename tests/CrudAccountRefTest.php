<?php

use PHPUnit\Framework\TestCase;

/**
 * the admin crud pages that link or reload by customer carry core's account_ref() (the
 * account uuid) where core has it, and same_domain_accounts reads its id= through core's
 * resolve_account_id(): an integer customer in those urls is refused once core's
 * ALLOW_LINKING_BY_ID is off, and a bare (int) read an account uuid ('0196bd0a-...') as the
 * account its leading digits name (196). a core without the helpers keeps the plain id.
 *
 * the helpers are global stubs, so every test runs in its own process.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CrudAccountRefTest extends TestCase
{
    private const UUID = '0196bd0a-5b4c-7e2a-91d3-f1a4c7b90e55';

    private static function packageDir(): string
    {
        return dirname(__DIR__);
    }

    /** core's account_ref(): the uuid for account 1234, the id for anything else */
    private static function defineAccountRef(): void
    {
        if (!function_exists('account_ref')) {
            eval('function account_ref($id, $uuid = null) { return (int) $id === 1234 ? "'.self::UUID.'" : (string) $id; }');
        }
    }

    /** core's resolve_account_id(): the uuid names 1234, an integer passes unless $GLOBALS['_test_linking_by_id'] is false */
    private static function defineResolver(): void
    {
        if (!function_exists('resolve_account_id')) {
            eval('function resolve_account_id($id) { if (is_numeric($id)) { return ($GLOBALS["_test_linking_by_id"] ?? true) ? (int) $id : 0; } return $id === "'.self::UUID.'" ? 1234 : 0; }');
        }
    }

    private static function boot(array $request): void
    {
        if (!function_exists('has_acl')) {
            eval('function has_acl($acl) { return true; }');
        }
        if (!function_exists('dialog')) {
            eval('function dialog($title, $text) { $GLOBALS["_test_dialogs"][] = $title; }');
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
        $variables = new \MyAdmin\Variables();
        $variables->request = $request;
        \MyAdmin\App::setContainer(\MyAdmin\App\Testing\TestContainerBuilder::make()->withTf($tf)->withVariables($variables)->build());
    }

    public function testCouponsCustomerLinksTheAccountUuidWhenCoreHasIt(): void
    {
        self::defineAccountRef();
        self::boot([]);
        require_once self::packageDir() . '/src/crud/crud_coupons.php';
        $html = crud_coupons_customer('customer', 'x', ['customer' => 'owner@example.com', 'customer_link_id' => '1234']);
        $this->assertStringContainsString('edit_customer?customer=' . self::UUID . '"', $html);
        $this->assertStringContainsString('customer=777"', crud_coupons_customer('customer', 'x', ['customer' => 'x', 'customer_link_id' => '777']), 'an account with no uuid keeps its id');
    }

    public function testCouponsCustomerKeepsTheIdOnACoreWithoutAccountRef(): void
    {
        self::boot([]);
        require_once self::packageDir() . '/src/crud/crud_coupons.php';
        $this->assertFalse(function_exists('account_ref'));
        $this->assertStringContainsString('customer=1234"', crud_coupons_customer('customer', 'x', ['customer' => 'x', 'customer_link_id' => '1234']));
    }

    public function testSameDomainAccountsNeverCastsAUuid(): void
    {
        // a core without the resolver: '0196bd0a-...' is not a plain integer, so nothing is listed
        self::boot(['id' => self::UUID]);
        require_once self::packageDir() . '/src/crud/same_domain_accounts.php';
        $this->assertFalse(same_domain_accounts());
        $this->assertSame(['Invalid Customer'], $GLOBALS['_test_dialogs'] ?? []);
    }

    public function testSameDomainAccountsRefusesAnIdCoreRefuses(): void
    {
        self::defineResolver();
        $GLOBALS['_test_linking_by_id'] = false;
        self::boot(['id' => '1234']);
        require_once self::packageDir() . '/src/crud/same_domain_accounts.php';
        $this->assertFalse(same_domain_accounts());
        $this->assertSame(['Invalid Customer'], $GLOBALS['_test_dialogs'] ?? []);
    }

    public function testSameDomainAccountsResolvesTheUuidAndReloadsByIt(): void
    {
        self::defineResolver();
        self::defineAccountRef();
        self::boot(['id' => self::UUID]);
        $source = (string) file_get_contents(self::packageDir() . '/src/crud/same_domain_accounts.php');
        $this->assertStringContainsString("->set_extra_url_args('&id='.rawurlencode(\$ref))", $source);
        $this->assertSame(1234, resolve_account_id(self::UUID));
        $this->assertSame(self::UUID, account_ref(1234));
    }

    /** @return array<string, array{0:string}> */
    public static function logPages(): array
    {
        return ['cc' => ['crud_cc_log'], 'query' => ['crud_query_log'], 'request' => ['crud_request_log']];
    }

    /**
     * @dataProvider logPages
     */
    public function testTheEditCustomerLogTabsReloadByTheAccountRef(string $page): void
    {
        $source = (string) file_get_contents(self::packageDir() . '/src/crud/' . $page . '.php');
        $this->assertStringContainsString("set_extra_url_args('&custid='.(function_exists('account_ref') ? rawurlencode(account_ref((int) \$custid)) : (int) \$custid))", $source);
        $this->assertStringNotContainsString("set_extra_url_args('&custid='.(int) \$custid)", $source);
    }
}
