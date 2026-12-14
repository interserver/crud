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
 * crud_pending_vps_list()
 * @return void
 */
function crud_pending_vps_list()
{
    // service_uuid: the hostname's "View VPS" link names the vps by its uuid (use_uuid_links()),
    // since core refuses view_vps?id=<id> once its ALLOW_LINKING_BY_ID is off
    Crud::init("select vps.vps_id, vps_masters.vps_name, repeat_invoices_cost, vps_hostname, vps_status, services_name, vps_comment, account_value as maxmind_score, repeat_invoices_date, bin_to_uuid(vps.vps_uuid) as service_uuid from vps left join vps_masters on vps_server=vps_masters.vps_id left join services on services_id=vps.vps_type left join accounts on accounts.account_id=vps_custid left join accounts_ext on accounts_ext.account_id=vps_custid left join repeat_invoices on repeat_invoices_id=vps_invoice where vps_status='pending' and account_key='maxmind_score' and account_status='active' and account_value + 0.0 >= 2.5", 'vps')
        ->set_title(_('Pending Virtual Private Servers (VPS)'))
        // list only: an edit keyed by the vps id resolved to vps_masters and renamed the host server
        ->disable_edit()
        ->use_uuid_links()
        ->go();
}
