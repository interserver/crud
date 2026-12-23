<?php

/**
 * The core page helpers crud_dns_manager() calls, recorded in $GLOBALS['_dns_manager']. Only loaded in the
* processes of CrudDnsManagerVerifyTest, so nothing else in the suite sees these.
 */

function validIp($ip)
{
    return filter_var(trim((string) $ip), FILTER_VALIDATE_IP) !== false;
}

function verify_csrf($name = '')
{
    return $GLOBALS['_dns_manager']['token_ok'];
}

function get_csrf($name = '')
{
    return 'token';
}

function myadmin_log(...$args)
{
    $GLOBALS['_dns_manager']['log'][] = $args[2];
}

function flash_message($type = 'info', $message = '', $redirect = '')
{
    $GLOBALS['_dns_manager']['flash'][] = [$type, $message, $redirect];
}

function add_output($html)
{
    $GLOBALS['_dns_manager']['output'][] = $html;
}

/** answers $GLOBALS['_dns_manager']['answers'][name], else a success */
function add_dns_domain(...$args)
{
    $GLOBALS['_dns_manager']['adds'][] = $args;
    return $GLOBALS['_dns_manager']['answers'][$args[0]] ?? ['status' => 'success', 'status_text' => 'Domain ' . $args[0] . ' Added!'];
}

/** crud_dns_manager() got as far as reading the zones */
class DnsManagerZonesReached extends \RuntimeException
{
}

/** the PowerDNS database, which these tests never read */
class DnsManagerZonesDb
{
    public function __call(string $method, array $arguments)
    {
        throw new DnsManagerZonesReached($method);
    }
}

/** a session without an account: the waiting list then has nothing to read */
abstract class DnsManagerSession implements \MyAdmin\App\Contracts\SessionInterface
{
    public int $account_id = 0;
}
