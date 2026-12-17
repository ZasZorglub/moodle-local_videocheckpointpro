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
 * Disposable Moodle integration test setup.
 *
 * @package local_videocheckpointpro
 * @copyright 2026 Simple Solutions
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.MoodleInternal -- Standalone tool guarded before Moodle bootstrap.
if (__DIR__ !== '/tmp/vcpro-moodle') {
    exit(1);
}

unset($CFG);
global $CFG;
$CFG = new stdClass();
$CFG->dbtype = 'pgsql';
$CFG->dblibrary = 'native';
$CFG->dbhost = 'db';
$CFG->dbname = 'vcpro';
$CFG->dbuser = 'vcpro';
$CFG->dbpass = 'qa-disposable-password';
$CFG->prefix = 'mdl_';
$CFG->dboptions = ['dbport' => '', 'dbsocket' => '', 'dbpersist' => false];
$CFG->wwwroot = getenv('VCPRO_WWWROOT') ?: 'http://127.0.0.1:8081';
$CFG->slasharguments = false;
$CFG->dataroot = '/tmp/vcpro-data';
$CFG->directorypermissions = 02777;
$CFG->phpunit_prefix = 'tst_';
$CFG->phpunit_dataroot = '/tmp/vcpro-phpunit';
$CFG->noemailever = true;

require_once(__DIR__ . '/lib/setup.php');
