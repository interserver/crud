<?php

/**
 * CRUD System
 * @author Joe Huss <detain@interserver.net>
 * @copyright 2025
 * @package MyAdmin
 * @category Admin
 */

use \MyCrud\Crud;

/**
 * the zone-create write gate for this page: POST carrying the crud session
 * token, the same check Crud::verify_write_csrf() runs for the ajax edit and
 * delete handlers (fails closed when the MyAdmin csrf helper is not loaded).
 * Before this, a bare GET ?new=1 with any *.interserver.net Referer created
 * zones (powerdns_update.md §3.4 N2).
 *
 * @return bool
 */
function crud_dns_manager_write_authorized(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return false;
    }
    if (!function_exists('verify_csrf')) {
        return false;
    }
    return verify_csrf(Crud::CSRF_NAME) === true;
}

/** the most names one bulk add takes while domains have to be verified */
const CRUD_DNS_MANAGER_BULK_LIMIT = 20;

/** Whether customers have to verify a domain before it is added. False on a core without that code. */
function crud_dns_manager_verifies(): bool
{
    return class_exists(\MyAdmin\Dns\Ownership\ZoneOwnership::class)
        && \MyAdmin\Dns\Ownership\ZoneOwnership::mode() === \MyAdmin\Dns\Ownership\OwnershipPolicy::MODE_ENFORCE;
}

/**
 * The names of the bulk field, one per line.
 *
 * @param mixed $field
 * @return string[]
 */
function crud_dns_manager_bulk_names($field): array
{
    if (!is_string($field) || trim($field) === 'Domain Names...') {
        return [];
    }
    return array_values(array_unique(array_filter(array_map('trim', explode("\n", $field)), static fn (string $name): bool => $name !== '')));
}

/** Customer text for a flash message, which the layout prints as html inside a js string. */
function crud_dns_manager_text(string $text): string
{
    $text = (string) preg_replace('/[\x00-\x1F\x7F\\\\]+/', ' ', mb_strimwidth($text, 0, 253, '...', 'UTF-8'));
    // the pre-escaped <>& of a request value are not escaped a second time
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
}

/**
 * The add while domains have to be verified: one domain leads to its verification page, a list of them to
 * one message. Bulk names are never looked up on the network, that would take seconds for each.
 *
 * @param string   $domain the single field, '' when empty
 * @param string[] $names  the bulk field
 * @return bool whether the visitor is sent to another page, so this one is not needed
 */
function crud_dns_manager_add_verified(string $domain, array $names, string $ip): bool
{
    if ($domain === '' && $names === []) {
        flash_message('error', _('Domain name is required'));
        return false;
    }
    $page = 'dns_verify_domain?id=';
    $added = $refused = $waiting = [];
    $left = max(0, count($names) - CRUD_DNS_MANAGER_BULK_LIMIT);
    $adds = $domain === '' ? [] : [[$domain, ['source' => 'page']]];
    foreach (array_slice($names, 0, CRUD_DNS_MANAGER_BULK_LIMIT) as $name) {
        $adds[] = [$name, ['source' => 'bulk', 'network' => false]];
    }
    foreach ($adds as [$name, $context]) {
        $result = (array) add_dns_domain($name, $ip, null, $context);
        $code = (string) ($result['code'] ?? '');
        $status = (string) ($result['status'] ?? '');
        // never the whole answer: it holds the token of the verification
        myadmin_log('dns', 'debug', 'add_dns_domain(' . $name . ', ' . $ip . ') = ' . $status . ' ' . $code, __LINE__, __FILE__);
        $id = (string) ($result['verification']['id'] ?? '');
        if ($code === \MyAdmin\Dns\Ownership\ZoneOwnership::VERIFICATION_REQUIRED && $id !== '') {
            if ($names === []) {
                \MyAdmin\App::output()->redirect($page . rawurlencode($id));
                return true;
            }
            $waiting[] = "<a href='" . $page . rawurlencode($id) . "'>" . crud_dns_manager_text($name) . '</a>';
        } elseif ($names === []) {
            flash_message('info', (string) ($result['status_text'] ?? ''), 'dns_manager');
        } elseif ($status === 'success') {
            $added[] = crud_dns_manager_text($name);
        } else {
            $refused[] = crud_dns_manager_text($name) . ': ' . crud_dns_manager_text(strip_tags((string) ($result['status_text'] ?? '')));
        }
    }
    if ($names === []) {
        return false;
    }
    $parts = [];
    if ($added !== []) {
        $parts[] = _('Added:') . ' ' . implode(', ', $added);
    }
    if ($waiting !== []) {
        $parts[] = _('Please verify that these domains are yours, then they can be added:') . ' ' . implode(', ', $waiting);
    }
    if ($refused !== []) {
        $parts[] = _('Not added:') . '<br>' . implode('<br>', $refused);
    }
    if ($left > 0) {
        $parts[] = sprintf(_('Only the first %1$d domains of your list were used. Please send the other %2$d again, up to %1$d at a time.'), CRUD_DNS_MANAGER_BULK_LIMIT, $left);
    }
    flash_message('info', implode('<br><br>', $parts), 'dns_manager');
    return false;
}

/**
 * The account's domains that wait for a proof, as a list above the zones. Only an extra: whatever goes
 * wrong with it, the DNS Manager still shows.
 *
 * @param object|null $store a ChallengeStore, for tests
 */
function crud_dns_manager_waiting(int $account, $store = null): string
{
    try {
        $rows = $account > 0 ? ($store ?? new \MyAdmin\Dns\Ownership\ChallengeStore())->open($account) : [];
        $items = '';
        foreach ($rows as $row) {
            $unicode = \MyAdmin\Dns\Ownership\DomainName::toUnicode($row['dv_domain']);
            $items .= '<li><a href="dns_verify_domain?id=' . rawurlencode($row['dv_uuid']) . '">' . htmlspecialchars($row['dv_domain'], ENT_QUOTES) . '</a>'
                . ($unicode === $row['dv_domain'] ? '' : ' (' . htmlspecialchars($unicode, ENT_QUOTES) . ')')
                . ' <small class="text-muted">' . ($row['dv_status'] === 'verified' ? _('verified, not added yet') . ', ' : '')
                . _('valid until') . ' ' . gmdate('Y-m-d H:i', (int) $row['dv_expires_ts']) . ' UTC</small></li>';
        }
    } catch (\Throwable $e) {
        myadmin_log('dns', 'warning', 'the domains waiting for verification were not listed: ' . get_class($e), __LINE__, __FILE__);
        return '';
    }
    return $items === '' ? '' : '<div class="card" id="dns-waiting"><div class="card-header"><h3 class="card-title">' . _('Waiting for verification')
        . '</h3></div><div class="card-body" style="max-height: 260px; overflow-y: auto;"><ul class="mb-0">' . $items . '</ul></div></div>';
}

/**
 * crud_dns_manager()
 * the DNS zone list + add form; the add writes through add_dns_domain only
 * when crud_dns_manager_write_authorized() accepts the request.
 * @return void
 */
function crud_dns_manager()
{
    $create_requested = isset(\MyAdmin\App::variables()->request['new']) && \MyAdmin\App::variables()->request['new'] == 1;
    // evaluated ONCE: core's CsrfGuard emits its failure output on every failing
    // verify, so calling the gate per branch rendered the CSRF div twice on a
    // missing/expired token (r1 finding 1)
    $authorized = $create_requested && crud_dns_manager_write_authorized();
    if ($create_requested && !$authorized) {
        // same wording Crud::authorize_write() uses when a handler token is missing or stale
        flash_message('error', 'Invalid or expired form token, please reload the page and try again');
    }
    $verifies = crud_dns_manager_verifies();
    if ($authorized) {
        function_requirements('validIp');
        function_requirements('add_dns_domain');
        if (isset(\MyAdmin\App::variables()->request['ip'])) {
            if (validIp(\MyAdmin\App::variables()->request['ip'])) {
                $ip = trim(\MyAdmin\App::variables()->request['ip']);
                if ($verifies) {
                    $domain = \MyAdmin\App::variables()->request['domain'] ?? '';
                    $names = crud_dns_manager_bulk_names(\MyAdmin\App::variables()->request['domains'] ?? '');
                    if (crud_dns_manager_add_verified(is_string($domain) ? trim($domain) : '', $names, $ip)) {
                        return;
                    }
                } elseif (isset(\MyAdmin\App::variables()->request['domain']) && trim(\MyAdmin\App::variables()->request['domain']) != '') {
                    $domain = trim(\MyAdmin\App::variables()->request['domain']);
                    $result = add_dns_domain($domain, $ip, null, ['source' => 'page']);
                    myadmin_log('dns', 'debug', "add_dns_domain($domain, $ip) = " . json_encode($result), __LINE__, __FILE__);
                    if (!is_null($result)) {
                        flash_message('info', $result['status_text'], 'dns_manager');
                    }
                } else {
                    flash_message('error', 'Domain name is required');
                }
                if (!$verifies && isset(\MyAdmin\App::variables()->request['domains']) && !in_array(trim(\MyAdmin\App::variables()->request['domains']), ['', 'Domain Names...'])) {
                    $domains = explode("\n", \MyAdmin\App::variables()->request['domains']);
                    foreach ($domains as $domain) {
                        $domain = trim($domain);
                        if ($domain != '') {
                            $result = add_dns_domain($domain, $ip, null, ['source' => 'bulk', 'network' => false]);
                            if (!is_null($result)) {
                                flash_message('error', $result['status_text']);
                            }
                        }
                    }
                }
            } else {
                // the adminlte layout prints the flash message unescaped inside a js string
                // (html: "{$error_msg}"), and request values are only pre-escaped for <>& (never
                // quotes or backslashes): echo just the ip shaped characters of the value, capped
                $shown_ip = \MyAdmin\App::variables()->request['ip'];
                $shown_ip = substr((string) preg_replace('/[^0-9A-Fa-f.:]/', '', is_string($shown_ip) ? $shown_ip : ''), 0, 64);
                flash_message('error', 'Invalid IP ' . $shown_ip);
            }
        }
    }
    if ($verifies) {
        add_output(crud_dns_manager_waiting((int) \MyAdmin\App::session()->account_id));
    }
    // echoed back into the add form's value="..." attributes: request values are only
    // pre-escaped for <>& (never quotes), so escape for the attribute here. double_encode
    // off so the pre-escaped entities are not escaped a second time
    $domain = \MyAdmin\App::variables()->request['domain'] ?? '';
    $ip = \MyAdmin\App::variables()->request['ip'] ?? '';
    $domain = htmlspecialchars(is_string($domain) ? $domain : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    $ip = htmlspecialchars(is_string($ip) ? $ip : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    $strClass = \MyAdmin\App::defaultTheme() == 'adminlte' ? 'btn-secondary btn-sm' : 'btn-default';
    if (\MyAdmin\App::defaultTheme() != 'adminlte') {
        $ip_icon = '<div class="input-group-btn">
			<button type="button" class="btn btn-default" aria-label="' . _('IP Address') . '" style="padding: 0px;"><img src="/images/myadmin/web-address.png" border="0" style="width: 32px;"></button>
		</div>';
        $domain_icon = '<div class="input-group-btn">
			<button type="button" class="btn btn-default" aria-label="' . _('Domain Name') . '" style="padding: 0px;"><img src="/images/myadmin/domain.png" border="0" style="width: 32px;"></button>
		</div>';
    } else {
        $ip_icon = '';
        $domain_icon = '';
    }
    // the add form posts to the same page (method=post) and carries the crud session
    // token so the write gate above can check it; '' when no session
    // helper is loaded, and the write then fails closed
    $csrf_token = function_exists('get_csrf') ? (string) get_csrf(Crud::CSRF_NAME) : '';
    Crud::init("select domains.id, domains.name, records.content from domains left join records on domains.id=records.domain_id and records.type='A' and (records.name=domains.name or records.name='')", 'pdns', 'sql', '/^account$/m')
        ->set_title(_('DNS Manager'))
        ->disable_delete()
        ->disable_edit()
        ->enable_labels()
        ->set_labels(['id' => _('ID'), 'name' => _('Domain Name'), 'content' => _('IP Address')])
        ->set_header('
<form method="post">
	<input type="hidden" name="choice" value="none.crud_dns_manager">
	<input type="hidden" name="new" value="1">
	<input type="hidden" name="csrf_token" value="' . htmlspecialchars($csrf_token, ENT_QUOTES) . '">
	<div class="row mb-4">
		<div class="col-md-2 col-md-offset-2 text-right">
			<div class="printer-hidden" style="vertical-align: middle;">
				<label style="margin-top: 5px;">' . _('Add Domain to DNS') . '</label>
			</div>
		</div>
		<div class="col-md-3">
			<div class="printer-hidden">
				<div class="input-group">
					' . $domain_icon . '
					<input class="form-control form-control-sm" aria-label="' . _('Domain Name') . '" placeholder="' . _('Domain like') . ' mycoolsite.com" name="domain" value="' . $domain . '">
				</div>
			</div>
		</div>
		<div class="col-md-3">
			<div class="printer-hidden">
				<div class="input-group">
					' . $ip_icon . '
					<input class="form-control form-control-sm" aria-label="' . _('IP Address') . '" placeholder="' . _('IP Address like') . ' 0.0.0.0" name="ip" value="' . $ip . '">
				</div>
			</div>
		</div>
		<div class="col-md-2">
			<div class="printer-hidden">
				<input class="form-control form-control-sm btn ' . $strClass . '" type="submit" value="' . _('Add DNS Entry') . '">
			</div>
		</div>
        <div class="col-md-4 offset-md-3">
			<div class="printer-hidden">
				<span class="text-muted text-body-secondary text-bold">Note: Specify the IP address and domain name that you want to map.</span>
			</div>
		</div>
	</div>
</form>
')
        ->add_row_button('none.dns_editor&edit=%id%', _('Edit DNS Records for this Domain'), 'primary', 'cog')
        ->add_row_button('none.dns_delete&id=%id%', _('Delete this Domain and its Records from DNS'), 'danger', 'trash')
        ->go();
}
