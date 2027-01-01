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
 * Shift Model
 *
 * Manages reusable daily work shift templates (`main_shift`), including overnight
 * windows, flexible core hours, break rules, and attendance tolerances.
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Shift extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_shift';

    /** @var string Surrogate Primary Key (SSOT II.2) */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Returns active shifts joined with Time Category metadata for visual schedule pickers.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getAllActiveWithCategory($activeOnly = true)
    {
        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['s' => $this->_name], [
                'id',
                'time_category_id',
                'code',
                'name',
                'start_time',
                'end_time',
                'is_overnight',
                'is_flexible',
                'core_start_time',
                'core_end_time',
                'expected_work_minutes',
                'break_minutes',
                'is_paid_break',
            ])
            ->joinInner(['tc' => 'main_time_category'], 's.time_category_id = tc.id', [
                'category_code' => 'tc.code',
                'category_name' => 'tc.name',
                'color_hex'     => 'tc.color_hex',
            ])
            ->where('s.isactive != ?', 5)
            ->order('s.name ASC');

        if ($activeOnly) {
            $select->where('s.isactive = ?', 1);
        }

        return $this->getAdapter()->fetchAll($select);
    }

    /**
     * Retrieves all non-deleted shifts with optional filtering and pagination.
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

        $allowedCols = ['code', 'name', 'description'];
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
     * Builds the DataGrid configuration payload for the Work Shifts index view.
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
        $allowedCols   = ['code', 'name', 'category_name', 'shift_type_text', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $searchClauses[] = $db->quoteInto('s.isactive = ?', ($val === 'Active') ? 1 : 0);
                    } elseif ($key === 'category_name') {
                        $searchClauses[] = $db->quoteInto('tc.name LIKE ?', '%' . $val . '%');
                    } elseif ($key === 'shift_type_text') {
                        if ($val === 'Overnight') {
                            $searchClauses[] = 's.is_overnight = 1';
                        } elseif ($val === 'Flexible') {
                            $searchClauses[] = 's.is_flexible = 1';
                        } elseif ($val === 'Standard') {
                            $searchClauses[] = 's.is_overnight = 0 AND s.is_flexible = 0';
                        }
                    } else {
                        $searchClauses[] = $db->quoteInto("s.{$key} LIKE ?", '%' . $val . '%');
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = implode(' AND ', $searchClauses);

        $tableHeaders = [
            'action'          => 'Action',
            'code'            => 'Shift Code',
            'name'            => 'Shift Name',
            'category_name'   => 'Time Category',
            'window_text'     => 'Shift Window',
            'expected_text'   => 'Expected Hours',
            'shift_type_text' => 'Mode',
            'status_text'     => 'Status',
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        $catModel = new Default_Model_Timecategory();
        $catPairs = $catModel->getPairs(true);
        $catFilterData = ['' => 'All'];
        foreach ($catPairs as $catName) {
            $catFilterData[$catName] = $catName;
        }

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'shift',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Work Shifts',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'category_name' => [
                    'type'        => 'select',
                    'filter_data' => $catFilterData,
                ],
                'shift_type_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Standard' => 'Standard', 'Flexible' => 'Flexible', 'Overnight' => 'Overnight'],
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    /**
     * Constructs the Zend_Db_Select query backing the DataGrid.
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
        $sortMap = [
            'code'            => 's.code',
            'name'            => 's.name',
            'category_name'   => 'tc.name',
            'window_text'     => 's.start_time',
            'expected_text'   => 's.expected_work_minutes',
            'shift_type_text' => 's.is_overnight',
            'status_text'     => 's.isactive',
        ];
        $orderCol = $sortMap[$by] ?? 's.name';
        $orderDir = (strtoupper((string) $sort) === 'DESC') ? 'DESC' : 'ASC';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['s' => $this->_name], [
                'id'              => 's.id',
                'code'            => 's.code',
                'name'            => 's.name',
                'isactive'        => 's.isactive',
                'window_text'     => new Zend_Db_Expr("CONCAT(TIME_FORMAT(s.start_time, '%H:%i'), ' - ', TIME_FORMAT(s.end_time, '%H:%i'), CASE WHEN s.is_overnight = 1 THEN ' (+1d)' ELSE '' END)"),
                'expected_text'   => new Zend_Db_Expr("CONCAT(FORMAT(s.expected_work_minutes / 60, 2), ' hrs')"),
                'shift_type_text' => new Zend_Db_Expr("CASE WHEN s.is_overnight = 1 AND s.is_flexible = 1 THEN 'Overnight / Flex' WHEN s.is_overnight = 1 THEN 'Overnight' WHEN s.is_flexible = 1 THEN 'Flexible' ELSE 'Standard' END"),
                'status_text'     => new Zend_Db_Expr("CASE WHEN s.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['tc' => 'main_time_category'], 's.time_category_id = tc.id', [
                'category_name' => 'tc.name',
            ])
            ->where('s.isactive != ?', 5);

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
     * SSOT IV.6: Returns flat [id => name] pairs filtered by Time Category.
     *
     * @param int  $timeCategoryId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByTimecategory(int $timeCategoryId, $activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'name'])
            ->where('time_category_id = ?', $timeCategoryId)
            ->where('isactive != ?', 5)
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = ?', 1);
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted shift record by primary key.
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

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates a Shift record.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     */
    public function saveRecord(array $data, $id = null)
    {
        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;

        if (!empty($id)) {
            $data['modifiedby']   = $userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int) $id]);
            return 'update';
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
     * Soft-deletes a Shift after verifying it is not assigned to any active schedule slots.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse((int) $id)) {
            throw new Exception('Cannot delete this Work Shift. It is currently assigned to one or more active Work Schedules.');
        }

        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;

        $data = [
            'isactive'     => 5,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ];

        return $this->update($data, ['id = ?' => (int) $id]);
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
     * Checks for duplicate code or name among non-deleted shifts.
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
     * SSOT IV.5 Dependency Check: Verifies if shift is used by active Work Schedules.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from(['msss' => 'map_schedule_slot_shift'], ['shift_id'])
                ->joinInner(['sl' => 'main_schedule_slot'], 'msss.schedule_slot_id = sl.id', [])
                ->joinInner(['sch' => 'main_schedule'], 'sl.schedule_id = sch.id', [])
                ->where('msss.shift_id = ?', (int) $id)
                ->where('msss.isactive != ?', 5)
                ->where('sl.isactive != ?', 5)
                ->where('sch.isactive != ?', 5)
                ->limit(1);

            return (bool) $db->fetchOne($select);
        } catch (\Throwable $e) {
            error_log('Shift Dependency Check Error: ' . $e->getMessage());
            return true;
        }
    }
}
