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
 * Employee Relationship Model
 *
 * Consolidates family members, tax/benefit dependents, custody designations,
 * and insurance beneficiaries (`main_emp_relationship`).
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Emprelationship extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'main_emp_relationship';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve all non-deleted relationship records.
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
            $allowedCols = ['fullname', 'firstname', 'lastname', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . trim((string)$search_str) . '%');
            }
        }

        $select->order(['employee_id ASC', 'is_dependent DESC', 'fullname ASC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieve enriched family/dependent records scoped to a single employee.
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getByEmployee($employeeId, $activeOnly = false)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['er' => $this->_name])
            ->joinInner(['rel' => 'main_relationship'], 'er.relationship_id = rel.id', [
                'relationship_name' => 'rel.name',
                'relationtype'      => 'rel.relationtype',
            ])
            ->joinLeft(['g' => 'main_gender'], 'er.gender_id = g.id', ['gender_name' => 'g.name'])
            ->joinLeft(['bg' => 'main_bloodgroup'], 'er.bloodgroup_id = bg.id', ['bloodgroup_name' => 'bg.name'])
            ->where('er.employee_id = ?', (int)$employeeId)
            ->where('er.isactive != 5');

        if ($activeOnly) {
            $select->where('er.isactive = 1');
        }

        $select->order(['er.is_dependent DESC', 'er.is_beneficiary DESC', 'er.fullname ASC']);

        return $db->fetchAll($select);
    }

    /**
     * Build DataGrid configuration for Employee Relationships.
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
            $searchQuery .= ' er.employee_id = ' . (int)$employeeIdFilter . ' AND ';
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
                        $searchQuery .= ' er.isactive = ' . (($val === 'Active') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'dependent_text') {
                        $searchQuery .= ' er.is_dependent = ' . (($val === 'Yes') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'beneficiary_text') {
                        $searchQuery .= ' er.is_beneficiary = ' . (($val === 'Yes') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'relationship_name') {
                        $searchQuery .= ' er.relationship_id = ' . (int)$val . ' AND ';
                    } elseif ($key === 'employee_name') {
                        $searchQuery .= ' emp.userfullname LIKE ' . $db->quote('%' . $val . '%') . ' AND ';
                    } elseif ($key === 'fullname') {
                        $searchQuery .= ' er.fullname LIKE ' . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, ' AND ');

        $tableHeaders = [
            'action'            => 'Action',
            'employee_name'     => 'Employee',
            'fullname'          => 'Member Name',
            'relationship_name' => 'Relationship',
            'dob'               => 'Date of Birth',
            'dependent_text'    => 'Dependent',
            'beneficiary_text'  => 'Beneficiary',
            'status_text'       => 'Status',
        ];

        $relPairs = (new Default_Model_Relationship())->getPairs(false);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery),
            'objectname'     => 'emprelationship',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Relationships',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'relationship_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $relPairs,
                ],
                'dependent_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Yes' => 'Yes', 'No' => 'No'],
                ],
                'beneficiary_text' => [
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
     * Build Zend_Db_Select query for Employee Relationships DataGrid (SSOT IV.20 raw DATE sort).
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
            'employee_name'     => 'emp.userfullname',
            'fullname'          => 'er.fullname',
            'relationship_name' => 'rel.name',
            'dob'               => 'er.dob',
            'dependent_text'    => 'er.is_dependent',
            'beneficiary_text'  => 'er.is_beneficiary',
            'status_text'       => 'er.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'emp.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['er' => $this->_name], [
                'id'               => 'er.id',
                'fullname'         => 'er.fullname',
                'dob'              => new Zend_Db_Expr("COALESCE(DATE_FORMAT(er.dob, '" . DATEFORMAT_MYSQL . "'), '-')"),
                'dependent_text'   => new Zend_Db_Expr("CASE WHEN er.is_dependent = 1 THEN 'Yes' ELSE 'No' END"),
                'beneficiary_text' => new Zend_Db_Expr("CASE WHEN er.is_beneficiary = 1 THEN 'Yes' ELSE 'No' END"),
                'status_text'      => new Zend_Db_Expr("CASE WHEN er.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['emp' => 'main_employee'], 'er.employee_id = emp.id', ['employee_name' => 'emp.userfullname'])
            ->joinInner(['rel' => 'main_relationship'], 'er.relationship_id = rel.id', ['relationship_name' => 'rel.name'])
            ->where('er.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order([$orderCol . ' ' . $sortDir, 'er.fullname ASC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Return [id => fullname] pairs.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'fullname'])
            ->where('isactive != 5')
            ->order('fullname ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Return [id => fullname] pairs scoped to an employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'fullname'])
            ->where('employee_id = ?', (int)$employeeId)
            ->where('isactive != 5')
            ->order(['is_dependent DESC', 'fullname ASC']);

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
     * Insert or update an employee relationship/dependent record.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        $first  = trim((string)($data['firstname'] ?? ''));
        $middle = trim((string)($data['middlename'] ?? ''));
        $last   = trim((string)($data['lastname'] ?? ''));
        $data['fullname'] = trim(preg_replace('/\s+/', ' ', $first . ' ' . $middle . ' ' . $last));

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

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete a relationship record.
     *
     * @param int $id
     * @return int
     */
    public function deleteRecord($id)
    {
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

    public function checkDuplicate($field, $value, $excludeId = null)
    {
        return null;
    }

    public function checkInUse($id)
    {
        return false;
    }
}
