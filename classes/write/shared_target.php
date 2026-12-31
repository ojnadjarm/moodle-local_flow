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
 * A target several paths write to, each its own part.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\write;

/**
 * State is a JSON map: a path takes back only the keys it wrote, whatever other paths did to the target since.
 */
abstract class shared_target implements target_writer {
    /**
     * The state now with one write taken back; keys changed since then stay.
     *
     * @param string|null $current State now
     * @param string|null $before State before the write
     * @param string|null $after State after the write
     * @return string
     */
    public function undone(?string $current, ?string $before, ?string $after): string {
        [$now, $old, $new] = array_map(fn($data) => (array) json_decode((string) $data, true), [$current, $before, $after]);
        foreach (array_keys($old + $new) as $key) {
            $mine = ($old[$key] ?? null) !== ($new[$key] ?? null) && ($now[$key] ?? null) === ($new[$key] ?? null);
            if ($mine && isset($old[$key])) {
                $now[$key] = $old[$key];
            } else if ($mine) {
                unset($now[$key]);
            }
        }
        ksort($now);
        return json_encode((object) $now);
    }
}
