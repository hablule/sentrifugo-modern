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
 * Employee Email Model
 *
 * Manages employee personal, alternate work, and recovery email addresses
 * (`main_emp_email`), enforcing single-primary uniqueness and atomically
 * syncing `main_emp_personaldetail.primary_personal_email`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empemail extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'main_emp_email';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve all non-deleted employee email records.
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
            $allowedCols = ['email_address', 'email_type', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . trim((string)$search_str) . '%');
            }
        }

        $select->order(['employee_id ASC', 'is_primary DESC', 'email_address ASC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieve email records scoped to a single employee.
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getByEmployee($employeeId, $activeOnly = false)
    {
        $select = $this->select()
            ->where('employee_id = ?', (int)$employeeId)
            ->where('isactive != 5');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        $select->order(['is_primary DESC', 'email_type ASC', 'email_address ASC']);

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Build DataGrid configuration for Employee Emails.
     *
     * @param string      $sort
     * @param string      $by
     * @param int         $perPage
     * @param int         $pageNo
     * @param string      $searchData
     * @param string|null $call
     * @param string|null $dashboardcall
     * @param int|null    $employeeIdFilter
     * @return array
     */
    public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall, $employeeIdFilter = null)
    {
        $db = $this->getAdapter();
        $searchQuery = '';
        $searchArray = [];

        if (!empty($employeeIdFilter)) {
            $searchQuery .= ' ee.employee_id = ' . (int)$employeeIdFilter . ' AND ';
        }

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    $val = trim((string)$val);
                    if ($val === '') {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $searchQuery .= ' ee.isactive = ' . (($val === 'Active') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'primary_text') {
                        $searchQuery .= ' ee.is_primary = ' . (($val === 'Yes') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'verified_text') {
                        $searchQuery .= ' ee.is_verified = ' . (($val === 'Yes') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'email_type') {
                        $searchQuery .= ' ee.email_type = ' . $db->quote($val) . ' AND ';
                    } elseif ($key === 'email_address') {
                        $searchQuery .= ' ee.email_address LIKE ' . $db->quote('%' . $val . '%') . ' AND ';
                    } elseif ($key === 'employee_name') {
                        $searchQuery .= ' emp.userfullname LIKE ' . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, ' AND ');

        $tableHeaders = [
            'action'        => 'Action',
            'employee_name' => 'Employee',
            'email_type'    => 'Type',
            'email_address' => 'Email Address',
            'primary_text'  => 'Primary',
            'verified_text' => 'Verified',
            'status_text'   => 'Status',
        ];

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery),
            'objectname'     => 'empemail',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Emails',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'email_type' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''               => 'All',
                        'Personal'       => 'Personal',
                        'Alternate Work' => 'Alternate Work',
                        'Recovery'       => 'Recovery',
                        'Other'          => 'Other',
                    ],
                ],
                'primary_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Yes' => 'Yes', 'No' => 'No'],
                ],
                'verified_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Yes' => 'Yes', 'No' => 'No'],
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    /**
     * Build Zend_Db_Select query for Employee Emails DataGrid.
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
            'email_type'    => 'ee.email_type',
            'email_address' => 'ee.email_address',
            'primary_text'  => 'ee.is_primary',
            'verified_text' => 'ee.is_verified',
            'status_text'   => 'ee.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'emp.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ee' => $this->_name], [
                'id'            => 'ee.id',
                'email_type'    => 'ee.email_type',
                'email_address' => 'ee.email_address',
                'primary_text'  => new Zend_Db_Expr("CASE WHEN ee.is_primary = 1 THEN 'Yes' ELSE 'No' END"),
                'verified_text' => new Zend_Db_Expr("CASE WHEN ee.is_verified = 1 THEN 'Yes' ELSE 'No' END"),
                'status_text'   => new Zend_Db_Expr("CASE WHEN ee.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['emp' => 'main_employee'], 'ee.employee_id = emp.id', ['employee_name' => 'emp.userfullname'])
            ->where('ee.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order([$orderCol . ' ' . $sortDir, 'ee.email_address ASC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Return [id => email_address] pairs.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'email_address'])
            ->where('isactive != 5')
            ->order('email_address ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Return [id => email_address] pairs scoped to an employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'email_address'])
            ->where('employee_id = ?', (int)$employeeId)
            ->where('isactive != 5')
            ->order(['is_primary DESC', 'email_address ASC']);

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Retrieve a single non-deleted record by ID.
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
     * Insert or update an employee email record and atomically synchronize
     * `main_emp_personaldetail.primary_personal_email`.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     * @throws Exception
     */
    public function saveRecord(array $data, $id = null)
    {
        $db                 = $this->getAdapter();
        $userId             = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $now                = gmdate('Y-m-d H:i:s');
        $startedTransaction = !$db->getConnection()->inTransaction();

        if ($startedTransaction) {
            $db->beginTransaction();
        }

        try {
            $employeeId = (int)$data['employee_id'];
            $emailAddr  = strtolower(trim((string)$data['email_address']));
            $data['email_address'] = $emailAddr;

            if ($this->checkDuplicateEmail($employeeId, $emailAddr, $id)) {
                throw new Exception('This email address is already recorded for the selected employee.');
            }

            if ((int)($data['is_primary'] ?? 0) === 1 && (int)($data['isactive'] ?? 1) === 1) {
                $clearWhere = [
                    'employee_id = ?' => $employeeId,
                    'is_primary = ?'  => 1,
                    'isactive != ?'   => 5,
                ];
                if (!empty($id)) {
                    $clearWhere['id != ?'] = (int)$id;
                }
                $this->update([
                    'is_primary'   => 0,
                    'modifiedby'   => (int)$userId,
                    'modifieddate' => $now,
                ], $clearWhere);
            }

            if (!empty($id)) {
                $data['modifiedby']   = (int)$userId;
                $data['modifieddate'] = $now;
                $this->update($data, ['id = ?' => (int)$id]);
                $result = 'update';
            } else {
                $data['createdby']   = (int)$userId;
                $data['createddate'] = $now;
                $this->insert($data);
                $result = (int)$db->lastInsertId($this->_name);
            }

            $this->syncPrimaryPersonalEmailCache($employeeId);

            if ($startedTransaction) {
                $db->commit();
            }

            return $result;
        } catch (\Throwable $e) {
            if ($startedTransaction && $db->getConnection()->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Synchronize the employee's primary personal email cache on `main_emp_personaldetail`.
     *
     * @param int $employeeId
     * @return void
     */
    public function syncPrimaryPersonalEmailCache($employeeId)
    {
        $db    = $this->getAdapter();
        $empId = (int)$employeeId;

        $primaryEmail = $db->fetchOne(
            $db->select()
                ->from($this->_name, ['email_address'])
                ->where('employee_id = ?', $empId)
                ->where('is_primary = 1')
                ->where('isactive = 1')
                ->limit(1)
        );

        $personalModel = new Default_Model_Emppersonaldetail();
        $personalModel->saveByEmployeeId($empId, [
            'primary_personal_email' => ($primaryEmail !== false && $primaryEmail !== null && $primaryEmail !== '') ? $primaryEmail : null,
        ]);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete an employee email record and refresh the primary email cache.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Email record.');
        }

        $existing = $this->getRecordById((int)$id);
        $db       = $this->getAdapter();
        $userId   = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $startedTransaction = !$db->getConnection()->inTransaction();

        if ($startedTransaction) {
            $db->beginTransaction();
        }

        try {
            $rows = $this->update([
                'isactive'     => 5,
                'modifiedby'   => (int)$userId,
                'modifieddate' => gmdate('Y-m-d H:i:s'),
            ], ['id = ?' => (int)$id]);

            if ($existing) {
                $this->syncPrimaryPersonalEmailCache((int)$existing['employee_id']);
            }

            if ($startedTransaction) {
                $db->commit();
            }

            return $rows;
        } catch (\Throwable $e) {
            if ($startedTransaction && $db->getConnection()->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Toggle active/inactive status safely and refresh the primary email cache.
     *
     * @param int $id
     * @param int $status
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $db        = $this->getAdapter();
        $userId    = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $newStatus = ((int)$status === 1) ? 1 : 0;
        $existing  = $this->getRecordById((int)$id);
        $startedTransaction = !$db->getConnection()->inTransaction();

        if ($startedTransaction) {
            $db->beginTransaction();
        }

        try {
            if ($existing && $newStatus === 1 && (int)$existing['is_primary'] === 1) {
                $this->update([
                    'is_primary'   => 0,
                    'modifiedby'   => (int)$userId,
                    'modifieddate' => gmdate('Y-m-d H:i:s'),
                ], [
                    'employee_id = ?' => (int)$existing['employee_id'],
                    'is_primary = ?'  => 1,
                    'isactive = ?'    => 1,
                    'id != ?'         => (int)$id,
                ]);
            }

            $rows = $this->update([
                'isactive'     => $newStatus,
                'modifiedby'   => (int)$userId,
                'modifieddate' => gmdate('Y-m-d H:i:s'),
            ], ['id = ?' => (int)$id]);

            if ($existing) {
                $this->syncPrimaryPersonalEmailCache((int)$existing['employee_id']);
            }

            if ($startedTransaction) {
                $db->commit();
            }

            return $rows;
        } catch (\Throwable $e) {
            if ($startedTransaction && $db->getConnection()->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS (Alphabetical)
     * ================================================================================= */

    /**
     * Generic duplicate check hook.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        return null;
    }

    /**
     * Check composite uniqueness on (employee_id, email_address) for non-deleted rows.
     *
     * @param int      $employeeId
     * @param string   $emailAddress
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicateEmail($employeeId, $emailAddress, $excludeId = null)
    {
        $select = $this->select()
            ->where('employee_id = ?', (int)$employeeId)
            ->where('email_address = ?', strtolower(trim((string)$emailAddress)))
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
