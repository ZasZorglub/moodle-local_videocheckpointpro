<?php
// This file is part of Moodle - https://moodle.org/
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

namespace local_videocheckpointpro\local;

/**
 * Licence and provider boundary for AI checkpoint generation.
 *
 * @package    local_videocheckpointpro
 * @copyright  2026 Simple Solutions
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class checkpoint_ai {
    /**
     * Whether this site has an active paid or trial licence within its limits.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        $claims = licence::current_claims();
        $state = licence::state($claims, time(), $claims ? plans::count_users() : 0);
        return in_array($state, ['paid', 'trial'], true);
    }

    /**
     * Sends a checkpoint prompt through the Moodle AI subsystem.
     *
     * @param \context_module $context Video Checkpoint activity context.
     * @param string $prompt Transcript and instructions.
     * @return string Raw generated content.
     */
    public static function generate(\context_module $context, string $prompt): string {
        global $USER;
        require_capability('mod/videocheckpoint:managequestions', $context);
        if (!self::is_enabled()) {
            throw new \moodle_exception('aiprorequired', 'mod_videocheckpoint');
        }
        $action = new \core_ai\aiactions\generate_text(
            contextid: $context->id,
            userid: $USER->id,
            prompttext: $prompt,
        );
        $response = \core\di::get(\core_ai\manager::class)->process_action($action);
        if (!$response->get_success()) {
            throw new \moodle_exception('aigenerationfailed', 'mod_videocheckpoint', '', $response->get_errormessage());
        }
        return (string)($response->get_response_data()['generatedcontent'] ?? '');
    }
}
