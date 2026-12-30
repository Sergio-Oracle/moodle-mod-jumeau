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
 * Site settings: the Jumeaux platform (twins, conversations) and the RAGFlow engine (course documents).
 *
 * @package    mod_jumeau
 * @copyright  2026 UN-CHK
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $hint = function (string $name): string {
        $last = (string) get_config('mod_jumeau', $name . 'hint');
        return $last !== '' ? ' ' . get_string('keyhint', 'mod_jumeau', $last) : '';
    };

    $settings->add(new admin_setting_heading(
        'mod_jumeau/platform',
        get_string('settings_platform', 'mod_jumeau'),
        get_string('settings_platform_desc', 'mod_jumeau')
    ));
    $settings->add(new \mod_jumeau\admin\setting_url(
        'mod_jumeau/jumeauxurl',
        get_string('jumeauxurl', 'mod_jumeau'),
        get_string('jumeauxurl_desc', 'mod_jumeau'),
        '',
        PARAM_URL
    ));
    $settings->add(new \mod_jumeau\admin\setting_key(
        'mod_jumeau/jumeauxkey',
        get_string('jumeauxkey', 'mod_jumeau'),
        get_string('jumeauxkey_desc', 'mod_jumeau') . $hint('jumeauxkey'),
        ''
    ));

    $settings->add(new admin_setting_heading(
        'mod_jumeau/rag',
        get_string('settings_rag', 'mod_jumeau'),
        get_string('settings_rag_desc', 'mod_jumeau')
    ));
    $settings->add(new \mod_jumeau\admin\setting_url(
        'mod_jumeau/ragflowurl',
        get_string('ragflowurl', 'mod_jumeau'),
        get_string('ragflowurl_desc', 'mod_jumeau'),
        '',
        PARAM_URL
    ));
    $settings->add(new \mod_jumeau\admin\setting_key(
        'mod_jumeau/ragflowkey',
        get_string('ragflowkey', 'mod_jumeau'),
        get_string('ragflowkey_desc', 'mod_jumeau') . $hint('ragflowkey'),
        ''
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_jumeau/reuseprovider',
        get_string('reuseprovider', 'mod_jumeau'),
        get_string('reuseprovider_desc', 'mod_jumeau'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'mod_jumeau/extensions',
        get_string('extensions', 'mod_jumeau'),
        get_string('extensions_desc', 'mod_jumeau'),
        \mod_jumeau\config::DEFAULT_EXTENSIONS
    ));
    $settings->add(new admin_setting_configtext(
        'mod_jumeau/mediaextensions',
        get_string('mediaextensions', 'mod_jumeau'),
        get_string('mediaextensions_desc', 'mod_jumeau'),
        \mod_jumeau\config::DEFAULT_MEDIA_EXTENSIONS
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_jumeau/rawmedia',
        get_string('rawmedia', 'mod_jumeau'),
        get_string('rawmedia_desc', 'mod_jumeau'),
        1
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_jumeau/indexlinks',
        get_string('indexlinks', 'mod_jumeau'),
        get_string('indexlinks_desc', 'mod_jumeau'),
        1
    ));
    $settings->add(new admin_setting_configtext(
        'mod_jumeau/minimagekb',
        get_string('minimagekb', 'mod_jumeau'),
        get_string('minimagekb_desc', 'mod_jumeau'),
        20,
        PARAM_INT,
        5
    ));
    $settings->add(new admin_setting_configtext(
        'mod_jumeau/maxmediamb',
        get_string('maxmediamb', 'mod_jumeau'),
        get_string('maxmediamb_desc', 'mod_jumeau'),
        500,
        PARAM_INT,
        5
    ));
    $settings->add(new admin_setting_configtext(
        'mod_jumeau/maxfilemb',
        get_string('maxfilemb', 'mod_jumeau'),
        get_string('maxfilemb_desc', 'mod_jumeau'),
        100,
        PARAM_INT,
        5
    ));
    $settings->add(new admin_setting_configtext(
        'mod_jumeau/maxuploads',
        get_string('maxuploads', 'mod_jumeau'),
        get_string('maxuploads_desc', 'mod_jumeau'),
        3,
        PARAM_INT,
        5
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_jumeau/includehidden',
        get_string('includehidden', 'mod_jumeau'),
        get_string('includehidden_desc', 'mod_jumeau'),
        0
    ));
    $settings->add(new admin_setting_configcheckbox(
        'mod_jumeau/includerestricted',
        get_string('includerestricted', 'mod_jumeau'),
        get_string('includerestricted_desc', 'mod_jumeau'),
        0
    ));
    // Moodle agents: RAGFlow agents using the Moodle MCP server's tools with the rights of the person who asks.
    $settings->add(new admin_setting_heading(
        'mod_jumeau/agentsheading',
        get_string('settings_agents', 'mod_jumeau'),
        get_string('settings_agents_desc', 'mod_jumeau') . \mod_jumeau\agents::status_html()
    ));
    $settings->add(new admin_setting_configtext(
        'mod_jumeau/mcpurl',
        get_string('mcpurl', 'mod_jumeau'),
        get_string('mcpurl_desc', 'mod_jumeau'),
        '',
        PARAM_URL
    ));
    $settings->add(new \mod_jumeau\admin\setting_secret_encrypted(
        'mod_jumeau/mcpkey',
        get_string('mcpkey', 'mod_jumeau'),
        get_string('mcpkey_desc', 'mod_jumeau') . $hint('mcpkey'),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        'mod_jumeau/mcpiprestriction',
        get_string('mcpiprestriction', 'mod_jumeau'),
        get_string('mcpiprestriction_desc', 'mod_jumeau'),
        '',
        PARAM_TEXT
    ));
    foreach (\mod_jumeau\agents::ROLES as $role) {
        $settings->add(new admin_setting_configtext(
            'mod_jumeau/agent_' . $role,
            get_string('agent_' . $role, 'mod_jumeau'),
            get_string('agent_desc', 'mod_jumeau'),
            '',
            PARAM_ALPHANUMEXT
        ));
    }
}
