<?php

/*********************************************************************************
 *  This file is part of Sentrifugo-Modern.
 *  Copyright (C) 2026 Hablul.
 *
 *  Sentrifugo-Modern is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  Sentrifugo-Modern is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with Sentrifugo-Modern.  If not, see <http://www.gnu.org/licenses/>.
 *
 *
 ********************************************************************************/

/**
 * Schedule Model
 *
 * Manages Master Work Schedule patterns (`main_schedule`) and orchestrates
 * atomic synchronization of cycle slots (`main_schedule_slot`) and slot-to-shift
 * assignments (`map_schedule_slot_shift`).
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Schedule extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_schedule';

    /** @var string Surrogate Primary Key (SSOT II.2) */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted Work Schedules with optional filtering and pagination.
     *
     * @param int|null    $limit
     * @param int|null    $offset
     * @param string|null $search_val
     * @param string|null $search_str
     * @param int|null    $activeStatus
     * @return array
     */
    public function getAllRecords($limit = null, $offset = null, $search_val = null, $search_str = null, $activeStatus = null)
    {
        $select = $this->select()->where('isactive != ?', 5);

        if ($activeStatus !== null) {
            $select->where('isactive = ?', (int) $activeStatus);
        }

        $allowedCols = ['code', 'name', 'cycle_type', 'description'];
        if (!empty($search_val) && !empty($search_str) && in_array($search_val, $allowedCols, true)) {
            $select->where("{$search_val} LIKE ?", '%' . $search_str . '%');
        }

        $select->order('name ASC');

        if ($limit !== null) {
            $select->limit((int) $limit, (int) $offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Builds the DataGrid configuration payload for the Work Schedules index view.
     *
     * @param string      $sort
     * @param string      $by
     * @param int         $perPage
     * @param int         $pageNo
     * @param string      $searchData
     * @param string|null $call
     * @param string|null $dashboardcall
     * @return array
     */
    public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall)
    {
        $db            = $this->getAdapter();
        $searchClauses = [];
        $searchArray   = [];
        $allowedCols   = ['code', 'name', 'cycle_type', 'verified_text', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $searchClauses[] = $db->quoteInto('sch.isactive = ?', ($val === 'Active') ? 1 : 0);
                    } elseif ($key === 'verified_text') {
                        $searchClauses[] = $db->quoteInto('sch.is_verified = ?', ($val === 'Verified') ? 1 : 0);
                    } elseif ($key === 'cycle_type') {
                        $searchClauses[] = $db->quoteInto('sch.cycle_type = ?', $val);
                    } else {
                        $searchClauses[] = $db->quoteInto("sch.{$key} LIKE ?", '%' . $val . '%');
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = implode(' AND ', $searchClauses);

        $tableHeaders = [
            'action'        => 'Action',
            'code'          => 'Schedule Code',
            'name'          => 'Schedule Name',
            'cycle_type'    => 'Cycle Type',
            'cycle_summary' => 'Work / Rest Pattern',
            'effective_from' => 'Effective From',
            'verified_text' => 'State',
            'status_text'   => 'Status',
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'schedule',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Work Schedules',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'cycle_type' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''         => 'All',
                        'WEEKLY'   => 'WEEKLY',
                        'ROTATING' => 'ROTATING',
                        'DAILY'    => 'DAILY',
                        'MONTHLY'  => 'MONTHLY',
                        'FLEXIBLE' => 'FLEXIBLE',
                    ],
                ],
                'verified_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Verified' => 'Verified', 'Draft' => 'Draft'],
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    /**
     * Constructs the Zend_Db_Select query backing the Work Schedules DataGrid.
     *
     * @param string $sort
     * @param string $by
     * @param int    $pageNo
     * @param int    $perPage
     * @param string $searchQuery
     * @return Zend_Db_Select
     */
    public function getGridData($sort, $by, $pageNo, $perPage, $searchQuery = '')
    {
        // SSOT IV.20: Raw column qualification for chronological date sorting
        $sortMap = [
            'code'           => 'sch.code',
            'name'           => 'sch.name',
            'cycle_type'     => 'sch.cycle_type',
            'cycle_summary'  => 'sch.cycle_length_days',
            'effective_from' => 'sch.effective_from',
            'verified_text'  => 'sch.is_verified',
            'status_text'    => 'sch.isactive',
        ];
        $orderCol = $sortMap[$by] ?? 'sch.name';
        $orderDir = (strtoupper((string) $sort) === 'DESC') ? 'DESC' : 'ASC';

        $workCountExpr = "(SELECT COUNT(*) FROM main_schedule_slot slw WHERE slw.schedule_id = sch.id AND slw.is_working_day = 1 AND slw.isactive != 5)";
        $restCountExpr = "(SELECT COUNT(*) FROM main_schedule_slot slr WHERE slr.schedule_id = sch.id AND slr.is_working_day = 0 AND slr.isactive != 5)";

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['sch' => $this->_name], [
                'id'             => 'sch.id',
                'code'           => 'sch.code',
                'name'           => 'sch.name',
                'cycle_type'     => 'sch.cycle_type',
                'isactive'       => 'sch.isactive',
                'effective_from' => new Zend_Db_Expr("DATE_FORMAT(sch.effective_from, '%Y-%m-%d')"),
                'cycle_summary'  => new Zend_Db_Expr("CONCAT({$workCountExpr}, ' Work / ', {$restCountExpr}, ' Rest (', sch.cycle_length_days, 'd)')"),
                'verified_text'  => new Zend_Db_Expr("CASE WHEN sch.is_verified = 1 THEN 'Verified' ELSE 'Draft' END"),
                'status_text'    => new Zend_Db_Expr("CASE WHEN sch.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->where('sch.isactive != ?', 5);

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("{$orderCol} {$orderDir}")
            ->limitPage((int) $pageNo, (int) $perPage);

        return $select;
    }

    /**
     * Returns flat [id => name] pairs for dropdowns (SSOT VI.12).
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'name'])
            ->where('isactive != ?', 5)
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = ?', 1);
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted Work Schedule header record by ID.
     *
     * @param int $id
     * @return array|null
     */
    public function getRecordById($id)
    {
        $select = $this->select()
            ->where('id = ?', (int) $id)
            ->where('isactive != ?', 5);
        $row = $this->fetchRow($select);

        return $row ? $row->toArray() : null;
    }

    /**
     * Retrieves all cycle slots and their ordered shifts for a schedule.
     *
     * @param int $scheduleId
     * @return array
     */
    public function getSlotsWithShifts(int $scheduleId): array
    {
        $db = $this->getAdapter();

        $slotSelect = $db->select()
            ->from(['sl' => 'main_schedule_slot'], [
                'id',
                'day_index',
                'slot_label',
                'is_working_day',
            ])
            ->where('sl.schedule_id = ?', $scheduleId)
            ->where('sl.isactive != ?', 5)
            ->order('sl.day_index ASC');

        $slots = $db->fetchAll($slotSelect);
        if (empty($slots)) {
            return [];
        }

        $slotIds = array_map(static function ($s) {
            return (int) $s['id'];
        }, $slots);

        $shiftSelect = $db->select()
            ->from(['msss' => 'map_schedule_slot_shift'], [
                'schedule_slot_id',
                'shift_id',
                'shift_sequence',
            ])
            ->joinInner(['sh' => 'main_shift'], 'msss.shift_id = sh.id', [
                'shift_code'            => 'sh.code',
                'shift_name'            => 'sh.name',
                'start_time'            => 'sh.start_time',
                'end_time'              => 'sh.end_time',
                'is_overnight'          => 'sh.is_overnight',
                'is_flexible'           => 'sh.is_flexible',
                'expected_work_minutes' => 'sh.expected_work_minutes',
            ])
            ->joinInner(['tc' => 'main_time_category'], 'sh.time_category_id = tc.id', [
                'color_hex'     => 'tc.color_hex',
                'category_name' => 'tc.name',
            ])
            ->where('msss.schedule_slot_id IN (?)', $slotIds)
            ->where('msss.isactive != ?', 5)
            ->order(['msss.schedule_slot_id ASC', 'msss.shift_sequence ASC']);

        $shiftRows   = $db->fetchAll($shiftSelect);
        $shiftsBySlot = [];

        foreach ($shiftRows as $sr) {
            $sid = (int) $sr['schedule_slot_id'];
            $shiftsBySlot[$sid][] = [
                'shift_id'              => (int) $sr['shift_id'],
                'shift_sequence'        => (int) $sr['shift_sequence'],
                'code'                  => $sr['shift_code'],
                'name'                  => $sr['shift_name'],
                'start_time'            => substr((string) $sr['start_time'], 0, 5),
                'end_time'              => substr((string) $sr['end_time'], 0, 5),
                'is_overnight'          => (int) $sr['is_overnight'],
                'is_flexible'           => (int) $sr['is_flexible'],
                'expected_work_minutes' => (int) $sr['expected_work_minutes'],
                'color_hex'             => $sr['color_hex'],
                'category_name'         => $sr['category_name'],
            ];
        }

        $result = [];
        foreach ($slots as $slot) {
            $sid        = (int) $slot['id'];
            $slotShifts = $shiftsBySlot[$sid] ?? [];
            $shiftIds   = array_map(static function ($sh) {
                return (int) $sh['shift_id'];
            }, $slotShifts);

            $result[] = [
                'id'             => $sid,
                'day_index'      => (int) $slot['day_index'],
                'slot_label'     => $slot['slot_label'],
                'is_working_day' => (int) $slot['is_working_day'],
                'shift_ids'      => $shiftIds,
                'shifts'         => $slotShifts,
            ];
        }

        return $result;
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates a Work Schedule header record and returns its integer ID.
     *
     * @param array    $data
     * @param int|null $id
     * @return int
     */
    public function saveRecord(array $data, $id = null)
    {
        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;

        if (!empty($id)) {
            $data['modifiedby']   = $userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int) $id]);
            return (int) $id;
        }

        $data['createdby']   = $userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return (int) $this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a Work Schedule and its child slot/shift mappings after dependency checks.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse((int) $id)) {
            throw new Exception('Cannot delete this Work Schedule. It is currently assigned to one or more employees.');
        }

        $db     = $this->getAdapter();
        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;
        $now    = gmdate('Y-m-d H:i:s');

        $slotIds = $db->fetchCol(
            $db->select()->from('main_schedule_slot', 'id')->where('schedule_id = ?', (int) $id)
        );
        if (!empty($slotIds)) {
            $db->update(
                'map_schedule_slot_shift',
                ['isactive' => 5, 'modifiedby' => $userId, 'modifieddate' => $now],
                ['schedule_slot_id IN (?)' => $slotIds]
            );
        }

        $db->update(
            'main_schedule_slot',
            ['isactive' => 5, 'modifiedby' => $userId, 'modifieddate' => $now],
            ['schedule_id = ?' => (int) $id]
        );

        return $this->update(
            ['isactive' => 5, 'modifiedby' => $userId, 'modifieddate' => $now],
            ['id = ?' => (int) $id]
        );
    }

    /**
     * Toggles active/inactive status (1 / 0).
     *
     * @param int $id
     * @param int $status
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;

        $data = [
            'isactive'     => (int) $status,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ];

        return $this->update($data, ['id = ?' => (int) $id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Checks for duplicate code or name among non-deleted schedules.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        $allowed = ['code', 'name'];
        if (!in_array($field, $allowed, true)) {
            return null;
        }

        $select = $this->select()
            ->where("{$field} = ?", trim((string) $value))
            ->where('isactive != ?', 5);

        if ($excludeId) {
            $select->where('id != ?', (int) $excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * SSOT IV.5 Dependency Check: Verifies if schedule is assigned to employees.
     * Safely checks `main_emp_schedule` (refactored in Batch 2) without breaking Batch 1.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $cols = $db->describeTable('main_emp_schedule');
            if (isset($cols['schedule_id'])) {
                $select = $db->select()
                    ->from('main_emp_schedule', 'id')
                    ->where('schedule_id = ?', (int) $id)
                    ->where('isactive != ?', 5)
                    ->limit(1);
                return (bool) $db->fetchOne($select);
            }
        } catch (\Throwable $e) {
            // Legacy/pre-Batch-2 table schema does not reference new main_schedule.id
        }
        return false;
    }

    /* =================================================================================
     * GROUP 6: MASTER-DETAIL CHILD SYNCHRONIZATION
     * ================================================================================= */

    /**
     * Atomically synchronizes `main_schedule_slot` and `map_schedule_slot_shift`
     * against the submitted slots payload, respecting unique `(schedule_id, day_index)`
     * constraints (SSOT IV.21) and updating `main_schedule.is_verified`.
     *
     * @param int   $scheduleId
     * @param array $slotsPayload
     * @return void
     */
    public function syncScheduleSlots(int $scheduleId, array $slotsPayload): void
    {
        $db        = $this->getAdapter();
        $auth      = Zend_Auth::getInstance();
        $userId    = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;
        $now       = gmdate('Y-m-d H:i:s');
        $startedTx = !$db->getConnection()->inTransaction();

        if ($startedTx) {
            $db->beginTransaction();
        }

        try {
            $existingRows = $db->fetchAll(
                $db->select()
                    ->from('main_schedule_slot', ['id', 'day_index'])
                    ->where('schedule_id = ?', $scheduleId)
            );
            $existingByDay = [];
            foreach ($existingRows as $er) {
                $existingByDay[(int) $er['day_index']] = (int) $er['id'];
            }

            $keptDayIndices = [];
            $hasWorkingDay  = false;
            $allWorkingValid = true;

            foreach ($slotsPayload as $slotItem) {
                $dayIndex     = (int) ($slotItem['day_index'] ?? 0);
                $slotLabel    = trim((string) ($slotItem['slot_label'] ?? "Day {$dayIndex}"));
                $isWorkingDay = ((int) ($slotItem['is_working_day'] ?? 0) === 1) ? 1 : 0;
                $shiftIds     = isset($slotItem['shift_ids']) && is_array($slotItem['shift_ids'])
                    ? array_values(array_unique(array_filter(array_map('intval', $slotItem['shift_ids']))))
                    : [];

                if ($dayIndex < 1) {
                    continue;
                }

                $keptDayIndices[] = $dayIndex;

                if ($isWorkingDay === 1) {
                    $hasWorkingDay = true;
                    if (empty($shiftIds)) {
                        $allWorkingValid = false;
                    }
                } else {
                    $shiftIds = [];
                }

                if (isset($existingByDay[$dayIndex])) {
                    $slotId = $existingByDay[$dayIndex];
                    $db->update('main_schedule_slot', [
                        'slot_label'     => $slotLabel,
                        'is_working_day' => $isWorkingDay,
                        'isactive'       => 1,
                        'modifiedby'     => $userId,
                        'modifieddate'   => $now,
                    ], ['id = ?' => $slotId]);
                } else {
                    $db->insert('main_schedule_slot', [
                        'schedule_id'    => $scheduleId,
                        'day_index'      => $dayIndex,
                        'slot_label'     => $slotLabel,
                        'is_working_day' => $isWorkingDay,
                        'isactive'       => 1,
                        'createdby'      => $userId,
                        'createddate'    => $now,
                    ]);
                    $slotId = (int) $db->lastInsertId('main_schedule_slot');
                }

                // Clear and re-insert ordered shift mappings for this slot
                $db->delete('map_schedule_slot_shift', ['schedule_slot_id = ?' => $slotId]);
                $seq = 1;
                foreach ($shiftIds as $shiftId) {
                    $db->insert('map_schedule_slot_shift', [
                        'schedule_slot_id' => $slotId,
                        'shift_id'         => $shiftId,
                        'shift_sequence'   => $seq++,
                        'isactive'         => 1,
                        'createdby'        => $userId,
                        'createddate'      => $now,
                    ]);
                }
            }

            // Hard-delete surplus day_index slots omitted when cycle length shrinks (SSOT IV.21)
            $daysToRemove = array_diff(array_keys($existingByDay), $keptDayIndices);
            if (!empty($daysToRemove)) {
                $slotIdsToRemove = [];
                foreach ($daysToRemove as $dIdx) {
                    $slotIdsToRemove[] = $existingByDay[$dIdx];
                }
                $db->delete('main_schedule_slot', ['id IN (?)' => $slotIdsToRemove]);
            }

            $isVerified = ($hasWorkingDay && $allWorkingValid) ? 1 : 0;
            $this->update([
                'is_verified'  => $isVerified,
                'modifiedby'   => $userId,
                'modifieddate' => $now,
            ], ['id = ?' => $scheduleId]);

            if ($startedTx) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($startedTx && $db->getConnection()->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
