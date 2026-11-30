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

namespace local_leadademy;

use stdClass;

/**
 * Pipelines and their stages. A stage's outcome ('' open, won or lost) sets the status of deals in it.
 *
 * @package    local_leadademy
 * @copyright  2026 Biruh Alemnew <biruh@biruh.org>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pipelines {
    /** @var string Deals in this stage are won. */
    public const WON = 'won';
    /** @var string Deals in this stage are lost. */
    public const LOST = 'lost';

    /**
     * A pipeline by id.
     *
     * @param int $id
     * @param int $strictness
     * @return stdClass|null
     */
    public static function get(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_pipeline', ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * All pipelines, in order.
     *
     * @return stdClass[]
     */
    public static function all(): array {
        global $DB;
        return $DB->get_records('local_leadademy_pipeline', null, 'sortorder, id');
    }

    /**
     * Pipeline names for a menu.
     *
     * @return string[]
     */
    public static function menu(): array {
        return array_map(fn($p) => format_string($p->name), self::all());
    }

    /**
     * How many pipelines there can be.
     *
     * @return int 0 for no limit.
     */
    public static function max(): int {
        $hook = new hook\limits();
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        return $hook->get_max_pipelines();
    }

    /**
     * Whether another pipeline can be added.
     *
     * @return bool
     */
    public static function can_add(): bool {
        global $DB;
        $count = $DB->count_records('local_leadademy_pipeline');
        if (!$count) {
            // The first one is always allowed, also during install and upgrade, before hooks are asked.
            return true;
        }
        $max = self::max();
        return !$max || $count < $max;
    }

    /**
     * Stages of a pipeline, in order.
     *
     * @param int $pipelineid
     * @return stdClass[]
     */
    public static function stages(int $pipelineid): array {
        global $DB;
        return $DB->get_records('local_leadademy_stage', ['pipelineid' => $pipelineid], 'sortorder, id');
    }

    /**
     * A stage by id.
     *
     * @param int $id
     * @param int $strictness
     * @return stdClass|null
     */
    public static function stage(int $id, int $strictness = MUST_EXIST): ?stdClass {
        global $DB;
        return $DB->get_record('local_leadademy_stage', ['id' => $id], '*', $strictness) ?: null;
    }

    /**
     * Stages of every pipeline for a grouped menu.
     *
     * @return array Pipeline name => [stage id => stage name].
     */
    public static function stage_menu(): array {
        $menu = [];
        foreach (self::all() as $pipeline) {
            foreach (self::stages((int) $pipeline->id) as $stage) {
                $menu[format_string($pipeline->name)][$stage->id] = format_string($stage->name);
            }
        }
        return $menu;
    }

    /**
     * Stage names with their pipeline, for a flat menu.
     *
     * @return string[] Stage id => "Pipeline: stage".
     */
    public static function stage_flat_menu(): array {
        $menu = [];
        foreach (self::stage_menu() as $pipeline => $stages) {
            foreach ($stages as $id => $name) {
                $menu[$id] = $pipeline . ': ' . $name;
            }
        }
        return $menu;
    }

    /**
     * Create or change a pipeline and its stages.
     *
     * @param stdClass $data id, name, enrolonwon, stages (list of [id, name, probability, outcome]; empty names dropped).
     * @return int
     * @throws \moodle_exception When a new pipeline is over the limit.
     */
    public static function save(stdClass $data): int {
        global $DB;
        $now = time();
        $record = (object) ['name' => trim($data->name), 'enrolonwon' => (int) !empty($data->enrolonwon),
            'timemodified' => $now];
        if (!empty($data->id)) {
            $record->id = (int) $data->id;
            $DB->update_record('local_leadademy_pipeline', $record);
        } else {
            if (!self::can_add()) {
                throw new \moodle_exception('pipelinelimit', 'local_leadademy', '', self::max());
            }
            $record->timecreated = $now;
            $record->sortorder = (int) $DB->get_field_sql('SELECT MAX(sortorder) FROM {local_leadademy_pipeline}') + 1;
            $record->id = $DB->insert_record('local_leadademy_pipeline', $record);
        }
        $existing = self::stages((int) $record->id);
        $order = 0;
        foreach ($data->stages ?? [] as $stage) {
            $stage = (array) $stage;
            $name = trim((string) ($stage['name'] ?? ''));
            $stageid = (int) ($stage['id'] ?? 0);
            if ($name === '') {
                continue;
            }
            $row = (object) ['pipelineid' => $record->id, 'name' => $name, 'sortorder' => ++$order,
                'probability' => min(100, max(0, (int) ($stage['probability'] ?? 0))),
                'outcome' => in_array($stage['outcome'] ?? '', [self::WON, self::LOST], true) ? $stage['outcome'] : ''];
            if ($stageid && isset($existing[$stageid])) {
                $row->id = $stageid;
                $DB->update_record('local_leadademy_stage', $row);
                unset($existing[$stageid]);
            } else {
                $DB->insert_record('local_leadademy_stage', $row);
            }
        }
        // Stages left out are removed when no deal is in them.
        foreach ($existing as $stage) {
            if (!$DB->record_exists('local_leadademy_deal', ['stageid' => $stage->id])) {
                $DB->delete_records('local_leadademy_stage', ['id' => $stage->id]);
            }
        }
        // Deals follow their stage's outcome.
        foreach (self::stages((int) $record->id) as $stage) {
            $status = $stage->outcome ?: deals::OPEN;
            $DB->set_field_select(
                'local_leadademy_deal',
                'status',
                $status,
                'stageid = ? AND status <> ?',
                [$stage->id, $status]
            );
        }
        return (int) $record->id;
    }

    /**
     * Delete a pipeline with no deals.
     *
     * @param int $id
     * @throws \moodle_exception When it has deals.
     */
    public static function delete(int $id): void {
        global $DB;
        if ($DB->record_exists('local_leadademy_deal', ['pipelineid' => $id])) {
            throw new \moodle_exception('pipelinehasdeals', 'local_leadademy');
        }
        $DB->delete_records('local_leadademy_stage', ['pipelineid' => $id]);
        $DB->delete_records('local_leadademy_pipeline', ['id' => $id]);
    }

    /**
     * Add the first pipeline when there is none.
     */
    public static function create_default(): void {
        global $DB;
        if ($DB->record_exists('local_leadademy_pipeline', [])) {
            return;
        }
        $stages = [];
        foreach (
            [['stage_lead', 10, ''], ['stage_qualified', 30, ''], ['stage_proposal', 60, ''],
                ['stage_won', 100, self::WON], ['stage_lost', 0, self::LOST]] as [$string, $probability, $outcome]
        ) {
            $stages[] = ['name' => get_string($string, 'local_leadademy'), 'probability' => $probability, 'outcome' => $outcome];
        }
        self::save((object) ['name' => get_string('defaultpipeline', 'local_leadademy'), 'stages' => $stages]);
    }
}
