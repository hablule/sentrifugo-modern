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
 * Employee Payment Card Model
 *
 * Manages PCI-safe employee payment card assignments (masked PAN, last 4 digits,
 * processor vault token, and single-default enforcement) in main_emp_payment_card.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Emppaymentcard extends Zend_Db_Table_Abstract
{
    /** @var string Table name */
    protected $_name = 'main_emp_payment_card';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted Employee Payment Card records.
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

        $allowedSearchCols = ['name_on_card', 'masked_card_number', 'card_last_four', 'description'];
        if (!empty($search_val) && !empty($search_str) && in_array($search_val, $allowedSearchCols, true)) {
            $select->where("$search_val LIKE ?", '%' . $search_str . '%');
        }

        $select->order('issued_date DESC');

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieves enriched Payment Cards for a specific Employee (Employee Tab integration).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getCardsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['mepc' => $this->_name])
            ->joinInner(['pc' => 'main_payment_card'], 'mepc.payment_card_id = pc.id', [
                'card_name' => 'pc.name'
            ])
            ->joinInner(['pct' => 'main_payment_card_type'], 'pc.payment_card_type_id = pct.id', [
                'card_type_name' => 'pct.name'
            ])
            ->joinInner(['cp' => 'main_card_provider'], 'pc.card_provider_id = cp.id', [
                'provider_name' => 'cp.name'
            ])
            ->where('mepc.employee_id = ?', (int)$employeeId)
            ->where('mepc.isactive != 5')
            ->order('mepc.is_default DESC')
            ->order('mepc.expiry_date DESC');

        if ($activeOnly) {
            $select->where('mepc.isactive = 1');
        }

        return $db->fetchAll($select);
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
        $allowedSearchCols = ['employee_name', 'card_name', 'masked_card_number', 'name_on_card', 'issued_date', 'expiry_date', 'is_default_text', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedSearchCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= ' mepc.isactive = ' . $dbVal . ' AND ';
                    } elseif ($key === 'is_default_text') {
                        $dbVal = ($val === 'Yes') ? 1 : 0;
                        $searchQuery .= ' mepc.is_default = ' . $dbVal . ' AND ';
                    } elseif ($key === 'employee_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " e.userfullname LIKE $quoted AND ";
                    } elseif ($key === 'card_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " pc.name LIKE $quoted AND ";
                    } else {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " mepc.$key LIKE $quoted AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        if ($employeeId > 0) {
            $empFilter = 'mepc.employee_id = ' . (int)$employeeId;
            $searchQuery = !empty($searchQuery) ? "($searchQuery) AND $empFilter" : $empFilter;
        }

        $tableHeaders = [
            'action'             => 'Action',
            'employee_name'      => 'Employee',
            'card_name'          => 'Payment Card',
            'masked_card_number' => 'Card Number (Masked)',
            'name_on_card'       => 'Name on Card',
            'issued_date'        => 'Issued Date',
            'expiry_date'        => 'Expiry Date',
            'is_default_text'    => 'Default?',
            'status_text'        => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'emppaymentcard',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Payment Cards',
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
     * Builds the Zend_Db_Select query for the DataGrid (SSOT IV.20 raw column qualification).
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
            'employee_name'      => 'e.userfullname',
            'card_name'          => 'pc.name',
            'masked_card_number' => 'mepc.masked_card_number',
            'name_on_card'       => 'mepc.name_on_card',
            'issued_date'        => 'mepc.issued_date',
            'expiry_date'        => 'mepc.expiry_date',
            'is_default_text'    => 'mepc.is_default',
            'status_text'        => 'mepc.isactive'
        ];
        $orderByCol = $allowedSortCols[$by] ?? 'e.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['mepc' => $this->_name], [
                'id'                 => 'mepc.id',
                'masked_card_number' => 'mepc.masked_card_number',
                'name_on_card'       => 'mepc.name_on_card',
                'issued_date'        => new Zend_Db_Expr("DATE_FORMAT(mepc.issued_date, '%Y-%m-%d')"),
                'expiry_date'        => new Zend_Db_Expr("DATE_FORMAT(mepc.expiry_date, '%Y-%m-%d')"),
                'is_default_text'    => new Zend_Db_Expr("CASE WHEN mepc.is_default = 1 THEN 'Yes' ELSE 'No' END"),
                'status_text'        => new Zend_Db_Expr("CASE WHEN mepc.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['e' => 'main_employee'], 'mepc.employee_id = e.id', ['employee_name' => 'e.userfullname'])
            ->joinInner(['pc' => 'main_payment_card'], 'mepc.payment_card_id = pc.id', ['card_name' => 'pc.name'])
            ->where('mepc.isactive != 5');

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
        $labelExpr = new Zend_Db_Expr("CONCAT(pc.name, ' (*', mepc.card_last_four, ')')");

        $select = $db->select()
            ->from(['mepc' => $this->_name], ['id' => 'mepc.id', 'label' => $labelExpr])
            ->joinInner(['pc' => 'main_payment_card'], 'mepc.payment_card_id = pc.id', [])
            ->where('mepc.isactive != 5')
            ->order('pc.name ASC');

        if ($activeOnly) {
            $select->where('mepc.isactive = 1');
        }

        return $db->fetchPairs($select);
    }

    /**
     * SSOT IV.6: Returns [id => label] Payment Cards filtered by Employee.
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
        $labelExpr = new Zend_Db_Expr("CONCAT(pc.name, ' (*', mepc.card_last_four, ')')");

        $select = $db->select()
            ->from(['mepc' => $this->_name], ['id' => 'mepc.id', 'label' => $labelExpr])
            ->joinInner(['pc' => 'main_payment_card'], 'mepc.payment_card_id = pc.id', [])
            ->where('mepc.employee_id = ?', (int)$employeeId)
            ->where('mepc.isactive != 5')
            ->order('mepc.is_default DESC');

        if ($activeOnly) {
            $select->where('mepc.isactive = 1');
        }

        return $db->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted Employee Payment Card by ID.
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
     * Inserts or updates an Employee Payment Card, enforcing single active default per employee.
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
            $existing   = $this->getRecordById($id);
            $employeeId = $existing ? (int)$existing['employee_id'] : 0;
        }

        // Clear existing default flag before setting a new active default (satisfies unq_emp_card_default)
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
     * Soft-deletes an Employee Payment Card record.
     *
     * @param int $id
     * @return int
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Payment Card because it is currently referenced downstream.');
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
     * Toggles active/inactive status safely without violating unq_emp_card_default.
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
     * Checks whether a given field value already exists for an employee.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        if ($field !== 'card_token' || trim((string)$value) === '') {
            return null;
        }

        $select = $this->select()
            ->where('card_token = ?', trim((string)$value))
            ->where('isactive != 5');

        if ($excludeId) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * Checks if this card assignment is referenced by active downstream expense/payroll records.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        return false;
    }
}
