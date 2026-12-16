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
 * Dependency rules of the plugin.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Path flow never names the Mooblox plugin, and the pure layers touch no Moodle state.
 */
#[CoversClass(\local_flow\model\flow::class)]
final class rule_test extends \advanced_testcase {
    /**
     * Rule violations under a directory, as "file: reason" lines.
     *
     * @param string $dir Plugin root
     * @return string[]
     */
    public static function violations(string $dir): array {
        $consumer = 'local_' . 'mooblox';
        $pure = '#[\\\\/]classes[\\\\/](model|template)[\\\\/]#';
        $forbidden = '/(\$DB\b|\$CFG\b|\bglobal\s|\\\\core[_\\\\]|\\\\context\b|\\\\moodle_|get_string\(|\\\\html_writer)/';
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = $file->getPathname();
            if (preg_match('#[\\\\/](node_modules|\.git|vendor)[\\\\/]#', $path) || !$file->isFile()) {
                continue;
            }
            if (!preg_match('/\.(php|js|ts|svelte|mustache|xml|json)$/', $path)) {
                continue;
            }
            $code = file_get_contents($path);
            if (stripos($code, $consumer) !== false || stripos($code, 'local/' . 'mooblox') !== false) {
                $found[] = $path . ': names the Mooblox plugin';
            }
            if (preg_match($pure, $path) && preg_match($forbidden, $code, $m)) {
                $found[] = $path . ': pure layer uses ' . $m[1];
            }
        }
        return $found;
    }

    /**
     * The plugin as shipped keeps both rules.
     */
    public function test_plugin_keeps_the_rules(): void {
        $this->assertSame([], self::violations(dirname(__DIR__)));
    }

    /**
     * A planted import of the consumer and a planted $DB in the model are caught.
     */
    public function test_planted_violations_fail(): void {
        $dir = make_request_directory();
        mkdir($dir . '/classes/model', 0777, true);
        file_put_contents($dir . '/classes/thing.php', "<?php\nuse local_" . "mooblox\\world_builder;\n");
        file_put_contents($dir . '/classes/model/bad.php', "<?php\nfunction f() { global \$DB; }\n");
        $found = self::violations($dir);
        $this->assertCount(2, $found);
        $this->assertStringContainsString('names the Mooblox plugin', $found[0] . $found[1]);
        $this->assertStringContainsString('pure layer uses', $found[0] . $found[1]);
    }
}
