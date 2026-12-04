<?php
/**
 * CRUD System
 * @author Joe Huss <detain@interserver.net>
 * @copyright 2025
 * @package MyAdmin
 * @category Admin
 */

namespace MyCrud;

/**
 * the crud over the records of one powerdns zone (crud_dns_editor). an edit is not the
 * generic column update: the powerdns plugin writes it, so a record saved here is checked
 * like one saved from the dns editor or the api.
 *
 * - name, type, content, ttl and prio go through update_dns_record() (validate_input(),
 *   the ordername and auth columns, the soa serial);
 * - disabled goes through set_dns_record_disabled() (0 or 1, the soa serial);
 * - domain_id, ordername and auth are shown but not editable: a record does not move to
 *   another zone here, and the plugin sets ordername and auth with every save.
 *
 * add and delete are the parent's handlers, which write nothing.
 */
class DnsRecordCrud extends Crud
{
    /** the columns update_dns_record() writes, all posted by the edit form */
    public const PLUGIN_FIELDS = ['name', 'type', 'content', 'ttl', 'prio'];

    /** the columns shown but never written here */
    public const READ_ONLY_FIELDS = ['domain_id', 'ordername', 'auth'];

    /** @var int the zone (domains.id) every edit is written to, 0 until set */
    public $dns_domain_id = 0;

    /**
     * names the zone whose records the list shows; edits are written to it only.
     * also makes domain_id, ordername and auth read-only in the edit form.
     *
     * @param int $domain_id domains.id
     * @return $this
     */
    public function set_dns_domain_id($domain_id)
    {
        $this->dns_domain_id = (int) $domain_id;
        foreach (self::READ_ONLY_FIELDS as $field) {
            $this->disable_field($field);
        }
        return $this;
    }

    /**
     * writes one posted record through the powerdns plugin. answers like the parent's
     * handler: 'ok<br>updated', or the reason it was not saved.
     *
     * @return bool
     */
    public function ajax_edit_handler()
    {
        if ($this->edit_row == false) {
            echo 'Editing Disabled';
            return false;
        }
        if (!$this->authorize_write('edit')) {
            return false;
        }
        if ($this->dns_domain_id <= 0) {
            $this->log("refused crud {$this->choice} edit: no zone was set (set_dns_domain_id())", __LINE__, __FILE__, 'warning');
            echo 'Editing Disabled';
            return false;
        }
        $key = $this->primary_key !== '' ? $this->primary_key : 'id';
        $record_id = $_POST[$key] ?? null;
        if ((!is_string($record_id) && !is_int($record_id)) || preg_match('/^[1-9][0-9]{0,18}$/D', (string) $record_id) !== 1) {
            $this->log("refused crud {$this->choice} edit with no valid record id", __LINE__, __FILE__, 'warning');
            echo 'There was nothing to update';
            return false;
        }
        $values = [];
        $missing = [];
        foreach (self::PLUGIN_FIELDS as $field) {
            $value = $_POST[$field] ?? null;
            if (is_int($value)) {
                $value = (string) $value;
            }
            if (!is_string($value)) {
                $missing[] = $field;
                continue;
            }
            $values[$field] = $value;
        }
        if (count($missing) > 0) {
            echo 'There was an error with validation:<br>'.$this->escape_html('Missing or invalid '.implode(', ', $missing));
            return false;
        }
        // the form posts a stored value that is not valid utf-8 with U+FFFD in place of each
        // bad byte (see unchanged_substituted_fields()); saving that would replace the bytes
        foreach ($values as $field => $value) {
            if (strpos($value, self::UTF8_REPLACEMENT_CHAR) !== false) {
                $this->log("refused crud {$this->choice} edit of record {$record_id}: {$field} holds U+FFFD", __LINE__, __FILE__, 'warning');
                echo _('This row cannot be edited here.');
                return false;
            }
        }
        // checked before anything is written, so a bad value never leaves half an edit saved.
        // '' is a NULL column posted back: left as it is
        $disabled = $_POST['disabled'] ?? '';
        if (is_int($disabled)) {
            $disabled = (string) $disabled;
        }
        if (!is_string($disabled) || !in_array($disabled, ['', '0', '1'], true)) {
            echo 'There was an error with validation:<br>'.$this->escape_html('Disabled must be 0 or 1.');
            return false;
        }
        $error = '';
        if (!function_exists('update_dns_record')) {
            function_requirements('update_dns_record');
        }
        if (!update_dns_record($this->dns_domain_id, (int) $record_id, $values['name'], $values['content'], $values['type'], $values['ttl'], $values['prio'], $error)) {
            echo 'There was an error with validation:<br>'.$this->escape_html($error);
            return false;
        }
        if ($disabled !== '') {
            if (!function_exists('set_dns_record_disabled')) {
                function_requirements('set_dns_record_disabled');
            }
            if (!set_dns_record_disabled($this->dns_domain_id, (int) $record_id, $disabled, $error, $this->admin === true)) {
                echo 'The record was saved, but its disabled setting was not:<br>'.$this->escape_html($error);
                return false;
            }
        }
        echo 'ok';
        echo '<br>updated';
        return true;
    }
}
