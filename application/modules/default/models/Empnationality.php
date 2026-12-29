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
 * Employee Nationality Model
 *
 * Manages employee citizenships/nationalities (`main_emp_nationality`),
 * acquisition mode, effective date bounds, single-primary enforcement, and
 * validated supporting proof links into `main_emp_document`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empnationality extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'main_emp_nationality';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve all non-deleted employee nationality records.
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
            $allowedCols = ['acquisition_type', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . trim((string)$search_str) . '%');
            }
        }

        $select->order(['employee_id ASC', 'is_primary DESC', 'id ASC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieve enriched citizenship/nationality records scoped to a single employee.
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getByEmployee($employeeId, $activeOnly = false)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['en' => $this->_name])
            ->joinInner(['n' => 'main_nationality'], 'en.nationality_id = n.id', [
                'nationality_name' => 'n.name',
                'nationality_code' => 'n.code',
                'citizenship'      => 'n.citizenship',
            ])
            ->joinLeft(['ed' => 'main_emp_document'], 'en.emp_document_id = ed.id AND ed.isactive != 5', [
                'document_number' => 'ed.document_number',
                'document_title'  => 'ed.document_title',
            ])
            ->joinLeft(['d' => 'main_document'], 'ed.document_id = d.id', [
                'document_name' => 'd.name',
            ])
            ->where('en.employee_id = ?', (int)$employeeId)
            ->where('en.isactive != 5');

        if ($activeOnly) {
            $select->where('en.isactive = 1');
        }

        $select->order([
            'en.is_primary DESC',
            new Zend_Db_Expr('en.effective_to IS NULL DESC'),
            'n.name ASC',
        ]);

        return $db->fetchAll($select);
    }

    /**
     * Return [emp_document_id => label] pairs scoped to a single employee for dropdowns.
     *
     * @param int $employeeId
     * @return array
     */
    public function getDocumentPairsByEmployee($employeeId)
    {
        if ((int)$employeeId <= 0) {
            return [];
        }

        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ed' => 'main_emp_document'], [
                'id'    => 'ed.id',
                'label' => new Zend_Db_Expr("CONCAT(d.name, COALESCE(CONCAT(' - ', NULLIF(ed.document_number, '')), ''), COALESCE(CONCAT(' (', NULLIF(ed.document_title, ''), ')'), ''))"),
            ])
            ->joinInner(['d' => 'main_document'], 'ed.document_id = d.id', [])
            ->where('ed.employee_id = ?', (int)$employeeId)
            ->where('ed.isactive != 5')
            ->order(['d.name ASC', 'ed.issued_date DESC']);

        return $db->fetchPairs($select);
    }

    /**
     * Build DataGrid configuration for Employee Nationalities.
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
            $searchQuery .= ' en.employee_id = ' . (int)$employeeIdFilter . ' AND ';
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
                        $searchQuery .= ' en.isactive = ' . (($val === 'Active') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'primary_text') {
                        $searchQuery .= ' en.is_primary = ' . (($val === 'Yes') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'nationality_name') {
                        $searchQuery .= ' en.nationality_id = ' . (int)$val . ' AND ';
                    } elseif ($key === 'acquisition_type') {
                        $searchQuery .= ' en.acquisition_type = ' . $db->quote($val) . ' AND ';
                    } elseif ($key === 'employee_name') {
                        $searchQuery .= ' emp.userfullname LIKE ' . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, ' AND ');

        $tableHeaders = [
            'action'           => 'Action',
            'employee_name'    => 'Employee',
            'nationality_name' => 'Nationality',
            'acquisition_type' => 'Acquisition',
            'proof_document'   => 'Proof Document',
            'effective_from'   => 'Effective From',
            'primary_text'     => 'Primary',
            'status_text'      => 'Status',
        ];

        $natPairs = (new Default_Model_Nationality())->getPairs(false);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery),
            'objectname'     => 'empnationality',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Nationalities',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'nationality_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $natPairs,
                ],
                'acquisition_type' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''               => 'All',
                        'Birth'          => 'Birth',
                        'Naturalization' => 'Naturalization',
                        'Descent'        => 'Descent',
                        'Marriage'       => 'Marriage',
                        'Registration'   => 'Registration',
                        'Other'          => 'Other',
                    ],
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
     * Build Zend_Db_Select query for Employee Nationalities DataGrid.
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
            'employee_name'    => 'emp.userfullname',
            'nationality_name' => 'n.name',
            'acquisition_type' => 'en.acquisition_type',
            'effective_from'   => 'en.effective_from',
            'primary_text'     => 'en.is_primary',
            'status_text'      => 'en.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'emp.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['en' => $this->_name], [
                'id'               => 'en.id',
                'acquisition_type' => 'en.acquisition_type',
                'effective_from'   => new Zend_Db_Expr("COALESCE(DATE_FORMAT(en.effective_from, '" . DATEFORMAT_MYSQL . "'), '-')"),
                'proof_document'   => new Zend_Db_Expr("COALESCE(CONCAT(d.name, COALESCE(CONCAT(' (', NULLIF(ed.document_number, ''), ')'), '')), '-')"),
                'primary_text'     => new Zend_Db_Expr("CASE WHEN en.is_primary = 1 THEN 'Yes' ELSE 'No' END"),
                'status_text'      => new Zend_Db_Expr("CASE WHEN en.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['emp' => 'main_employee'], 'en.employee_id = emp.id', ['employee_name' => 'emp.userfullname'])
            ->joinInner(['n' => 'main_nationality'], 'en.nationality_id = n.id', ['nationality_name' => 'n.name'])
            ->joinLeft(['ed' => 'main_emp_document'], 'en.emp_document_id = ed.id AND ed.isactive != 5', [])
            ->joinLeft(['d' => 'main_document'], 'ed.document_id = d.id', [])
            ->where('en.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order([$orderCol . ' ' . $sortDir, 'n.name ASC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Return [id => label] pairs.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['en' => $this->_name], [
                'id'    => 'en.id',
                'label' => new Zend_Db_Expr("CONCAT(emp.userfullname, ' - ', n.name)"),
            ])
            ->joinInner(['emp' => 'main_employee'], 'en.employee_id = emp.id', [])
            ->joinInner(['n' => 'main_nationality'], 'en.nationality_id = n.id', [])
            ->where('en.isactive != 5')
            ->order('emp.userfullname ASC');

        if ($activeOnly) {
            $select->where('en.isactive = 1');
        }

        return $db->fetchPairs($select);
    }

    /**
     * Return [id => nationality_name] pairs scoped to an employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['en' => $this->_name], ['id' => 'en.id', 'name' => 'n.name'])
            ->joinInner(['n' => 'main_nationality'], 'en.nationality_id = n.id', [])
            ->where('en.employee_id = ?', (int)$employeeId)
            ->where('en.isactive != 5')
            ->order(['en.is_primary DESC', 'n.name ASC']);

        if ($activeOnly) {
            $select->where('en.isactive = 1');
        }

        return $db->fetchPairs($select);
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
     * Insert or update an employee nationality record, enforcing duplicate checks,
     * date order, same-employee document ownership, and single-primary uniqueness.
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
            $employeeId    = (int)$data['employee_id'];
            $nationalityId = (int)$data['nationality_id'];
            $docId         = !empty($data['emp_document_id']) ? (int)$data['emp_document_id'] : null;
            $effectiveFrom = !empty($data['effective_from']) ? $data['effective_from'] : null;
            $effectiveTo   = !empty($data['effective_to']) ? $data['effective_to'] : null;

            if ($this->checkDuplicateNationality($employeeId, $nationalityId, $id)) {
                throw new Exception('This nationality is already recorded for the selected employee.');
            }

            if ($effectiveFrom !== null && $effectiveTo !== null && $effectiveTo < $effectiveFrom) {
                throw new Exception('Effective To date cannot be earlier than Effective From date.');
            }

            if ($docId !== null) {
                $docOwner = $db->fetchOne(
                    $db->select()->from('main_emp_document', ['employee_id'])->where('id = ?', $docId)->where('isactive != 5')
                );
                if (!$docOwner || (int)$docOwner !== $employeeId) {
                    throw new Exception('Selected supporting document does not belong to this employee.');
                }
            }

            if ((int)($data['is_primary'] ?? 0) === 1 && $effectiveTo !== null) {
                throw new Exception('An ended/historical citizenship (with Effective To date) cannot be marked as Primary.');
            }

            if ((int)($data['is_primary'] ?? 0) === 1 && (int)($data['isactive'] ?? 1) === 1 && $effectiveTo === null) {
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
                $this->syncPrimaryNationalityCache($employeeId);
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
     * Synchronize the employee's primary current nationality cache on `main_emp_personaldetail`.
     *
     * @param int $employeeId
     * @return void
     */
    public function syncPrimaryNationalityCache($employeeId)
    {
        $db    = $this->getAdapter();
        $empId = (int)$employeeId;

        $primaryNatId = $db->fetchOne(
            $db->select()
                ->from($this->_name, ['nationality_id'])
                ->where('employee_id = ?', $empId)
                ->where('is_primary = 1')
                ->where('isactive = 1')
                ->where('effective_to IS NULL')
                ->limit(1)
        );

        $personalModel = new Default_Model_Emppersonaldetail();
        $personalModel->saveByEmployeeId($empId, [
            'primary_nationality_id' => ($primaryNatId !== false && (int)$primaryNatId > 0) ? (int)$primaryNatId : null,
        ]);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete an employee nationality record.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Nationality record because it is referenced downstream.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $return = $this->update([
            'isactive'     => 5,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);

        $employeeId = $this->getRecordById((int)$id)['employee_id'] ?? null;
        if ($employeeId !== null) {
            $this->syncPrimaryNationalityCache($employeeId);
        }

        return $return;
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

        if ($existing && $newStatus === 1 && (int)$existing['is_primary'] === 1 && empty($existing['effective_to'])) {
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

        $return = $this->update([
            'isactive'     => $newStatus,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);

        $employeeId = $this->getRecordById((int)$id)['employee_id'] ?? null;
        if ($employeeId !== null) {
            $this->syncPrimaryNationalityCache($employeeId);
        }

        return $return;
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
     * Check composite uniqueness on (employee_id, nationality_id) for non-deleted rows.
     *
     * @param int      $employeeId
     * @param int      $nationalityId
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicateNationality($employeeId, $nationalityId, $excludeId = null)
    {
        $select = $this->select()
            ->where('employee_id = ?', (int)$employeeId)
            ->where('nationality_id = ?', (int)$nationalityId)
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
