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
 * Empschedule Model
 *
 * Manages effective-dated employee-to-schedule assignments (`main_emp_schedule`),
 * staggered rotating crew offsets, timezone overrides, and date-overlap validation.
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empschedule extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_emp_schedule';

    /** @var string Surrogate Primary Key (BIGINT UNSIGNED per SSOT II.2) */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted employee schedule assignments with optional filtering.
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

        $allowedCols = ['description', 'start_date', 'end_date'];
        if (!empty($search_val) && !empty($search_str) && in_array($search_val, $allowedCols, true)) {
            $select->where("{$search_val} LIKE ?", '%' . $search_str . '%');
        }

        $select->order(['start_date DESC', 'id DESC']);

        if ($limit !== null) {
            $select->limit((int) $limit, (int) $offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Returns active employees formatted as [id => 'Full Name (Code)'] for dropdowns.
     *
     * @return array
     */
    public function getEmployeePairs(): array
    {
        $db     = $this->getAdapter();
        $select = $db->select()
            ->from('main_employee', [
                'id',
                'label' => new Zend_Db_Expr("CASE WHEN code IS NOT NULL AND code != '' THEN CONCAT(userfullname, ' (', code, ')') ELSE userfullname END"),
            ])
            ->where('isactive = ?', 1)
            ->order('userfullname ASC');

        return $db->fetchPairs($select);
    }

    /**
     * Builds the DataGrid configuration payload for Employee Schedules.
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
        $allowedCols   = ['employee_name', 'schedule_name', 'cycle_type', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $searchClauses[] = $db->quoteInto('mes.isactive = ?', ($val === 'Active') ? 1 : 0);
                    } elseif ($key === 'employee_name') {
                        $searchClauses[] = $db->quoteInto('e.userfullname LIKE ?', '%' . $val . '%');
                    } elseif ($key === 'schedule_name') {
                        $searchClauses[] = $db->quoteInto('sch.name LIKE ?', '%' . $val . '%');
                    } elseif ($key === 'cycle_type') {
                        $searchClauses[] = $db->quoteInto('sch.cycle_type = ?', $val);
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = implode(' AND ', $searchClauses);

        $tableHeaders = [
            'action'             => 'Action',
            'employee_name'      => 'Employee',
            'schedule_name'      => 'Work Schedule',
            'cycle_type'         => 'Cycle Type',
            'cycle_start_offset' => 'Offset (d)',
            'start_date'         => 'Start Date',
            'end_date_text'      => 'End Date',
            'status_text'        => 'Status',
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empschedule',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Schedules',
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
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    /**
     * Constructs the Zend_Db_Select query backing the Employee Schedules DataGrid.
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
        // SSOT IV.20: Qualify raw columns for chronological date sorting
        $sortMap = [
            'employee_name'      => 'e.userfullname',
            'schedule_name'      => 'sch.name',
            'cycle_type'         => 'sch.cycle_type',
            'cycle_start_offset' => 'mes.cycle_start_offset',
            'start_date'         => 'mes.start_date',
            'end_date_text'      => 'mes.end_date',
            'status_text'        => 'mes.isactive',
        ];
        $orderCol = $sortMap[$by] ?? 'e.userfullname';
        $orderDir = (strtoupper((string) $sort) === 'DESC') ? 'DESC' : 'ASC';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['mes' => $this->_name], [
                'id'                 => 'mes.id',
                'cycle_start_offset' => 'mes.cycle_start_offset',
                'start_date'         => new Zend_Db_Expr("DATE_FORMAT(mes.start_date, '%Y-%m-%d')"),
                'end_date_text'      => new Zend_Db_Expr("COALESCE(DATE_FORMAT(mes.end_date, '%Y-%m-%d'), 'Ongoing')"),
                'isactive'           => 'mes.isactive',
                'status_text'        => new Zend_Db_Expr("CASE WHEN mes.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['e' => 'main_employee'], 'mes.employee_id = e.id', [
                'employee_name' => 'e.userfullname',
            ])
            ->joinInner(['sch' => 'main_schedule'], 'mes.schedule_id = sch.id', [
                'schedule_name' => 'sch.name',
                'cycle_type'    => 'sch.cycle_type',
            ])
            ->where('mes.isactive != ?', 5);

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("{$orderCol} {$orderDir}")
            ->limitPage((int) $pageNo, (int) $perPage);

        return $select;
    }

    /**
     * Returns flat [id => label] pairs for all active assignments.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db     = $this->getAdapter();
        $select = $db->select()
            ->from(['mes' => $this->_name], [
                'id',
                'label' => new Zend_Db_Expr("CONCAT(e.userfullname, ' - ', sch.name, ' (', mes.start_date, ')')"),
            ])
            ->joinInner(['e' => 'main_employee'], 'mes.employee_id = e.id', [])
            ->joinInner(['sch' => 'main_schedule'], 'mes.schedule_id = sch.id', [])
            ->where('mes.isactive != ?', 5)
            ->order(['e.userfullname ASC', 'mes.start_date DESC']);

        if ($activeOnly) {
            $select->where('mes.isactive = ?', 1);
        }

        return $db->fetchPairs($select);
    }

    /**
     * SSOT IV.6: Returns flat [id => schedule_name (dates)] pairs filtered by employee.
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee(int $employeeId, $activeOnly = true)
    {
        $db     = $this->getAdapter();
        $select = $db->select()
            ->from(['mes' => $this->_name], [
                'id',
                'label' => new Zend_Db_Expr("CONCAT(sch.name, ' (', mes.start_date, ' to ', COALESCE(mes.end_date, 'Ongoing'), ')')"),
            ])
            ->joinInner(['sch' => 'main_schedule'], 'mes.schedule_id = sch.id', [])
            ->where('mes.employee_id = ?', $employeeId)
            ->where('mes.isactive != ?', 5)
            ->order('mes.start_date DESC');

        if ($activeOnly) {
            $select->where('mes.isactive = ?', 1);
        }

        return $db->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted assignment record by primary key.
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
     * Returns active timezone pairs [id => 'name (offset)'] for optional overrides.
     *
     * @return array
     */
    public function getTimezonePairs(): array
    {
        $db     = $this->getAdapter();
        $select = $db->select()
            ->from('main_timezone', [
                'id',
                'label' => new Zend_Db_Expr("CASE WHEN offset_value IS NOT NULL AND offset_value != '' THEN CONCAT(name, ' (', offset_value, ')') ELSE name END"),
            ])
            ->where('isactive = ?', 1)
            ->order('name ASC');

        return $db->fetchPairs($select);
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates an employee schedule assignment record.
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
     * Soft-deletes an employee schedule assignment after dependency check.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse((int) $id)) {
            throw new Exception('Cannot delete this schedule assignment. It is linked to locked attendance records.');
        }

        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;

        return $this->update([
            'isactive'     => 5,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int) $id]);
    }

    /**
     * Toggles active/inactive status (1 / 0) with overlap safety when re-activating.
     *
     * @param int $id
     * @param int $status
     * @return int
     * @throws Exception
     */
    public function toggleStatus($id, $status)
    {
        $statusInt = (int) $status;
        if ($statusInt === 1) {
            $rec = $this->getRecordById((int) $id);
            if ($rec) {
                $conflict = $this->checkDateOverlap((int) $rec['employee_id'], $rec['start_date'], $rec['end_date'], (int) $id);
                if ($conflict) {
                    throw new Exception("Cannot reactivate: overlaps with '{$conflict['schedule_name']}' ({$conflict['start_date']} to {$conflict['end_date_label']}).");
                }
            }
        }

        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;

        return $this->update([
            'isactive'     => $statusInt,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int) $id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Detects any active assignment overlapping [startDate, endDate ?? 9999-12-31]
     * for the same employee.
     *
     * @param int         $employeeId
     * @param string      $startDate
     * @param string|null $endDate
     * @param int|null    $excludeId
     * @return array|null
     */
    public function checkDateOverlap(int $employeeId, string $startDate, ?string $endDate, ?int $excludeId = null): ?array
    {
        $db         = $this->getAdapter();
        $effNewEnd  = !empty($endDate) ? $endDate : '9999-12-31';

        $select = $db->select()
            ->from(['mes' => $this->_name], [
                'id',
                'start_date',
                'end_date',
                'end_date_label' => new Zend_Db_Expr("COALESCE(mes.end_date, 'Ongoing')"),
            ])
            ->joinInner(['sch' => 'main_schedule'], 'mes.schedule_id = sch.id', [
                'schedule_name' => 'sch.name',
            ])
            ->where('mes.employee_id = ?', $employeeId)
            ->where('mes.isactive = ?', 1)
            ->where('mes.start_date <= ?', $effNewEnd)
            ->where("COALESCE(mes.end_date, '9999-12-31') >= ?", $startDate)
            ->limit(1);

        if (!empty($excludeId)) {
            $select->where('mes.id != ?', $excludeId);
        }

        $row = $db->fetchRow($select);
        return $row ?: null;
    }

    /**
     * Standard duplicate check helper (SSOT IV.7).
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        $allowed = ['employee_id', 'start_date'];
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
     * SSOT IV.5 Dependency Check (hook ready for Batch 7 attendance ledger).
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        return false;
    }
}
