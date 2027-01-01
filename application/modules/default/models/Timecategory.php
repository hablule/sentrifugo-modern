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
 * Timecategory Model
 *
 * Manages master time classification categories (`main_time_category`) used to
 * categorize shifts and color-code scheduling rosters.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Timecategory extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_time_category';

    /** @var string Surrogate Primary Key (SSOT II.2) */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted time categories with optional filtering and pagination.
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
        $select = $this->select()->where('isactive != ?', 5);

        if ($activeStatus !== null) {
            $select->where('isactive = ?', (int) $activeStatus);
        }

        $allowedSearchCols = ['code', 'name', 'color_hex', 'description'];
        if (!empty($search_val) && !empty($search_str) && in_array($search_val, $allowedSearchCols, true)) {
            $select->where("{$search_val} LIKE ?", '%' . $search_str . '%');
        }

        $select->order('name ASC');

        if ($limit !== null) {
            $select->limit((int) $limit, (int) $offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Builds the DataGrid configuration payload for the Time Category index view.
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
        $searchClauses = [];
        $searchArray   = [];
        $allowedCols   = ['code', 'name', 'color_hex', 'description', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchClauses[] = $db->quoteInto('tc.isactive = ?', $dbVal);
                    } else {
                        $searchClauses[] = $db->quoteInto("tc.{$key} LIKE ?", '%' . $val . '%');
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = implode(' AND ', $searchClauses);

        // SSOT IV.3: 'action' must be first; SSOT IV.4: no 'add' flag injected
        $tableHeaders = [
            'action'      => 'Action',
            'code'        => 'Category Code',
            'name'        => 'Category Name',
            'color_hex'   => 'Badge Color',
            'description' => 'Description',
            'status_text' => 'Status',
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'timecategory',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Time Categories',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    /**
     * Constructs the Zend_Db_Select query backing the DataGrid.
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
        $sortMap = [
            'code'        => 'tc.code',
            'name'        => 'tc.name',
            'color_hex'   => 'tc.color_hex',
            'description' => 'tc.description',
            'status_text' => 'tc.isactive',
        ];
        $orderCol = $sortMap[$by] ?? 'tc.name';
        $orderDir = (strtoupper((string) $sort) === 'DESC') ? 'DESC' : 'ASC';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['tc' => $this->_name], [
                'id'          => 'tc.id',
                'code'        => 'tc.code',
                'name'        => 'tc.name',
                'color_hex'   => 'tc.color_hex',
                'description' => 'tc.description',
                'isactive'    => 'tc.isactive',
                'status_text' => new Zend_Db_Expr("CASE WHEN tc.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->where('tc.isactive != ?', 5);

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("{$orderCol} {$orderDir}")
            ->limitPage((int) $pageNo, (int) $perPage);

        return $select;
    }

    /**
     * Returns flat [id => name] pairs for dropdowns (SSOT VI.12).
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'name'])
            ->where('isactive != ?', 5)
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = ?', 1);
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Returns active categories keyed by ID including color_hex for visual UI badges.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsWithColors($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'code', 'name', 'color_hex'])
            ->where('isactive != ?', 5)
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = ?', 1);
        }

        $rows   = $this->fetchAll($select)->toArray();
        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['id']] = $row;
        }
        return $result;
    }

    /**
     * Fetches a single non-deleted category record by primary key.
     *
     * @param int $id
     * @return array|null
     */
    public function getRecordById($id)
    {
        $select = $this->select()
            ->where('id = ?', (int) $id)
            ->where('isactive != ?', 5);
        $row = $this->fetchRow($select);

        return $row ? $row->toArray() : null;
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates a Time Category record.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string Updated indicator or new insert ID
     */
    public function saveRecord(array $data, $id = null)
    {
        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;

        if (!empty($id)) {
            $data['modifiedby']   = $userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int) $id]);
            return 'update';
        }

        $data['createdby']   = $userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return (int) $this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a Time Category after verifying no active shifts reference it.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse((int) $id)) {
            throw new Exception('Cannot delete this Time Category. It is currently assigned to one or more Work Shifts.');
        }

        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;

        $data = [
            'isactive'     => 5,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ];

        return $this->update($data, ['id = ?' => (int) $id]);
    }

    /**
     * Toggles active/inactive status (1 / 0).
     *
     * @param int $id
     * @param int $status
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $auth   = Zend_Auth::getInstance();
        $userId = $auth->hasIdentity() ? (int) ($auth->getStorage()->read()->id ?? 0) : 0;

        $data = [
            'isactive'     => (int) $status,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ];

        return $this->update($data, ['id = ?' => (int) $id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Checks for duplicate field values among non-deleted records.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        $allowed = ['code', 'name'];
        if (!in_array($field, $allowed, true)) {
            return null;
        }

        $select = $this->select()
            ->where("{$field} = ?", trim((string) $value))
            ->where('isactive != ?', 5);

        if ($excludeId) {
            $select->where('id != ?', (int) $excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * SSOT IV.5 Dependency Check: Verifies if this category is referenced by Work Shifts.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from('main_shift', 'id')
                ->where('time_category_id = ?', (int) $id)
                ->where('isactive != ?', 5)
                ->limit(1);

            return (bool) $db->fetchOne($select);
        } catch (\Throwable $e) {
            error_log('Timecategory Dependency Check Error: ' . $e->getMessage());
            return true;
        }
    }
}
