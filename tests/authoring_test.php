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
 * Test advanced checkpoint access with ephemeral, site-bound licences.
 *
 * @package local_videocheckpointpro
 * @copyright 2026 Simple Solutions
 * @license https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_videocheckpointpro;

use local_videocheckpointpro\local\licence;
use mod_videocheckpoint\local\question_access;

/**
 * Test the entitlement shared by the editor and AI.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(licence::class)]
final class authoring_test extends \advanced_testcase {
    /**
     * Test paid, trial and expired credentials without contacting an AI provider.
     */
    public function test_advanced_access(): void {
        global $CFG;
        $this->resetAfterTest();
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $CFG->local_videocheckpointpro_publickey = openssl_pkey_get_details($key)['key'];
        foreach (['trial', 'paid', 'expired'] as $state) {
            $start = time() - DAYSECS;
            $payload = json_encode([
                'version' => 1,
                'product' => 'local_videocheckpointpro',
                'site' => licence::site_id($CFG->wwwroot),
                'type' => $state === 'trial' ? 'trial' : 'paid',
                'plan' => 'starter',
                'start' => $start,
                'end' => $state === 'expired' ? time() - 1 : licence::trial_end($start),
            ], JSON_THROW_ON_ERROR);
            $this->assertTrue(openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256));
            set_config('licence', base64_encode($payload) . '.' . base64_encode($signature), 'local_videocheckpointpro');
            $this->assertSame($state !== 'expired', question_access::enabled());
            $this->assertSame($state !== 'expired', local\checkpoint_ai::is_enabled());
        }
    }
}
