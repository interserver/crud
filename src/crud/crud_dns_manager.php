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
    if ($authorized) {
        function_requirements('validIp');
        function_requirements('add_dns_domain');
        if (isset(\MyAdmin\App::variables()->request['ip'])) {
            if (validIp(\MyAdmin\App::variables()->request['ip'])) {
                $ip = trim(\MyAdmin\App::variables()->request['ip']);
                if (isset(\MyAdmin\App::variables()->request['domain']) && trim(\MyAdmin\App::variables()->request['domain']) != '') {
                    $domain = trim(\MyAdmin\App::variables()->request['domain']);
                    $result = add_dns_domain($domain, $ip);
                    myadmin_log('dns', 'debug', "add_dns_domain($domain, $ip) = " . json_encode($result), __LINE__, __FILE__);
                    if (!is_null($result)) {
                        flash_message('info', $result['status_text'], 'dns_manager');
                    }
                } else {
                    flash_message('error', 'Domain name is required');
                }
                if (isset(\MyAdmin\App::variables()->request['domains']) && !in_array(trim(\MyAdmin\App::variables()->request['domains']), ['', 'Domain Names...'])) {
                    $domains = explode("\n", \MyAdmin\App::variables()->request['domains']);
                    foreach ($domains as $domain) {
                        $domain = trim($domain);
                        if ($domain != '') {
                            $result = add_dns_domain($domain, $ip);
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
