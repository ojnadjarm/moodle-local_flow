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
 * Applies planned writes, undoes them, turns a flow off.
 *
 * @package    local_flow
 * @copyright  2026 Oscar Nadjar <oscar.nadjar@gmail.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_flow\service;

use local_flow\model\flow;
use local_flow\store\flow_repository;
use local_flow\store\owned_ledger;
use local_flow\store\revision_repository;
use local_flow\write\planned_write;
use local_flow\write\shared_target;
use local_flow\write\writer_registry;

/**
 * One transaction per apply: re-check each target, write, record the revision and what the flow owns.
 */
final class applier {
    /** @var bool True while the applier writes, so drift observers ignore its own changes. */
    private static bool $writing = false;

    /**
     * Builds the applier.
     *
     * @param writer_registry $writers Target writers
     * @param flow_repository $flows Flow tables
     * @param revision_repository $revisions Revisions
     * @param owned_ledger $ledger Owned ledger
     */
    public function __construct(
        /** @var writer_registry Writers. */
        private readonly writer_registry $writers,
        /** @var flow_repository Flows. */
        private readonly flow_repository $flows = new flow_repository(),
        /** @var revision_repository Revisions. */
        private readonly revision_repository $revisions = new revision_repository(),
        /** @var owned_ledger Ledger. */
        private readonly owned_ledger $ledger = new owned_ledger(),
    ) {
    }

    /**
     * Saves the flow and applies its planned writes; conflicts and targets changed since planning are skipped.
     *
     * @param flow $flow Flow to save
     * @param planned_write[] $writes Planned writes
     * @param int $userid User
     * @param string $summary Plain words for history
     * @return array{flow: flow, revisionid: int, applied: string[], skipped: string[]}
     */
    public function apply(flow $flow, array $writes, int $userid, string $summary): array {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $flow = $this->flows->save($flow, $userid);
        $items = [];
        $skipped = [];
        foreach ($writes as $write) {
            $writer = $this->writers->get($write->kind);
            $current = $writer->current($write->targetid);
            if ($write->conflict || $write->refused !== '' || !$writer->same($current, $write->before)) {
                $skipped[] = $write->label;
                continue;
            }
            if (!$this->write($writer, $write->targetid, $write->after)) {
                $skipped[] = $write->label;
                continue;
            }
            $after = $writer->current($write->targetid);
            $items[] = ['kind' => $write->kind, 'targetid' => $write->targetid, 'before' => $current, 'after' => $after,
                'label' => $write->label];
        }
        $revisionid = $items ? $this->revisions->add($flow->id, $userid, $summary, $items) : 0;
        foreach ($items as $item) {
            $writer = $this->writers->get($item['kind']);
            $prior = $this->ledger->get($flow->id, $item['kind'], $item['targetid'])?->ownerdata ?? [];
            $owned = $writer->owned_after($item['before'], $item['after'], $prior);
            $this->record($flow->id, $item['kind'], $item['targetid'], $item['after'], $revisionid, $owned);
        }
        $transaction->allow_commit();
        if ($items) {
            $this->event('flow_applied', $flow, $revisionid, count($items));
        }
        return ['flow' => $flow, 'revisionid' => $revisionid, 'applied' => array_column($items, 'label'),
            'skipped' => $skipped];
    }

    /**
     * Undoes the last applied revision; targets changed since are skipped.
     *
     * @param flow $flow Flow
     * @param int $userid User
     * @return array{revisionid: int, applied: string[], skipped: string[]}
     */
    public function undo(flow $flow, int $userid): array {
        global $DB;
        $last = $this->revisions->last_applied($flow->id);
        if (!$last) {
            return ['revisionid' => 0, 'applied' => [], 'skipped' => []];
        }
        $transaction = $DB->start_delegated_transaction();
        $items = [];
        $skipped = [];
        foreach (array_reverse($this->revisions->items($last->id)) as $item) {
            if (!$this->writers->has($item->kind)) {
                $skipped[] = $item->kind . ' ' . $item->targetid;
                continue;
            }
            $writer = $this->writers->get($item->kind);
            $current = $writer->current((int) $item->targetid);
            $shared = $writer instanceof shared_target;
            $back = $shared ? $writer->undone($current, $item->databefore, $item->dataafter) : $item->databefore;
            if ($shared ? $writer->same($current, $back) : !$writer->same($current, $item->dataafter)) {
                $skipped[] = $item->kind . ' ' . $item->targetid;
                continue;
            }
            if (!$this->write($writer, (int) $item->targetid, $back)) {
                $skipped[] = $item->kind . ' ' . $item->targetid;
                continue;
            }
            $now = $writer->current((int) $item->targetid);
            $items[] = ['kind' => $item->kind, 'targetid' => (int) $item->targetid, 'before' => $current, 'after' => $now];
        }
        $this->revisions->mark_undone($last->id);
        $revisionid = $items ? $this->revisions->add(
            $flow->id,
            $userid,
            get_string('undosummary', 'local_flow', $last->summary),
            $items
        ) : 0;
        if ($revisionid) {
            $this->revisions->mark_undone($revisionid);
        }
        foreach ($items as $item) {
            $owned = $this->ledger->get($flow->id, $item['kind'], $item['targetid']);
            if ($owned) {
                $left = $this->writers->get($item['kind'])->owned_left($item['after'], $owned->ownerdata);
                $this->record($flow->id, $item['kind'], $item['targetid'], $item['after'], (int) $owned->revisionid, $left);
            }
        }
        $transaction->allow_commit();
        $this->event('flow_undone', $flow, $revisionid, count($items));
        return ['revisionid' => $revisionid, 'applied' => array_column($items, 'targetid'), 'skipped' => $skipped];
    }

    /**
     * Removes what the flow wrote and still owns; objects changed by hand since are left and listed.
     *
     * @param flow $flow Flow
     * @param int $userid User
     * @param string $summary Plain words for history
     * @param callable|null $only fn(\stdClass owned row): bool, null for all
     * @return array{revisionid: int, applied: string[], skipped: string[]}
     */
    public function remove_owned(flow $flow, int $userid, string $summary, ?callable $only = null): array {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $items = [];
        $skipped = [];
        foreach ($this->ledger->all($flow->id) as $owned) {
            if (($only && !$only($owned)) || !$this->writers->has($owned->kind)) {
                continue;
            }
            $writer = $this->writers->get($owned->kind);
            $current = $writer->current((int) $owned->targetid);
            $changed = $writer instanceof shared_target
                ? !$writer->owned_left($current, $owned->ownerdata)
                : sha1((string) $current) !== $owned->datahash;
            if ($changed) {
                $skipped[] = $owned->kind . ' ' . $owned->targetid;
                continue;
            }
            $new = $writer->without_owned((int) $owned->targetid, $current, $owned->ownerdata);
            if (!$this->write($writer, (int) $owned->targetid, $new)) {
                $skipped[] = $owned->kind . ' ' . $owned->targetid;
                continue;
            }
            $items[] = ['kind' => $owned->kind, 'targetid' => (int) $owned->targetid, 'before' => $current,
                'after' => $writer->current((int) $owned->targetid)];
            $this->ledger->disown($flow->id, $owned->kind, (int) $owned->targetid);
        }
        $revisionid = $items ? $this->revisions->add($flow->id, $userid, $summary, $items) : 0;
        if ($revisionid) {
            $this->revisions->mark_undone($revisionid);
        }
        $transaction->allow_commit();
        return ['revisionid' => $revisionid, 'applied' => array_column($items, 'targetid'), 'skipped' => $skipped];
    }

    /**
     * Whether the applier is writing right now.
     *
     * @return bool
     */
    public static function writing(): bool {
        return self::$writing;
    }

    /**
     * Writes one state, flagged as the applier's own; false when Moodle refuses it.
     *
     * @param \local_flow\write\target_writer $writer Writer
     * @param int $targetid Target id
     * @param string|null $data State
     * @return bool
     */
    private function write(\local_flow\write\target_writer $writer, int $targetid, ?string $data): bool {
        self::$writing = true;
        try {
            $writer->write($targetid, $data);
            return true;
        } catch (\moodle_exception $e) {
            if ($e instanceof \dml_exception) {
                throw $e;
            }
            return false;
        } finally {
            self::$writing = false;
        }
    }

    /**
     * Records or drops ownership of a target.
     *
     * @param int $flowid Flow id
     * @param string $kind Kind
     * @param int $targetid Target id
     * @param string|null $state State now
     * @param int $revisionid Revision
     * @param array $owned Owner data, empty = not owned
     */
    private function record(int $flowid, string $kind, int $targetid, ?string $state, int $revisionid, array $owned): void {
        if ($owned) {
            $this->ledger->own($flowid, $kind, $targetid, sha1((string) $state), $revisionid, $owned);
        } else {
            $this->ledger->disown($flowid, $kind, $targetid);
        }
    }

    /**
     * Triggers a flow event.
     *
     * @param string $name Event class name
     * @param flow $flow Flow
     * @param int $revisionid Revision
     * @param int $count Writes
     */
    private function event(string $name, flow $flow, int $revisionid, int $count): void {
        $class = '\\local_flow\\event\\' . $name;
        $class::create(['objectid' => $flow->id, 'context' => \context::instance_by_id($flow->contextid),
            'other' => ['revisionid' => $revisionid, 'count' => $count]])->trigger();
    }
}
