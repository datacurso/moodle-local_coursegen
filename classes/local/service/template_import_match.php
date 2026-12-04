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

namespace local_coursegen\local\service;

/**
 * Which template of a course an imported configuration most likely updates.
 *
 * A course can hold several templates, so importing a configuration over a course either creates a new template or
 * replaces one of them, and the person importing chooses. Each template of the course is compared with the
 * configuration by its name and by its structure (the behaviour of each section, what each activity does, the
 * instances and spaces it adds), and the closest one is suggested.
 *
 * @package    local_coursegen
 * @copyright  2026 Wilber Narvaez <https://datacurso.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_import_match {
    /** @var float The share of the structure two templates must have in common for one to be suggested for the other. */
    public const SIMILAR = 0.5;

    /**
     * The templates of the course, closest to the configuration first.
     *
     * @param int $courseid The course the configuration is imported over.
     * @param array $data A configuration read by {@see template_config_transfer::parse()}.
     * @param string $name The name the import gives the template, or empty for the one of the configuration.
     * @return array[] Each {id: int, name: string, samename: bool, similarity: float}, similarity from 0 to 1.
     */
    public static function candidates(int $courseid, array $data, string $name = ''): array {
        global $DB;

        $wanted = self::normalised($name !== '' ? $name : (string) ($data['template']['name'] ?? ''));
        $signature = self::signature($data);
        $candidates = [];
        foreach ($DB->get_records('local_coursegen_template', ['courseid' => $courseid], 'id', 'id, name') as $template) {
            $candidates[] = [
                'id' => (int) $template->id,
                'name' => (string) $template->name,
                'samename' => $wanted !== '' && self::normalised((string) $template->name) === $wanted,
                'similarity' => self::overlap($signature, self::signature(template_config_transfer::export((int) $template->id))),
            ];
        }
        usort($candidates, static function (array $a, array $b): int {
            return [$b['samename'], $b['similarity'], $a['id']] <=> [$a['samename'], $a['similarity'], $b['id']];
        });
        return $candidates;
    }

    /**
     * The template to suggest, or 0 to suggest a new one: the closest when it has the same name or much of the
     * same structure.
     *
     * @param array[] $candidates What {@see self::candidates()} returned.
     * @return int
     */
    public static function suggested(array $candidates): int {
        $best = $candidates[0] ?? null;
        if ($best === null || (!$best['samename'] && $best['similarity'] < self::SIMILAR)) {
            return 0;
        }
        return $best['id'];
    }

    /**
     * Everything that gives a configuration its shape, one string per part.
     *
     * @param array $data A configuration as {@see template_config_transfer::export()} writes it.
     * @return array<string,bool>
     */
    private static function signature(array $data): array {
        $parts = [];
        foreach ($data['sections'] ?? [] as $row) {
            $parts['s|' . $row['sectionnum'] . '|' . $row['behavior']] = true;
        }
        foreach ($data['activities'] ?? [] as $row) {
            $parts['a|' . $row['key'] . '|' . $row['action']] = true;
        }
        foreach ($data['instances'] ?? [] as $row) {
            $parts['i|' . $row['section'] . '|' . $row['source'] . '|' . self::normalised((string) $row['name'])] = true;
        }
        foreach ($data['spaces'] ?? [] as $row) {
            $parts['p|' . $row['section'] . '|' . $row['after'] . '|' . $row['modname']] = true;
        }
        return $parts;
    }

    /**
     * The share of two structures they have in common, from 0 (nothing) to 1 (the same).
     *
     * @param array<string,bool> $one
     * @param array<string,bool> $other
     * @return float
     */
    private static function overlap(array $one, array $other): float {
        $all = count($one + $other);
        if ($all === 0) {
            return 0.0;
        }
        return count(array_intersect_key($one, $other)) / $all;
    }

    /**
     * A name as it is compared: trimmed, lower case and with its spaces collapsed.
     *
     * @param string $name
     * @return string
     */
    private static function normalised(string $name): string {
        return \core_text::strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }
}
