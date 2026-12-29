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
 * Employee Emergency Contact Model
 *
 * Manages prioritized emergency contacts (`main_emp_emergency_contact`) linked
 * to `main_relationship`, enforcing single-primary uniqueness atomically.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empemergencycontact extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'main_emp_emergency_contact';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve all non-deleted emergency contact records.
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
            $allowedCols = ['contact_name', 'primary_phone', 'email', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . trim((string)$search_str) . '%');
            }
        }

        $select->order(['employee_id ASC', 'is_primary DESC', 'priority_order ASC', 'contact_name ASC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieve enriched emergency contacts scoped to a single employee.
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getByEmployee($employeeId, $activeOnly = false)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ec' => $this->_name])
            ->joinLeft(['rel' => 'main_relationship'], 'ec.relationship_id = rel.id', [
                'relationship_name' => 'rel.name',
                'relationtype'      => 'rel.relationtype',
            ])
            ->where('ec.employee_id = ?', (int)$employeeId)
            ->where('ec.isactive != 5');

        if ($activeOnly) {
            $select->where('ec.isactive = 1');
        }

        $select->order(['ec.is_primary DESC', 'ec.priority_order ASC', 'ec.contact_name ASC']);

        return $db->fetchAll($select);
    }

    /**
     * Build DataGrid configuration for Employee Emergency Contacts.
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
            $searchQuery .= ' ec.employee_id = ' . (int)$employeeIdFilter . ' AND ';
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
                        $searchQuery .= ' ec.isactive = ' . (($val === 'Active') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'primary_text') {
                        $searchQuery .= ' ec.is_primary = ' . (($val === 'Yes') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'relationship_name') {
                        $searchQuery .= ' ec.relationship_id = ' . (int)$val . ' AND ';
                    } elseif ($key === 'employee_name') {
                        $searchQuery .= ' emp.userfullname LIKE ' . $db->quote('%' . $val . '%') . ' AND ';
                    } elseif (in_array($key, ['contact_name', 'primary_phone', 'email'], true)) {
                        $searchQuery .= " ec.$key LIKE " . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, ' AND ');

        $tableHeaders = [
            'action'            => 'Action',
            'employee_name'     => 'Employee',
            'contact_name'      => 'Contact Name',
            'relationship_name' => 'Relationship',
            'primary_phone'     => 'Primary Phone',
            'priority_order'    => 'Priority',
            'primary_text'      => 'Primary',
            'status_text'       => 'Status',
        ];

        $relPairs = (new Default_Model_Relationship())->getPairs(false);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery),
            'objectname'     => 'empemergencycontact',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Emergency Contacts',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'relationship_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $relPairs,
                ],
                'primary_text' => [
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
     * Build Zend_Db_Select query for Employee Emergency Contacts DataGrid.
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
            'contact_name'      => 'ec.contact_name',
            'relationship_name' => 'rel.name',
            'primary_phone'     => 'ec.primary_phone',
            'priority_order'    => 'ec.priority_order',
            'primary_text'      => 'ec.is_primary',
            'status_text'       => 'ec.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'emp.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ec' => $this->_name], [
                'id'             => 'ec.id',
                'contact_name'   => 'ec.contact_name',
                'primary_phone'  => 'ec.primary_phone',
                'priority_order' => 'ec.priority_order',
                'primary_text'   => new Zend_Db_Expr("CASE WHEN ec.is_primary = 1 THEN 'Yes' ELSE 'No' END"),
                'status_text'    => new Zend_Db_Expr("CASE WHEN ec.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['emp' => 'main_employee'], 'ec.employee_id = emp.id', ['employee_name' => 'emp.userfullname'])
            ->joinLeft(['rel' => 'main_relationship'], 'ec.relationship_id = rel.id', [
                'relationship_name' => new Zend_Db_Expr("COALESCE(rel.name, '-')"),
            ])
            ->where('ec.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order([$orderCol . ' ' . $sortDir, 'ec.priority_order ASC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Return [id => contact_name] pairs.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'contact_name'])
            ->where('isactive != 5')
            ->order('contact_name ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Return [id => contact_name] pairs scoped to an employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'contact_name'])
            ->where('employee_id = ?', (int)$employeeId)
            ->where('isactive != 5')
            ->order(['is_primary DESC', 'priority_order ASC', 'contact_name ASC']);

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
     * Insert or update an employee emergency contact record, atomically clearing
     * conflicting `is_primary = 1` markers on the employee's other contacts.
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

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete an emergency contact record.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Emergency Contact record.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        return $this->update([
            'isactive'     => 5,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);
    }

    /**
     * Toggle active/inactive status safely.
     *
     * @param int $id
     * @param int $status
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $userId    = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $newStatus = ((int)$status === 1) ? 1 : 0;
        $existing  = $this->getRecordById((int)$id);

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

        return $this->update([
            'isactive'     => $newStatus,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);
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
