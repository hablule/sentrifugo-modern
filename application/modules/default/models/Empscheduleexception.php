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
 * Empscheduleexception Model
 *
 * Manages single-date employee schedule overrides (`main_emp_schedule_exception`)
 * supporting shift overrides, rest-day swaps, and compensatory working days.
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empscheduleexception extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_emp_schedule_exception';

    /** @var string Surrogate Primary Key (BIGINT UNSIGNED per SSOT II.2) */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted schedule exceptions with optional filtering.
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

        $allowedCols = ['exception_type', 'reason', 'description'];
        if (!empty($search_val) && !empty($search_str) && in_array($search_val, $allowedCols, true)) {
            $select->where("{$search_val} LIKE ?", '%' . $search_str . '%');
        }

        $select->order(['exception_date DESC', 'id DESC']);

        if ($limit !== null) {
            $select->limit((int) $limit, (int) $offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Builds the DataGrid configuration payload for Schedule Exceptions.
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
        $allowedCols   = ['employee_name', 'exception_type', 'reason', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $searchClauses[] = $db->quoteInto('mese.isactive = ?', ($val === 'Active') ? 1 : 0);
                    } elseif ($key === 'employee_name') {
                        $searchClauses[] = $db->quoteInto('e.userfullname LIKE ?', '%' . $val . '%');
                    } elseif ($key === 'exception_type') {
                        $searchClauses[] = $db->quoteInto('mese.exception_type = ?', $val);
                    } else {
                        $searchClauses[] = $db->quoteInto("mese.{$key} LIKE ?", '%' . $val . '%');
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = implode(' AND ', $searchClauses);

        $tableHeaders = [
            'action'         => 'Action',
            'employee_name'  => 'Employee',
            'exception_date' => 'Exception Date',
            'exception_type' => 'Override Type',
            'shift_label'    => 'Assigned Shift',
            'reason'         => 'Reason',
            'status_text'    => 'Status',
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empscheduleexception',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Schedule Exceptions',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'exception_type' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''               => 'All',
                        'SHIFT_OVERRIDE' => 'Shift Override',
                        'REST_DAY'       => 'Rest Day',
                        'WORKING_DAY'    => 'Working Day',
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
     * Constructs the Zend_Db_Select query backing the Schedule Exceptions DataGrid.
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
        // SSOT IV.20: Qualify raw date column for chronological sorting
        $sortMap = [
            'employee_name'  => 'e.userfullname',
            'exception_date' => 'mese.exception_date',
            'exception_type' => 'mese.exception_type',
            'shift_label'    => 'sh.code',
            'reason'         => 'mese.reason',
            'status_text'    => 'mese.isactive',
        ];
        $orderCol = $sortMap[$by] ?? 'mese.exception_date';
        $orderDir = (strtoupper((string) $sort) === 'ASC') ? 'ASC' : 'DESC';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['mese' => $this->_name], [
                'id'             => 'mese.id',
                'exception_date' => new Zend_Db_Expr("DATE_FORMAT(mese.exception_date, '%Y-%m-%d')"),
                'exception_type' => 'mese.exception_type',
                'reason'         => 'mese.reason',
                'isactive'       => 'mese.isactive',
                'shift_label'    => new Zend_Db_Expr("COALESCE(CONCAT(sh.code, ' (', TIME_FORMAT(sh.start_time, '%H:%i'), '-', TIME_FORMAT(sh.end_time, '%H:%i'), ')'), 'Rest / Off Day')"),
                'status_text'    => new Zend_Db_Expr("CASE WHEN mese.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['e' => 'main_employee'], 'mese.employee_id = e.id', [
                'employee_name' => 'e.userfullname',
            ])
            ->joinLeft(['sh' => 'main_shift'], 'mese.shift_id = sh.id', [])
            ->where('mese.isactive != ?', 5);

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("{$orderCol} {$orderDir}")
            ->limitPage((int) $pageNo, (int) $perPage);

        return $select;
    }

    /**
     * Returns flat [id => label] pairs for exceptions.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db     = $this->getAdapter();
        $select = $db->select()
            ->from(['mese' => $this->_name], [
                'id',
                'label' => new Zend_Db_Expr("CONCAT(e.userfullname, ' - ', mese.exception_date, ' (', mese.exception_type, ')')"),
            ])
            ->joinInner(['e' => 'main_employee'], 'mese.employee_id = e.id', [])
            ->where('mese.isactive != ?', 5)
            ->order('mese.exception_date DESC');

        if ($activeOnly) {
            $select->where('mese.isactive = ?', 1);
        }

        return $db->fetchPairs($select);
    }

    /**
     * SSOT IV.6: Returns flat [id => label] pairs filtered by employee.
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee(int $employeeId, $activeOnly = true)
    {
        $db     = $this->getAdapter();
        $select = $db->select()
            ->from($this->_name, [
                'id',
                'label' => new Zend_Db_Expr("CONCAT(exception_date, ' - ', exception_type)"),
            ])
            ->where('employee_id = ?', $employeeId)
            ->where('isactive != ?', 5)
            ->order('exception_date DESC');

        if ($activeOnly) {
            $select->where('isactive = ?', 1);
        }

        return $db->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted schedule exception by primary key.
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
     * Inserts or updates a schedule exception record.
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
     * Soft-deletes a schedule exception after dependency checks.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse((int) $id)) {
            throw new Exception('Cannot delete this Schedule Exception. It is referenced by locked attendance records.');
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

        return $this->update([
            'isactive'     => (int) $status,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int) $id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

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
        $allowed = ['exception_date'];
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
     * Enforces uniqueness of (employee_id, exception_date) among non-deleted records
     * matching the generated `active_marker` unique constraint.
     *
     * @param int      $employeeId
     * @param string   $exceptionDate
     * @param int|null $excludeId
     * @return bool
     */
    public function checkDuplicateDate(int $employeeId, string $exceptionDate, ?int $excludeId = null): bool
    {
        $select = $this->select()
            ->from($this->_name, ['id'])
            ->where('employee_id = ?', $employeeId)
            ->where('exception_date = ?', $exceptionDate)
            ->where('isactive != ?', 5)
            ->limit(1);

        if (!empty($excludeId)) {
            $select->where('id != ?', $excludeId);
        }

        return (bool) $this->getAdapter()->fetchOne($select);
    }

    /**
     * SSOT IV.5 Dependency Check (hook ready for Batch 7 attendance locking).
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        return false;
    }
}
