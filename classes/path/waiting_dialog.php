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

/**
 * A teacher's say on who waits for their turn, in the Edit enrolment dialog.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\path;

/**
 * The question the Participants page's Edit enrolment dialog cannot ask: Moodle shows a learner who waits for their turn as
 * suspended already, so here a teacher says whether they stay out when it comes.
 */
final class waiting_dialog {
    /** @var string Form field. */
    private const FIELD = 'local_flow_keepout';

    /**
     * Runs the dialog's two web services with the question added; every other call is left to Moodle.
     *
     * @param \stdClass $function Web service
     * @param array $params Its parameters, in order
     * @return mixed Its result, false when it is not ours
     */
    public static function run(\stdClass $function, array $params): mixed {
        $locks = new lock_enrolment();
        if ($function->name === 'core_get_fragment' && [$params[0], $params[1]] === ['enrol', 'user_enrolment_form']) {
            // Moodle's own first: it checks access and sets up the page.
            $reply = call_user_func_array([$function->classname, $function->methodname], $params);
            $args = array_column($params[3], 'value', 'name');
            $turn = $locks->turn((int) ($args['ueid'] ?? 0));
            if ($turn) {
                parse_str((string) json_decode($args['formdata'] ?? ''), $sent);
                $reply['html'] = self::ask($reply['html'], $turn['path'], (bool) ($sent[self::FIELD] ?? $turn['out']));
            }
            return $reply;
        } else if ($function->name === 'core_enrol_submit_user_enrolment_form') {
            parse_str($params[0], $sent);
            if (isset($sent[self::FIELD])) {
                $reply = call_user_func_array([$function->classname, $function->methodname], $params);
                if ($reply['result'] && $locks->turn((int) $sent['ue'])) {
                    $locks->keep_out((int) $sent['ue'], (bool) $sent[self::FIELD]);
                }
                return $reply;
            }
        }
        return false;
    }

    /**
     * The dialog with the question under its status.
     *
     * @param string $html Dialog
     * @param string $path Path name
     * @param bool $out Kept out
     * @return string
     */
    private static function ask(string $html, string $path, bool $out): string {
        global $OUTPUT;
        $question = $OUTPUT->render_from_template('local_flow/waiting_dialog', ['field' => self::FIELD, 'out' => $out,
            'path' => format_string($path, true, ['escape' => false])]);
        $at = strpos($html, '<div id="fitem_id_timestart"') ?: strrpos($html, '</form>');
        return substr_replace($html, $question, $at, 0);
    }
}
