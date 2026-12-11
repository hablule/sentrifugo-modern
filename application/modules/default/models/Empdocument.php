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
 * Employee Document Model
 *
 * Manages employee identity, work-eligibility, and HR document records in
 * main_emp_document. Supports both global ledger and employee-tab contexts.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empdocument extends Zend_Db_Table_Abstract
{
    /** @var string Table name */
    protected $_name = 'main_emp_document';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted Employee Document records.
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

        $allowedSearchCols = ['document_title', 'document_number', 'status_text', 'description'];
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
     * Retrieves enriched Employee Document records for a specific Employee (Employee Tab integration).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getDocumentsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['med' => $this->_name])
            ->joinInner(['d' => 'main_document'], 'med.document_id = d.id', [
                'document_name'       => 'd.name',
                'is_work_eligibility' => 'd.is_work_eligibility'
            ])
            ->joinLeft(['dp' => 'main_document_provider'], 'med.document_provider_id = dp.id', [
                'provider_name' => 'dp.name'
            ])
            ->joinLeft(['dsl' => 'main_document_status_list'], 'med.document_status_list_id = dsl.id', [
                'status_list_value' => 'dsl.value'
            ])
            ->where('med.employee_id = ?', (int)$employeeId)
            ->where('med.isactive != 5')
            ->order('med.issued_date DESC');

        if ($activeOnly) {
            $select->where('med.isactive = 1');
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
        $allowedSearchCols = ['employee_name', 'document_name', 'document_number', 'provider_name', 'resolved_status', 'issued_date', 'expiry_date', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedSearchCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= ' med.isactive = ' . $dbVal . ' AND ';
                    } elseif ($key === 'employee_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " e.userfullname LIKE $quoted AND ";
                    } elseif ($key === 'document_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " d.name LIKE $quoted AND ";
                    } elseif ($key === 'provider_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " dp.name LIKE $quoted AND ";
                    } elseif ($key === 'resolved_status') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " COALESCE(dsl.value, med.status_text) LIKE $quoted AND ";
                    } else {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " med.$key LIKE $quoted AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        if ($employeeId > 0) {
            $empFilter = 'med.employee_id = ' . (int)$employeeId;
            $searchQuery = !empty($searchQuery) ? "($searchQuery) AND $empFilter" : $empFilter;
        }

        $tableHeaders = [
            'action'          => 'Action',
            'employee_name'   => 'Employee',
            'document_name'   => 'Document',
            'document_number' => 'Document No.',
            'provider_name'   => 'Provider',
            'resolved_status' => 'Doc Status',
            'issued_date'     => 'Issued Date',
            'expiry_date'     => 'Expiry Date',
            'status_text'     => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empdocument',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Documents',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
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
            'employee_name'   => 'e.userfullname',
            'document_name'   => 'd.name',
            'document_number' => 'med.document_number',
            'provider_name'   => 'dp.name',
            'resolved_status' => 'resolved_status',
            'issued_date'     => 'med.issued_date',
            'expiry_date'     => 'med.expiry_date',
            'status_text'     => 'med.isactive'
        ];
        $orderByCol = $allowedSortCols[$by] ?? 'e.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['med' => $this->_name], [
                'id'              => 'med.id',
                'document_number' => new Zend_Db_Expr("COALESCE(med.document_number, '-')"),
                'issued_date'     => new Zend_Db_Expr("DATE_FORMAT(med.issued_date, '%Y-%m-%d')"),
                'expiry_date'     => new Zend_Db_Expr("COALESCE(DATE_FORMAT(med.expiry_date, '%Y-%m-%d'), '-')"),
                'resolved_status' => new Zend_Db_Expr("COALESCE(dsl.value, med.status_text, '-')"),
                'status_text'     => new Zend_Db_Expr("CASE WHEN med.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['e' => 'main_employee'], 'med.employee_id = e.id', ['employee_name' => 'e.userfullname'])
            ->joinInner(['d' => 'main_document'], 'med.document_id = d.id', ['document_name' => 'd.name'])
            ->joinLeft(['dp' => 'main_document_provider'], 'med.document_provider_id = dp.id', [
                'provider_name' => new Zend_Db_Expr("COALESCE(dp.name, '-')")
            ])
            ->joinLeft(['dsl' => 'main_document_status_list'], 'med.document_status_list_id = dsl.id', [])
            ->where('med.isactive != 5');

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
        $labelExpr = new Zend_Db_Expr("CONCAT(d.name, COALESCE(CONCAT(' (', med.document_number, ')'), ''))");

        $select = $db->select()
            ->from(['med' => $this->_name], ['id' => 'med.id', 'label' => $labelExpr])
            ->joinInner(['d' => 'main_document'], 'med.document_id = d.id', [])
            ->where('med.isactive != 5')
            ->order('med.issued_date DESC');

        if ($activeOnly) {
            $select->where('med.isactive = 1');
        }

        return $db->fetchPairs($select);
    }

    /**
     * SSOT IV.6: Returns [id => label] Employee Documents filtered by Employee (for renewal linking).
     *
     * @param int      $employeeId
     * @param bool     $activeOnly
     * @param int|null $excludeId
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true, $excludeId = null)
    {
        if (empty($employeeId)) {
            return [];
        }

        $db = $this->getAdapter();
        $labelExpr = new Zend_Db_Expr("CONCAT(d.name, COALESCE(CONCAT(' - ', med.document_number), ''), ' [', DATE_FORMAT(med.issued_date, '%Y-%m-%d'), ']')");

        $select = $db->select()
            ->from(['med' => $this->_name], ['id' => 'med.id', 'label' => $labelExpr])
            ->joinInner(['d' => 'main_document'], 'med.document_id = d.id', [])
            ->where('med.employee_id = ?', (int)$employeeId)
            ->where('med.isactive != 5')
            ->order('med.issued_date DESC');

        if ($activeOnly) {
            $select->where('med.isactive = 1');
        }
        if (!empty($excludeId)) {
            $select->where('med.id != ?', (int)$excludeId);
        }

        return $db->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted Employee Document record by ID.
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
     * Inserts or updates an Employee Document record.
     *
     * @param array    $data
     * @param int|null $id
     * @return int
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        if (!empty($id)) {
            $data['modifiedby']   = (int)$userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int)$id]);
            return (int)$id;
        }

        $data['createdby']   = (int)$userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return (int)$this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes an Employee Document after checking whether a newer renewal references it.
     *
     * @param int $id
     * @return int
     * @throws Exception If referenced by an active renewal record
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Document. A newer renewal record currently links to it.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => 5,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /**
     * Toggles active/inactive status for an Employee Document.
     *
     * @param int $id
     * @param int $status
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => (int)$status,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Checks if a non-empty document_number already exists for the same document_id.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @param int      $documentId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null, $documentId = 0)
    {
        $trimmed = trim((string)$value);
        if ($trimmed === '' || $field !== 'document_number' || $documentId <= 0) {
            return null;
        }

        $select = $this->select()
            ->where('document_id = ?', (int)$documentId)
            ->where('document_number = ?', $trimmed)
            ->where('isactive != 5');

        if ($excludeId) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * Verifies if this record is referenced as renewed_from_id by any non-deleted renewal.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from($this->_name, 'id')
                ->where('renewed_from_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);

            if ((bool)$db->fetchOne($select)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Empdocument Dependency Check: ' . $e->getMessage());
        }

        return false;
    }
}
