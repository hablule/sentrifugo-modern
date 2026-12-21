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
 * Title Model
 *
 * Manages personal and professional salutations, prefixes, and suffixes
 * stored in `main_title`, enforcing dependency integrity against `main_employee`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Title extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'main_title';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve active or all non-deleted title records.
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
            $allowedCols = ['code', 'name', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . $search_str . '%');
            }
        }

        $select->order('name ASC');

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Build the DataGrid configuration payload for the Title module.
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
        $db = $this->getAdapter();
        $searchQuery = '';
        $searchArray = [];
        $allowedSearchCols = ['code', 'name', 'description'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    $val = trim((string)$val);
                    if ($val === '') {
                        continue;
                    }

                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " t.isactive = " . (int)$dbVal . " AND ";
                    } elseif ($key === 'is_prefix_text') {
                        $dbVal = ($val === 'Yes') ? 1 : 0;
                        $searchQuery .= " t.is_prefix = " . (int)$dbVal . " AND ";
                    } elseif ($key === 'is_suffix_text') {
                        $dbVal = ($val === 'Yes') ? 1 : 0;
                        $searchQuery .= " t.is_suffix = " . (int)$dbVal . " AND ";
                    } elseif (in_array($key, $allowedSearchCols, true)) {
                        $searchQuery .= " t.$key LIKE " . $db->quote('%' . $val . '%') . " AND ";
                    }

                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableHeaders = [
            'action'         => 'Action',
            'code'           => 'Title Code',
            'name'           => 'Title Name',
            'is_prefix_text' => 'Prefix',
            'is_suffix_text' => 'Suffix',
            'description'    => 'Description',
            'status_text'    => 'Status',
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'title',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Titles',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'is_prefix_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Yes' => 'Yes', 'No' => 'No'],
                ],
                'is_suffix_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Yes' => 'Yes', 'No' => 'No'],
                ],
                'status_text'    => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    /**
     * Build the Zend_Db_Select query for the Title DataGrid.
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
            'code'           => 't.code',
            'name'           => 't.name',
            'description'    => 't.description',
            'is_prefix_text' => 't.is_prefix',
            'is_suffix_text' => 't.is_suffix',
            'status_text'    => 't.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 't.name';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['t' => $this->_name], [
                'id'             => 't.id',
                'code'           => 't.code',
                'name'           => 't.name',
                'description'    => 't.description',
                'is_prefix_text' => new Zend_Db_Expr("CASE WHEN t.is_prefix = 1 THEN 'Yes' ELSE 'No' END"),
                'is_suffix_text' => new Zend_Db_Expr("CASE WHEN t.is_suffix = 1 THEN 'Yes' ELSE 'No' END"),
                'status_text'    => new Zend_Db_Expr("CASE WHEN t.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->where('t.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$orderCol $sortDir")->limitPage((int)$pageNo, (int)$perPage);

        return $select;
    }

    /**
     * Return [id => name] pairs for dropdowns.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'name'])
            ->where('isactive != 5')
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Retrieve a single non-deleted title record by ID.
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

    /**
     * Legacy compatibility proxy for retrieving active title list.
     *
     * @deprecated Superseded by getPairs() / getAllRecords() under SSOT v7.1.0.
     * @return array
     */
    public function gettitleList()
    {
        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['t' => $this->_name], ['id' => 't.id', 'title' => 't.name'])
            ->where('t.isactive = 1')
            ->order('t.name ASC');

        return $this->fetchAll($select)->toArray();
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    /**
     * Insert or update a title record with standard audit fields.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string Record ID on insert, or 'update' on update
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

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete a title record after verifying no active employee references exist.
     *
     * @param int $id
     * @return int Number of affected rows
     * @throws Exception If title is in use by active employees
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Title. It is currently assigned to one or more employees.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => 5,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ];

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /**
     * Toggle active/inactive status for a title record.
     *
     * @param int $id
     * @param int $status 1=Active, 0=Inactive
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => ((int)$status === 1) ? 1 : 0,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ];

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS (Alphabetical)
     * ================================================================================= */

    /**
     * Check whether a field value already exists on a non-deleted record.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        $allowedFields = ['code', 'name'];
        if (!in_array($field, $allowedFields, true)) {
            return null;
        }

        $select = $this->select()
            ->where("$field = ?", trim((string)$value))
            ->where('isactive != 5');

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * Verify whether this title is referenced by any non-deleted employee record.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from('main_employee', 'id')
                ->where('title_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);

            if ((bool)$db->fetchOne($select)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Title Dependency Check Error: ' . $e->getMessage());
            return true;
        }

        return false;
    }
}
