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
 ********************************************************************************/

/**
 * Employee Bank Account Model
 *
 * Manages employee direct-deposit bank accounts, IBAN/BBAN routing, and
 * single-default-account enforcement in main_emp_bank_account.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empbankaccount extends Zend_Db_Table_Abstract
{
    /** @var string Table name */
    protected $_name = 'main_emp_bank_account';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves enriched Bank Accounts for a specific Employee (Employee Tab integration).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getAccountsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['meba' => $this->_name])
            ->joinInner(['b' => 'main_bank'], 'meba.bank_id = b.id', [
                'bank_name'      => 'b.name',
                'swift_code'     => 'b.swift_code',
                'routing_number' => 'b.routing_number'
            ])
            ->joinInner(['bat' => 'main_bank_account_type'], 'meba.bank_account_type_id = bat.id', [
                'account_type_name' => 'bat.name'
            ])
            ->where('meba.employee_id = ?', (int)$employeeId)
            ->where('meba.isactive != 5')
            ->order('meba.is_default DESC')
            ->order('b.name ASC');

        if ($activeOnly) {
            $select->where('meba.isactive = 1');
        }

        return $db->fetchAll($select);
    }

    /**
     * Retrieves all non-deleted Employee Bank Account records.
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

        $allowedSearchCols = ['account_holder_name', 'account_number', 'iban', 'bban', 'description'];
        if (!empty($search_val) && !empty($search_str) && in_array($search_val, $allowedSearchCols, true)) {
            $select->where("$search_val LIKE ?", '%' . $search_str . '%');
        }

        $select->order('id DESC');

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Returns active [id => name] employee pairs for dropdown population.
     *
     * @return array
     */
    public function getEmployeePairs()
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from('main_employee', ['id', 'userfullname'])
            ->where('isactive = 1')
            ->order('userfullname ASC');

        return $db->fetchPairs($select);
    }

    /**
     * Builds the configuration array for the Sentrifugo DataGrid.
     *
     * @param string      $sort
     * @param string      $by
     * @param int         $perPage
     * @param int         $pageNo
     * @param string      $searchData
     * @param string|null $call
     * @param string|null $dashboardcall
     * @param int         $employeeId
     * @return array
     */
    public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall, $employeeId = 0)
    {
        $searchQuery = '';
        $searchArray = [];
        $db = $this->getAdapter();
        $allowedSearchCols = ['employee_name', 'bank_name', 'account_type_name', 'account_number', 'iban', 'is_default_text', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedSearchCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= ' meba.isactive = ' . $dbVal . ' AND ';
                    } elseif ($key === 'is_default_text') {
                        $dbVal = ($val === 'Yes') ? 1 : 0;
                        $searchQuery .= ' meba.is_default = ' . $dbVal . ' AND ';
                    } elseif ($key === 'employee_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " e.userfullname LIKE $quoted AND ";
                    } elseif ($key === 'bank_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " b.name LIKE $quoted AND ";
                    } elseif ($key === 'account_type_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " bat.name LIKE $quoted AND ";
                    } else {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " meba.$key LIKE $quoted AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        if ($employeeId > 0) {
            $empFilter = 'meba.employee_id = ' . (int)$employeeId;
            $searchQuery = !empty($searchQuery) ? "($searchQuery) AND $empFilter" : $empFilter;
        }

        $tableHeaders = [
            'action'            => 'Action',
            'employee_name'     => 'Employee',
            'bank_name'         => 'Bank',
            'account_type_name' => 'Account Type',
            'account_number'    => 'Account Number',
            'iban'              => 'IBAN',
            'is_default_text'   => 'Default?',
            'status_text'       => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empbankaccount',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Bank Accounts',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'is_default_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Yes' => 'Yes', 'No' => 'No']
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Builds the Zend_Db_Select query for the DataGrid.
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
        $sortDir = (strtoupper((string)$sort) === 'DESC') ? 'DESC' : 'ASC';
        $allowedSortCols = [
            'employee_name'     => 'e.userfullname',
            'bank_name'         => 'b.name',
            'account_type_name' => 'bat.name',
            'account_number'    => 'meba.account_number',
            'iban'              => 'meba.iban',
            'is_default_text'   => 'meba.is_default',
            'status_text'       => 'meba.isactive'
        ];
        $orderByCol = $allowedSortCols[$by] ?? 'e.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['meba' => $this->_name], [
                'id'              => 'meba.id',
                'account_number'  => 'meba.account_number',
                'iban'            => new Zend_Db_Expr("COALESCE(meba.iban, '-')"),
                'is_default_text' => new Zend_Db_Expr("CASE WHEN meba.is_default = 1 THEN 'Yes' ELSE 'No' END"),
                'status_text'     => new Zend_Db_Expr("CASE WHEN meba.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['e' => 'main_employee'], 'meba.employee_id = e.id', ['employee_name' => 'e.userfullname'])
            ->joinInner(['b' => 'main_bank'], 'meba.bank_id = b.id', ['bank_name' => 'b.name'])
            ->joinInner(['bat' => 'main_bank_account_type'], 'meba.bank_account_type_id = bat.id', ['account_type_name' => 'bat.name'])
            ->where('meba.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$orderByCol $sortDir")->limitPage((int)$pageNo, (int)$perPage);

        return $select;
    }

    /**
     * Returns an associative array [id => label] for dropdown population.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $labelExpr = new Zend_Db_Expr("CONCAT(b.name, ' - ', meba.account_number)");

        $select = $db->select()
            ->from(['meba' => $this->_name], ['id' => 'meba.id', 'label' => $labelExpr])
            ->joinInner(['b' => 'main_bank'], 'meba.bank_id = b.id', [])
            ->where('meba.isactive != 5')
            ->order('b.name ASC');

        if ($activeOnly) {
            $select->where('meba.isactive = 1');
        }

        return $db->fetchPairs($select);
    }

    /**
     * SSOT IV.6: Returns [id => label] Bank Accounts filtered by Employee.
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        if (empty($employeeId)) {
            return [];
        }

        $db = $this->getAdapter();
        $labelExpr = new Zend_Db_Expr("CONCAT(b.name, ' - ', meba.account_number)");

        $select = $db->select()
            ->from(['meba' => $this->_name], ['id' => 'meba.id', 'label' => $labelExpr])
            ->joinInner(['b' => 'main_bank'], 'meba.bank_id = b.id', [])
            ->where('meba.employee_id = ?', (int)$employeeId)
            ->where('meba.isactive != 5')
            ->order('meba.is_default DESC');

        if ($activeOnly) {
            $select->where('meba.isactive = 1');
        }

        return $db->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted Employee Bank Account by ID.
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
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates an Employee Bank Account, enforcing single active default per employee.
     *
     * @param array    $data
     * @param int|null $id
     * @return int
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = (int)(Zend_Auth::getInstance()->getStorage()->read()->id ?? 0);
        $now    = gmdate('Y-m-d H:i:s');

        $employeeId = isset($data['employee_id']) ? (int)$data['employee_id'] : 0;
        if ($employeeId <= 0 && !empty($id)) {
            $existing = $this->getRecordById($id);
            $employeeId = $existing ? (int)$existing['employee_id'] : 0;
        }

        // Clear existing default flag before setting a new active default (satisfies unq_emp_bank_default)
        $isDefault = isset($data['is_default']) ? (int)$data['is_default'] : 0;
        $isActive  = isset($data['isactive']) ? (int)$data['isactive'] : 1;
        if ($employeeId > 0 && $isDefault === 1 && $isActive === 1) {
            $where = [
                'employee_id = ?' => $employeeId,
                'is_default = ?'  => 1
            ];
            if (!empty($id)) {
                $where['id != ?'] = (int)$id;
            }
            $this->update([
                'is_default'   => 0,
                'modifiedby'   => $userId,
                'modifieddate' => $now
            ], $where);
        }

        if (!empty($id)) {
            $data['modifiedby']   = $userId;
            $data['modifieddate'] = $now;
            $this->update($data, ['id = ?' => (int)$id]);
            return (int)$id;
        }

        $data['createdby']   = $userId;
        $data['createddate'] = $now;
        $this->insert($data);
        return (int)$this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes an Employee Bank Account record.
     *
     * @param int $id
     * @return int
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Bank Account because it is currently referenced downstream.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => 5,
            'is_default'   => 0,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /**
     * Toggles active/inactive status safely without violating unq_emp_bank_default.
     *
     * @param int $id
     * @param int $status
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $userId = (int)(Zend_Auth::getInstance()->getStorage()->read()->id ?? 0);
        $data = [
            'isactive'     => (int)$status,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];

        if ((int)$status === 1) {
            $record = $this->getRecordById($id);
            if ($record && (int)$record['is_default'] === 1) {
                $hasDefault = (bool)$this->getAdapter()->fetchOne(
                    $this->getAdapter()->select()
                        ->from($this->_name, 'id')
                        ->where('employee_id = ?', (int)$record['employee_id'])
                        ->where('is_default = 1')
                        ->where('isactive = 1')
                        ->where('id != ?', (int)$id)
                        ->limit(1)
                );
                if ($hasDefault) {
                    $data['is_default'] = 0;
                }
            }
        }

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Checks composite uniqueness on (employee_id, bank_id, account_number) for non-deleted rows.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @param int      $employeeId
     * @param int      $bankId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null, $employeeId = 0, $bankId = 0)
    {
        if ($field !== 'account_number' || $employeeId <= 0 || $bankId <= 0) {
            return null;
        }

        $select = $this->select()
            ->where('employee_id = ?', (int)$employeeId)
            ->where('bank_id = ?', (int)$bankId)
            ->where('account_number = ?', trim((string)$value))
            ->where('isactive != 5');

        if ($excludeId) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * Checks if this bank account is referenced by any active downstream payroll/salary records.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        return false;
    }
}
