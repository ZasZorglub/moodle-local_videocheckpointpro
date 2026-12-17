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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Site licence settings.
 *
 * @package local_videocheckpointpro
 * @copyright 2026 Simple Solutions
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_videocheckpointpro', get_string('pluginname', 'local_videocheckpointpro'));
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_configtextarea(
            'local_videocheckpointpro/licence',
            get_string('licence', 'local_videocheckpointpro'),
            get_string('licence_desc', 'local_videocheckpointpro', \local_videocheckpointpro\local\licence::site_id($CFG->wwwroot)),
            '',
            PARAM_RAW_TRIMMED,
        ));
    }
    $ADMIN->add('localplugins', $settings);
}
