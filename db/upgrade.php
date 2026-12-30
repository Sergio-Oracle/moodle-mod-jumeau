<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Teacher's digital twin: database upgrades.
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin tables.
 *
 * @param int $oldversion Installed version.
 * @return bool
 */
function xmldb_jumeau_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026120700) {
        // Teacher's contact details (given by the twin only when a student asks).
        $table = new xmldb_table('jumeau');
        $field = new xmldb_field('contact', XMLDB_TYPE_CHAR, '300', null, null, null, null, 'transcript');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // Videos, audio recordings and images turned into text by the platform before indexing.
        $table = new xmldb_table('jumeau_doc');
        $field = new xmldb_field('mediajob', XMLDB_TYPE_CHAR, '40', null, null, null, null, 'documentid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026120700, 'jumeau');
    }

    if ($oldversion < 2026120800) {
        // Original media files also given to RAGFlow, followed apart from the text made by the platform.
        $table = new xmldb_table('jumeau_doc');
        $fields = [
            new xmldb_field('rawdocid', XMLDB_TYPE_CHAR, '64', null, null, null, null, 'mediajob'),
            new xmldb_field('rawstatus', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'rawdocid'),
            new xmldb_field('rawerror', XMLDB_TYPE_TEXT, null, null, null, null, null, 'rawstatus'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_mod_savepoint(true, 2026120800, 'jumeau');
    }

    if ($oldversion < 2026123000) {
        // Moodle agents (student, teacher, administrator) through the Moodle MCP server: off in every activity.
        $table = new xmldb_table('jumeau');
        $field = new xmldb_field('agents', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'completionminutes');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('jumeau_agent');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('role', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
            $table->add_field('refenc', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
            $table->add_field('ragsession', XMLDB_TYPE_CHAR, '64', null, null, null, null);
            $table->add_field('tokenid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('expires', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('usercm', XMLDB_INDEX_UNIQUE, ['userid', 'cmid']);
            $table->add_index('expires', XMLDB_INDEX_NOTUNIQUE, ['expires']);
            $dbman->create_table($table);
        }
        // The "Agents Jumeaux" web service is only created when the assistant is first used (optional feature).
        upgrade_mod_savepoint(true, 2026123000, 'jumeau');
    }

    if ($oldversion < 2026123002) {
        // The assistant keeps the conversation itself (the agent's own history carries progress notes).
        $table = new xmldb_table('jumeau_agent');
        $field = new xmldb_field('history', XMLDB_TYPE_TEXT, null, null, null, null, null, 'ragsession');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026123002, 'jumeau');
    }

    if ($oldversion < 2026123100) {
        // The twin may hand the person's Moodle requests to the assistant (option of the activity, off by default).
        $table = new xmldb_table('jumeau');
        $field = new xmldb_field('voiceagents', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'agents');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $table = new xmldb_table('jumeau_voice');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('cmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('keyhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
            $table->add_field('seq', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('expires', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_index('keyhash', XMLDB_INDEX_UNIQUE, ['keyhash']);
            $table->add_index('usercm', XMLDB_INDEX_NOTUNIQUE, ['userid', 'cmid']);
            $table->add_index('expires', XMLDB_INDEX_NOTUNIQUE, ['expires']);
            $dbman->create_table($table);
        }
        upgrade_mod_savepoint(true, 2026123100, 'jumeau');
    }

    return true;
}
