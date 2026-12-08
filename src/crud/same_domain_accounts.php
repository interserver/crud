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
 * same_domain_accounts()
 * @return false|void
 */
function same_domain_accounts()
{
    // admin only: the query is over accounts, which has no *_custid column for
    // limit_custid to filter on, so it lists every account on the domain
    function_requirements('has_acl');
    if (\MyAdmin\App::ima() != 'admin' || !has_acl('view_customer')) {
        dialog(_('Not Admin'), _('Not Admin or you lack the permissions to view this page.'));
        return false;
    }
    // id= is the account id or (with core's uuid helpers) the account uuid. a bare (int)
    // read a uuid as the number it starts with ('0196bd0a-...' is account 196), and core's
    // resolver also refuses a typed integer once ALLOW_LINKING_BY_ID is off
    $requested = \MyAdmin\App::variables()->request['id'] ?? '';
    if (is_scalar($requested)) {
        $requested = trim((string) $requested);
    }
    if (function_exists('resolve_account_id')) {
        $id = (int) resolve_account_id($requested);
    } else {
        $id = (is_string($requested) && ctype_digit($requested)) ? (int) $requested : 0;
    }
    if ($id <= 0) {
        dialog(_('Invalid Customer'), _('Invalid or missing customer id'));
        return false;
    }
    $ref = function_exists('account_ref') ? account_ref($id) : (string) $id;
    Crud::init("select account_id,account_lid,account_status from accounts where account_lid like (select concat('%',substring(account_lid, locate('@', account_lid))) from accounts where account_id={$id})")
        ->set_title(_('Accounts matching the').' @domain.com '._('of client').' '.$id)
        ->disable_delete()
        ->disable_edit()
        ->enable_fluid_container()
        // the row's customer as core's account_ref() names them (Crud::ACCOUNT_REF_FIELD): once
        // core's ALLOW_LINKING_BY_ID is off edit_customer refuses customer=<account_id>
        ->add_row_button('none.edit_customer&customer=%account_ref%', _('Edit Customer'), 'primary', 'user')
        ->set_extra_url_args('&id='.rawurlencode($ref))
        ->go();
}
