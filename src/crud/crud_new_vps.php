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
 * crud_new_vps()
 * @return void
 */
function crud_new_vps()
{
    // service_uuid: the hostname's "View VPS" link names the vps by its uuid (use_uuid_links()),
    // since core refuses view_vps?id=<id> once its ALLOW_LINKING_BY_ID is off
    Crud::init("select vps_id, vps_hostname, vps_status, repeat_invoices_description as package, account_lid as owner, concat(extract(HOUR FROM timediff(now(), repeat_invoices_date)), ' hours') as age, bin_to_uuid(vps.vps_uuid) as service_uuid from vps left join accounts on account_id=vps_custid left join repeat_invoices on repeat_invoices_id=vps_invoice where repeat_invoices_id is not null and datediff(now(), repeat_invoices_date) < 1", 'vps')
        ->set_title(_('Newest VPS Signups'))
        // list only (an edit could only reach vps/accounts by a vps id that is not their key)
        ->disable_edit()
        ->use_uuid_links()
        ->go();
}
