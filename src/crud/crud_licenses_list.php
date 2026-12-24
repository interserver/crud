<?php
/**
 * Licenses List
 * @author Joe Huss <detain@interserver.net>
 * @copyright 2025
 * @package MyAdmin
 * @category Licenses
 */
use \MyCrud\Crud;

/**
 * Displays a list of all the License's available to your current session
 *
 * @return void
 */
function crud_licenses_list()
{
    //add_output(alert('TODO', 'Get the Paid check working with pagination updates'));
    $module = 'licenses';
    $settings = \get_module_settings($module);
    page_title($settings['TITLE'].' List');
    // paid and invoice date come from the license's latest charge: the newest charge invoice
    // (type 1) raised by its own licenses repeat invoice (the repeat_invoices row the cost
    // comes from), of the licenses module and of the license's account. every check is in
    // the max() subquery, so a newer invoice of another account or module can neither show
    // nor hide it, and a license with no charge of its own gets no paid flag and no date.
    // these are the checks of core's native licenses list
    // (\MyAdmin\Api\ServiceListHandler::STATEMENTS['licenses']). the subquery's invoices
    // takes no alias: get_tables_from_query() reads the columns of every table explain names,
    // and an alias is no table. the old join took any invoice whose invoices_extra was the
    // license's license_invoice, of any module and any account.
    Crud::init("select {$settings['PREFIX']}_id, {$settings['PREFIX']}_hostname, {$settings['PREFIX']}_ip, services_name, CONCAT(repeat_invoices_currency, ' ', repeat_invoices_cost) as cost, {$settings['PREFIX']}_status, invoices_paid, invoices_date, bin_to_uuid({$settings['TABLE']}.{$settings['PREFIX']}_uuid) as service_uuid from {$settings['TABLE']} left join repeat_invoices on repeat_invoices_id={$settings['PREFIX']}_invoice and repeat_invoices_module='{$module}' left join invoices on invoices.invoices_id=(select max(invoices_id) from invoices where invoices_type=1 and invoices_extra=repeat_invoices.repeat_invoices_id and invoices_module='{$module}' and invoices_custid={$settings['TABLE']}.{$settings['PREFIX']}_custid) left join services on services_id={$settings['PREFIX']}_type", $module)
        ->set_limit_custid_role('list_all')
        ->set_order($settings['PREFIX'].'_status', 'asc')
        ->set_title($settings['TITLE'].' List')
        ->add_header_button(\MyAdmin\App::defaultTheme() == 'adminlte' ? \MyAdmin\App::link('index.php', 'choice=none.order_'.$settings['PREFIX']) : \MyAdmin\App::link('index.php', 'choice=none.buy_'.$settings['PREFIX'].'3'), 'Deploy', 'primary', 'cloud-upload-alt', 'Deploy '.$settings['TITLE'], 'client')
        ->add_title_search_button([[$settings['PREFIX'].'_status','=','active']], 'Active', 'info active')
        ->add_title_search_button([[$settings['PREFIX'].'_status','in',['pending','pending-setup','pend-approval']]], 'Pending', 'info')
        ->add_title_search_button([[$settings['PREFIX'].'_status','in',['canceled','expired']]], 'Expired', 'info')
        ->add_title_search_button([], 'All', 'info')
        ->add_filter('invoices_paid', ['1' => '<i class="fa fa-fw fa-check"></i>', '2' => '<i class="fa fa-fw fa-times"></i>'], 'simple')
        ->disable_delete()
        ->disable_edit()
        ->enable_fluid_container()
        // link this list's rows by their service_uuid instead of their sequential id.
        // both forms load the same page, and a row with no usable uuid keeps linking by id.
        ->use_uuid_links()
        ->add_row_button('none.view_'.$settings['PREFIX'].($module == 'webhosting' ? (\MyAdmin\App::ima() == 'admin' ? '' : '4') : '').'&%uuid%', 'View '.$settings['TITLE'], 'primary', 'cog')
        ->go();
}
