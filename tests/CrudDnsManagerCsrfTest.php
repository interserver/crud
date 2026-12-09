<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/crud/crud_dns_manager.php';

// the core csrf helpers are page-time symbols (core include/, never composer
// autoloaded) so under the package test bootstrap they are not defined —
// a controllable stand-in, guarded exactly like the real helper is expected
// to be present in production (crud_dns_manager_write_authorized() must fail
// closed when this function does NOT exist, pinned statically below).
if (!\function_exists('verify_csrf')) {
    function verify_csrf($unique_form_name = '')
    {
        return $GLOBALS['_crud_dns_csrf_stub'] ?? false;
    }
}

/**
 * powerdns_update.md §3.4 N2: zone creation from the DNS Manager page must be a
 * POST carrying the crud session token — the old arm accepted a GET ?new=1 with
 * nothing but a Referer from anywhere under *.interserver.net (verify_csrf_referrer
 * is one signed cookie OR any matching-host referer, and a forged referer is a
 * drive-by GET away from creating a zone on someone's account).
 */
class CrudDnsManagerCsrfTest extends TestCase
{
    protected function setUp(): void
    {
        unset($_SERVER['REQUEST_METHOD']);
        $GLOBALS['_crud_dns_csrf_stub'] = false;
    }

    protected function tearDown(): void
    {
        unset($_SERVER['REQUEST_METHOD'], $GLOBALS['_crud_dns_csrf_stub']);
    }

    public function testAGetIsNeverAuthorized(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $GLOBALS['_crud_dns_csrf_stub'] = true;
        $this->assertFalse(crud_dns_manager_write_authorized(), 'the token cannot rescue a GET: verbs are separated first');
    }

    public function testAPostWithoutTheSessionTokenIsRefused(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['_crud_dns_csrf_stub'] = false;
        $this->assertFalse(crud_dns_manager_write_authorized());
    }

    public function testAPostWithTheSessionTokenIsAccepted(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['_crud_dns_csrf_stub'] = true;
        $this->assertTrue(crud_dns_manager_write_authorized(), 'legitimate users keep working: POST + token');
    }

    public function testARequestWithNoMethodAtAllIsRefused(): void
    {
        $this->assertFalse(crud_dns_manager_write_authorized());
    }

    public function testTheGateChecksAgainstTheSameSessionNameTheHandlersUse(): void
    {
        $this->assertStringContainsString('verify_csrf(Crud::CSRF_NAME)', (string) file_get_contents(__DIR__ . '/../src/crud/crud_dns_manager.php'), 'one crud token namespace for every write on the page');
    }

    public function testTheSourceStaysOnTheTokenGateAndOffTheReferrerGate(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../src/crud/crud_dns_manager.php');
        // the whole create arm moved off referer verification…
        $this->assertStringNotContainsString('verify_csrf_referrer', $src);
        // …onto the fail-closed token helper + a real POST form…
        $this->assertStringContainsString("function_exists('verify_csrf')", $src, 'the gate fails closed when the csrf helper is not loaded');
        $this->assertStringContainsString('<form method="post">', $src, 'the add form actually submits POST');
        $this->assertStringContainsString('name="csrf_token"', $src, 'the add form carries the token field');
        $this->assertStringContainsString('crud_dns_manager_write_authorized()', $src);
        // …and the refusal mirrors the package's own rejection wording.
        $this->assertStringContainsString('Invalid or expired form token, please reload the page and try again', $src);
    }
}
