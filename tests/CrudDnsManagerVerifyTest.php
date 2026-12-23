<?php

use MyAdmin\App;
use MyAdmin\App\Testing\TestContainerBuilder;
use MyAdmin\Dns\Ownership\ChallengeStore;
use MyAdmin\Dns\Ownership\StoreUnavailable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The DNS Manager while domains have to be verified (DNS_ZONE_OWNERSHIP_MODE 'enforce'), and that it is
 * the old page while they do not. The mode is a constant, so every test has a process of its own.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CrudDnsManagerVerifyTest extends TestCase
{
    private const ID = '0194aaaa-0000-7000-8000-000000000001';

    /** @var object the request, and where the page redirects to */
    private $tf;

    protected function setUp(): void
    {
        if (!class_exists(ChallengeStore::class)) {
            $this->markTestSkipped('this core has no domain verification');
        }
        require_once __DIR__ . '/_fixtures/dns_manager_stubs.php';
        require_once __DIR__ . '/../src/crud/crud_dns_manager.php';
        $GLOBALS['_dns_manager'] = ['token_ok' => true, 'log' => [], 'flash' => [], 'output' => [], 'adds' => [], 'answers' => []];
        foreach (['DEFAULT_THEME' => 'my', 'POST_LOCATION' => '/index.php', 'MYSQL_ASSOC' => 1, 'MYSQL_NUM' => 2] as $name => $value) {
            defined($name) || define($name, $value);
        }
        $GLOBALS['modules'] = ['pdns' => ['TITLE' => '', 'TBLNAME' => '', 'TABLE' => '', 'PREFIX' => '', 'TITLE_FIELD' => '']];
        $GLOBALS['pdns_dbh'] = $GLOBALS['default_dbh'] = new DnsManagerZonesDb();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->tf = new class () {
            public $ima = 'client';
            public $variables;
            public $session;
            /** @var string[] */
            public array $redirects = [];

            public function function_requirements($function)
            {
                return true;
            }

            public function redirect($url, $meta = false)
            {
                $this->redirects[] = $url;
            }
        };
        $this->tf->variables = (new ReflectionClass(\MyAdmin\Variables::class))->newInstanceWithoutConstructor();
        $session = $this->createStub(DnsManagerSession::class);
        $accounts = $this->createStub(\MyAdmin\App\Contracts\AccountsInterface::class);
        $accounts->method('cross_reference')->willThrowException(new DnsManagerZonesReached());
        App::setContainer(TestContainerBuilder::make()->withTf($this->tf)->withSession($session)->withAccounts($accounts)->withVariables($this->tf->variables)
            ->withOutput(new \MyAdmin\App\Output())->build());
    }

    /** @param array<string, mixed> $request */
    private function post(array $request, string $mode): bool
    {
        define('DNS_ZONE_OWNERSHIP_MODE', $mode);
        $this->tf->variables->request = $request + ['choice' => 'none.crud_dns_manager', 'new' => '1', 'ip' => '192.0.2.1'];
        try {
            crud_dns_manager();
            return false;
        } catch (DnsManagerZonesReached $e) {
            return true;
        }
    }

    private static function required(string $id = self::ID): array
    {
        return ['status' => 'error', 'status_text' => 'publish SECRETTOKEN and repeat this request', 'code' => 'verification_required', 'verification' => ['id' => $id, 'methods' => ['txt' => ['value' => 'SECRETTOKEN']]]];
    }

    private static function recorded(string $what): array
    {
        return $GLOBALS['_dns_manager'][$what];
    }

    /** @return array<string, array{string}> */
    public static function modesWithoutVerification(): array
    {
        return ['off' => ['off'], 'report' => ['report']];
    }

    #[DataProvider('modesWithoutVerification')]
    public function testWithoutVerificationASingleAddIsAsBefore(string $mode): void
    {
        $this->assertTrue($this->post(['domain' => ' example.com '], $mode), 'the zones are shown');

        $this->assertSame([['example.com', '192.0.2.1', null, ['source' => 'page']]], self::recorded('adds'));
        $this->assertSame([['info', 'Domain example.com Added!', 'dns_manager']], self::recorded('flash'));
        $this->assertSame(['add_dns_domain(example.com, 192.0.2.1) = {"status":"success","status_text":"Domain example.com Added!"}'], self::recorded('log'));
        $this->assertSame([], self::recorded('output'), 'no waiting list');
        $this->assertSame([], $this->tf->redirects);
    }

    #[DataProvider('modesWithoutVerification')]
    public function testWithoutVerificationABulkAddIsAsBefore(string $mode): void
    {
        $names = array_map(static fn (int $n): string => "d{$n}.com", range(1, 25));
        $this->assertTrue($this->post(['domain' => '', 'domains' => implode("\r\n", $names)], $mode));

        $this->assertSame($names, array_column(self::recorded('adds'), 0), 'no cap');
        $flash = self::recorded('flash');
        $this->assertSame(['error', 'Domain name is required', ''], $flash[0]);
        $this->assertSame(['error', 'Domain d25.com Added!', ''], $flash[25]);
        $this->assertCount(26, $flash);
    }

    public function testADomainToVerifyLeadsToItsPage(): void
    {
        $GLOBALS['_dns_manager']['answers'] = ['example.com' => self::required()];

        $this->assertFalse($this->post(['domain' => 'example.com'], 'enforce'), 'the page stops at the redirect');

        $this->assertSame(['dns_verify_domain?id=' . self::ID], $this->tf->redirects);
        $this->assertSame([], self::recorded('flash'));
        $this->assertStringNotContainsString('SECRETTOKEN', implode("\n", self::recorded('log')));
    }

    public function testAnyOtherAnswerIsShownOnThePage(): void
    {
        $GLOBALS['_dns_manager']['answers'] = ['example.com' => ['status' => 'error', 'status_text' => 'We cannot add this domain automatically.', 'code' => 'delegated_to_us']];

        $this->assertTrue($this->post(['domain' => 'example.com'], 'enforce'));

        $this->assertSame([['info', 'We cannot add this domain automatically.', 'dns_manager']], self::recorded('flash'));
        $this->assertSame([], $this->tf->redirects);
    }

    public function testABulkAddTakesTwentyNamesAndGivesOneMessage(): void
    {
        $names = array_map(static fn (int $n): string => "d{$n}.com", range(1, 25));
        $GLOBALS['_dns_manager']['answers'] = [
            'd2.com' => self::required(),
            'd3.com' => self::required('0194aaaa-0000-7000-8000-000000000003'),
            'd4.com' => ['status' => 'error', 'status_text' => 'Taken by <a href="x">someone</a>'],
        ];

        $this->assertTrue($this->post(['domain' => '', 'domains' => implode("\n", $names)], 'enforce'));

        $adds = self::recorded('adds');
        $this->assertSame(array_slice($names, 0, 20), array_column($adds, 0));
        $this->assertSame(['source' => 'bulk', 'network' => false], $adds[19][3]);
        $this->assertCount(1, self::recorded('flash'));
        [, $message] = self::recorded('flash')[0];
        $this->assertStringContainsString('Added: d1.com, d5.com', $message);
        $this->assertStringContainsString("<a href='dns_verify_domain?id=" . self::ID . "'>d2.com</a>, <a href='dns_verify_domain?id=0194aaaa-0000-7000-8000-000000000003'>d3.com</a>", $message);
        $this->assertStringContainsString('d4.com: Taken by someone', $message);
        $this->assertStringContainsString('Only the first 20 domains of your list were used. Please send the other 5 again', $message);
        $this->assertStringNotContainsString('SECRETTOKEN', $message . implode("\n", self::recorded('log')));
        $this->assertSame([], $this->tf->redirects);
    }

    public function testNamesReachTheMessageHarmless(): void
    {
        $bad = 'x"+alert(1)+"\\\'<img src=x>';
        $GLOBALS['_dns_manager']['answers'] = [$bad => ['status' => 'error', 'status_text' => 'Invalid Domain Name']];

        $this->post(['domain' => '', 'domains' => "ok.com\n" . $bad], 'enforce');

        [, $message] = self::recorded('flash')[0];
        $this->assertDoesNotMatchRegularExpression('/["\\\\\r\n]|<img/', $message);
        $this->assertStringContainsString('&lt;img src=x&gt;', $message);
    }

    public function testNothingIsAddedWithoutTheToken(): void
    {
        $GLOBALS['_dns_manager']['token_ok'] = false;

        $this->assertTrue($this->post(['domain' => 'example.com'], 'enforce'));

        $this->assertSame([], self::recorded('adds'));
        $this->assertStringContainsString('Invalid or expired form token', self::recorded('flash')[0][1]);
    }

    public function testNoNameAtAllIsSaidOnce(): void
    {
        $this->post(['domain' => ''], 'enforce');

        $this->assertSame([['error', 'Domain name is required', '']], self::recorded('flash'));
    }

    public function testTheWaitingListLinksEveryOpenChallenge(): void
    {
        $store = new class () extends ChallengeStore {
            public int $asked = 0;

            public function open(int $account): array
            {
                $this->asked = $account;
                return [
                    ['dv_uuid' => '0194aaaa-0000-7000-8000-000000000001', 'dv_domain' => 'xn--bcher-kva.com', 'dv_status' => 'pending', 'dv_expires_ts' => 1_800_000_000],
                    ['dv_uuid' => '0194aaaa-0000-7000-8000-000000000002', 'dv_domain' => '"><script>', 'dv_status' => 'verified', 'dv_expires_ts' => 1_800_000_000],
                ];
            }
        };

        $html = crud_dns_manager_waiting(7, $store);

        $this->assertSame(7, $store->asked);
        $this->assertStringContainsString('<a href="dns_verify_domain?id=0194aaaa-0000-7000-8000-000000000001">xn--bcher-kva.com</a> (bücher.com)', $html);
        $this->assertStringContainsString('valid until 2027-01-15 08:00 UTC', $html);
        $this->assertStringContainsString('verified, not added yet', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function testTheWaitingListIsLeftOutWhenItCannotBeReadOrIsEmpty(): void
    {
        $down = new class () extends ChallengeStore {
            public function open(int $account): array
            {
                throw new StoreUnavailable('no table');
            }
        };
        $empty = new class () extends ChallengeStore {
            public function open(int $account): array
            {
                return [];
            }
        };

        $this->assertSame('', crud_dns_manager_waiting(7, $down));
        $this->assertSame('', crud_dns_manager_waiting(7, $empty));
        $this->assertSame('', crud_dns_manager_waiting(0, $down));
    }
}
