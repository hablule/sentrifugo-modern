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
 * Employee Personal Detail Model
 *
 * Manages 1:1 privacy-segregated PII demographics (`main_emp_personaldetail`)
 * and cached read-only primary personal email synchronization.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Emppersonaldetail extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'main_emp_personaldetail';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve all non-deleted personal detail records.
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
        $select = $this->select()->where('isactive != 5');

        if ($activeStatus !== null) {
            $select->where('isactive = ?', (int)$activeStatus);
        }

        if (!empty($search_val) && !empty($search_str)) {
            $allowedCols = ['primary_personal_email', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . trim((string)$search_str) . '%');
            }
        }

        $select->order('id ASC');

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieve the 1:1 personal details record for a given employee.
     *
     * @param int $employeeId
     * @return array|null
     */
    public function getByEmployeeId($employeeId)
    {
        $select = $this->select()
            ->where('employee_id = ?', (int)$employeeId)
            ->where('isactive != 5')
            ->limit(1);

        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : null;
    }

    /**
     * Build DataGrid configuration (required by SSOT IV.7).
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
        $searchQuery = '';
        $searchArray = [];
        $db = $this->getAdapter();

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    $val = trim((string)$val);
                    if ($val === '') {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $searchQuery .= ' epd.isactive = ' . (($val === 'Active') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'employee_name') {
                        $searchQuery .= ' emp.userfullname LIKE ' . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableHeaders = [
            'action'        => 'Action',
            'employee_name' => 'Employee',
            'dob'           => 'Date of Birth',
            'gender_name'   => 'Gender',
            'status_text'   => 'Status',
        ];

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery),
            'objectname'     => 'emppersonaldetail',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Personal Details',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'status_text' => ['type' => 'select', 'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']],
            ],
        ];
    }

    /**
     * Build Zend_Db_Select for Personal Details DataGrid.
     *
     * @param string $sort
     * @param string $by
     * @param int    $pageNo
     * @param int    $perPage
     * @param string $searchQuery
     * @return Zend_Db_Table_Select
     */
    public function getGridData($sort, $by, $pageNo, $perPage, $searchQuery = '')
    {
        $sortDir = (strtoupper((string)$sort) === 'DESC') ? 'DESC' : 'ASC';
        $orderMap = [
            'employee_name' => 'emp.userfullname',
            'dob'           => 'epd.dob',
            'gender_name'   => 'g.name',
            'status_text'   => 'epd.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'emp.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['epd' => $this->_name], [
                'id'          => 'epd.id',
                'dob'         => new Zend_Db_Expr("DATE_FORMAT(epd.dob, '" . DATEFORMAT_MYSQL . "')"),
                'status_text' => new Zend_Db_Expr("CASE WHEN epd.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['emp' => 'main_employee'], 'epd.employee_id = emp.id', ['employee_name' => 'emp.userfullname'])
            ->joinLeft(['g' => 'main_gender'], 'epd.gender_id = g.id', ['gender_name' => 'g.name'])
            ->where('epd.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$orderCol $sortDir")->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Return [id => employee_id] pairs.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()->from($this->_name, ['id', 'employee_id'])->where('isactive != 5');
        if ($activeOnly) {
            $select->where('isactive = 1');
        }
        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Retrieve a single personal detail record by PK.
     *
     * @param int $id
     * @return array|null
     */
    public function getRecordById($id)
    {
        $select = $this->select()
            ->where('id = ?', (int)$id)
            ->where('isactive != 5');

        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : null;
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    /**
     * Upsert the 1:1 personal details record for an employee.
     * Protects read-only cached `primary_personal_email` from direct form overwrites.
     *
     * @param int   $employeeId
     * @param array $data
     * @return int|string
     */
    public function saveByEmployeeId($employeeId, array $data)
    {
        unset($data['primary_personal_email']);
        $data['employee_id'] = (int)$employeeId;

        $existing = $this->getByEmployeeId((int)$employeeId);
        if ($existing) {
            return $this->saveRecord($data, (int)$existing['id']);
        }

        return $this->saveRecord($data, null);
    }

    /**
     * Insert or update a personal detail record.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        if (!empty($id)) {
            $data['modifiedby']   = (int)$userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int)$id]);
            return 'update';
        }

        $data['createdby']   = (int)$userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return (int)$this->getAdapter()->lastInsertId($this->_name);
    }

    /**
     * Atomically sync the cached primary personal email from `main_emp_email` (Batch 3 hook).
     *
     * @param int         $employeeId
     * @param string|null $primaryEmail
     * @return int|string
     */
    public function syncPrimaryPersonalEmail($employeeId, $primaryEmail)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $existing = $this->getByEmployeeId((int)$employeeId);

        if ($existing) {
            $this->update([
                'primary_personal_email' => $primaryEmail,
                'modifiedby'             => (int)$userId,
                'modifieddate'           => gmdate('Y-m-d H:i:s'),
            ], ['id = ?' => (int)$existing['id']]);
            return 'update';
        }

        return $this->saveRecord([
            'employee_id'            => (int)$employeeId,
            'primary_personal_email' => $primaryEmail,
            'isactive'               => 1,
        ]);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete a personal details record.
     *
     * @param int $id
     * @return int
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete personal details record while referenced.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        return $this->update([
            'isactive'     => 5,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);
    }

    /**
     * Toggle active/inactive status.
     *
     * @param int $id
     * @param int $status
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        return $this->update([
            'isactive'     => ((int)$status === 1) ? 1 : 0,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS (Alphabetical)
     * ================================================================================= */

    /**
     * Check uniqueness on `employee_id`.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        if ($field !== 'employee_id') {
            return null;
        }

        $select = $this->select()
            ->where('employee_id = ?', (int)$value)
            ->where('isactive != 5');

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * Dependency check hook.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        return false;
    }
}
