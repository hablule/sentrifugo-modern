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
 * Employee Language Model
 *
 * Manages employee spoken/written language proficiencies across four CEFR
 * aspects (reading, writing, speaking, listening), native status, and atomic
 * single-primary language enforcement (`main_emp_language`).
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Emplanguage extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'main_emp_language';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve all non-deleted employee language records.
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
            $allowedCols = ['description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . trim((string)$search_str) . '%');
            }
        }

        $select->order(['employee_id ASC', 'is_primary DESC', 'is_native DESC', 'id ASC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieve enriched language proficiencies scoped to a single employee
     * (used by Employee Profile Qualifications tab and viewAction).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getByEmployee($employeeId, $activeOnly = false)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['el' => $this->_name])
            ->joinInner(['l' => 'main_language'], 'el.language_id = l.id', [
                'language_name' => 'l.name',
                'language_code' => 'l.code',
            ])
            ->joinInner(['rl' => 'main_language_level'], 'el.reading_level_id = rl.id', [
                'reading_level_name' => 'rl.name',
                'reading_cefr'       => 'rl.cefr_level',
            ])
            ->joinInner(['wl' => 'main_language_level'], 'el.writing_level_id = wl.id', [
                'writing_level_name' => 'wl.name',
                'writing_cefr'       => 'wl.cefr_level',
            ])
            ->joinInner(['sl' => 'main_language_level'], 'el.speaking_level_id = sl.id', [
                'speaking_level_name' => 'sl.name',
                'speaking_cefr'       => 'sl.cefr_level',
            ])
            ->joinInner(['ll' => 'main_language_level'], 'el.listening_level_id = ll.id', [
                'listening_level_name' => 'll.name',
                'listening_cefr'       => 'll.cefr_level',
            ])
            ->where('el.employee_id = ?', (int)$employeeId)
            ->where('el.isactive != 5');

        if ($activeOnly) {
            $select->where('el.isactive = 1');
        }

        $select->order(['el.is_primary DESC', 'el.is_native DESC', 'l.name ASC']);

        return $db->fetchAll($select);
    }

    /**
     * Build DataGrid configuration for Employee Languages.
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
            $searchQuery .= ' el.employee_id = ' . (int)$employeeIdFilter . ' AND ';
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
                        $searchQuery .= ' el.isactive = ' . (($val === 'Active') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'primary_text') {
                        $searchQuery .= ' el.is_primary = ' . (($val === 'Yes') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'native_text') {
                        $searchQuery .= ' el.is_native = ' . (($val === 'Yes') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'language_name') {
                        $searchQuery .= ' el.language_id = ' . (int)$val . ' AND ';
                    } elseif ($key === 'employee_name') {
                        $searchQuery .= ' emp.userfullname LIKE ' . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, ' AND ');

        $tableHeaders = [
            'action'         => 'Action',
            'employee_name'  => 'Employee',
            'language_name'  => 'Language',
            'reading_cefr'   => 'Reading',
            'writing_cefr'   => 'Writing',
            'speaking_cefr'  => 'Speaking',
            'listening_cefr' => 'Listening',
            'native_text'    => 'Native',
            'primary_text'   => 'Primary',
            'status_text'    => 'Status',
        ];

        $langPairs = (new Default_Model_Language())->getPairs(false);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery),
            'objectname'     => 'emplanguage',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Languages',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'language_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $langPairs,
                ],
                'native_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Yes' => 'Yes', 'No' => 'No'],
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
     * Build Zend_Db_Select query for Employee Languages DataGrid.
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
            'employee_name'  => 'emp.userfullname',
            'language_name'  => 'l.name',
            'reading_cefr'   => 'rl.sort_order',
            'writing_cefr'   => 'wl.sort_order',
            'speaking_cefr'  => 'sl.sort_order',
            'listening_cefr' => 'll.sort_order',
            'native_text'    => 'el.is_native',
            'primary_text'   => 'el.is_primary',
            'status_text'    => 'el.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'emp.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['el' => $this->_name], [
                'id'           => 'el.id',
                'native_text'  => new Zend_Db_Expr("CASE WHEN el.is_native = 1 THEN 'Yes' ELSE 'No' END"),
                'primary_text' => new Zend_Db_Expr("CASE WHEN el.is_primary = 1 THEN 'Yes' ELSE 'No' END"),
                'status_text'  => new Zend_Db_Expr("CASE WHEN el.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['emp' => 'main_employee'], 'el.employee_id = emp.id', ['employee_name' => 'emp.userfullname'])
            ->joinInner(['l' => 'main_language'], 'el.language_id = l.id', ['language_name' => 'l.name'])
            ->joinInner(['rl' => 'main_language_level'], 'el.reading_level_id = rl.id', ['reading_cefr' => 'rl.cefr_level'])
            ->joinInner(['wl' => 'main_language_level'], 'el.writing_level_id = wl.id', ['writing_cefr' => 'wl.cefr_level'])
            ->joinInner(['sl' => 'main_language_level'], 'el.speaking_level_id = sl.id', ['speaking_cefr' => 'sl.cefr_level'])
            ->joinInner(['ll' => 'main_language_level'], 'el.listening_level_id = ll.id', ['listening_cefr' => 'll.cefr_level'])
            ->where('el.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order([$orderCol . ' ' . $sortDir, 'l.name ASC'])->limitPage((int)$pageNo, (int)$perPage);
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
            ->from(['el' => $this->_name], [
                'id'    => 'el.id',
                'label' => new Zend_Db_Expr("CONCAT(emp.userfullname, ' - ', l.name)"),
            ])
            ->joinInner(['emp' => 'main_employee'], 'el.employee_id = emp.id', [])
            ->joinInner(['l' => 'main_language'], 'el.language_id = l.id', [])
            ->where('el.isactive != 5')
            ->order('emp.userfullname ASC');

        if ($activeOnly) {
            $select->where('el.isactive = 1');
        }

        return $db->fetchPairs($select);
    }

    /**
     * Return [id => language_name] pairs scoped to an employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['el' => $this->_name], ['id' => 'el.id', 'name' => 'l.name'])
            ->joinInner(['l' => 'main_language'], 'el.language_id = l.id', [])
            ->where('el.employee_id = ?', (int)$employeeId)
            ->where('el.isactive != 5')
            ->order('l.name ASC');

        if ($activeOnly) {
            $select->where('el.isactive = 1');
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
     * Insert or update an employee language proficiency record.
     * Atomically clears conflicting `is_primary = 1` markers on the employee's
     * other languages inside a transaction (SSOT IV.19).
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
            $languageId = (int)$data['language_id'];

            if ($this->checkDuplicateLanguage($employeeId, $languageId, $id)) {
                throw new Exception('This language is already recorded for the selected employee.');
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

            if ($startedTransaction) {
                $this->syncPrimaryLanguageCache($employeeId);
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
     * Synchronize the employee's primary workplace language cache on `main_emp_personaldetail`.
     *
     * @param int $employeeId
     * @return void
     */
    public function syncPrimaryLanguageCache($employeeId)
    {
        $db    = $this->getAdapter();
        $empId = (int)$employeeId;

        $primaryLangId = $db->fetchOne(
            $db->select()
                ->from($this->_name, ['language_id'])
                ->where('employee_id = ?', $empId)
                ->where('is_primary = 1')
                ->where('isactive = 1')
                ->limit(1)
        );

        $personalModel = new Default_Model_Emppersonaldetail();
        $personalModel->saveByEmployeeId($empId, [
            'primary_language_id' => ($primaryLangId !== false && (int)$primaryLangId > 0) ? (int)$primaryLangId : null,
        ]);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete an employee language record.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Language record.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        

        $return = $this->update([
            'isactive'     => 5,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);

        $employeeId = $this->getRecordById((int)$id)['employee_id'] ?? null;
        if ($employeeId !== null) {
            $this->syncPrimaryLanguageCache($employeeId);
        }
        return $return;
    }

    /**
     * Toggle active/inactive status safely (respecting single-primary uniqueness).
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

        $return = $this->update([
            'isactive'     => $newStatus,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);

        $employeeId = $this->getRecordById((int)$id)['employee_id'] ?? null;
        if ($employeeId !== null) {
            $this->syncPrimaryLanguageCache($employeeId);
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
     * Check composite uniqueness on (employee_id, language_id) for non-deleted rows.
     *
     * @param int      $employeeId
     * @param int      $languageId
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicateLanguage($employeeId, $languageId, $excludeId = null)
    {
        $select = $this->select()
            ->where('employee_id = ?', (int)$employeeId)
            ->where('language_id = ?', (int)$languageId)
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
