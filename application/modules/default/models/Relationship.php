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
 * Relationship Lookup Model
 *
 * Manages family, dependent, and emergency contact relationship classifications
 * (`main_relationship`) with downstream integrity protection.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Relationship extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'main_relationship';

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
            $allowedCols = ['code', 'name', 'relationtype', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . trim((string)$search_str) . '%');
            }
        }

        $select->order('name ASC');

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Build DataGrid configuration for Relationships.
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
                        $searchQuery .= ' r.isactive = ' . (int)$dbVal . ' AND ';
                    } elseif ($key === 'relationtype') {
                        $searchQuery .= ' r.relationtype = ' . $db->quote($val) . ' AND ';
                    } elseif (in_array($key, $allowedSearchCols, true)) {
                        $searchQuery .= " r.$key LIKE " . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableHeaders = [
            'action'       => 'Action',
            'code'         => 'Code',
            'name'         => 'Relationship Name',
            'relationtype' => 'Category',
            'description'  => 'Description',
            'status_text'  => 'Status',
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'relationship',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Relationships',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'relationtype' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''         => 'All',
                        'SPOUSE'   => 'SPOUSE',
                        'CHILD'    => 'CHILD',
                        'PARENT'   => 'PARENT',
                        'PARTNER'  => 'PARTNER',
                        'EXTENDED' => 'EXTENDED',
                        'INLAW'    => 'INLAW',
                        'ADOPTION' => 'ADOPTION',
                        'OTHER'    => 'OTHER',
                    ],
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    /**
     * Build Zend_Db_Select query for Relationships DataGrid.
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
            'code'         => 'r.code',
            'name'         => 'r.name',
            'relationtype' => 'r.relationtype',
            'description'  => 'r.description',
            'status_text'  => 'r.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'r.name';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['r' => $this->_name], [
                'id'           => 'r.id',
                'code'         => 'r.code',
                'name'         => 'r.name',
                'relationtype' => 'r.relationtype',
                'description'  => 'r.description',
                'status_text'  => new Zend_Db_Expr("CASE WHEN r.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->where('r.isactive != 5');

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
     * Retrieve a single non-deleted relationship by ID.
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
     * Insert or update a relationship record.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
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
     * Soft delete a relationship after verifying no active downstream references exist.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Relationship. It is currently linked to employee emergency contacts or dependent records.');
        }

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

    /**
     * Check uniqueness on whitelisted columns.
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
     * Verify whether this relationship is referenced by emergency contacts or employee relationships.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db    = $this->getAdapter();
        $relId = (int)$id;

        try {
            $ecCheck = $db->select()
                ->from('main_emp_emergency_contact', 'id')
                ->where('relationship_id = ?', $relId)
                ->where('isactive != 5')
                ->limit(1);
            if ((bool)$db->fetchOne($ecCheck)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Relationship Emergency Contact Dependency Check Error: ' . $e->getMessage());
        }

        try {
            $empRelCheck = $db->select()
                ->from('main_emprelationship', 'emprelationship_id')
                ->where('relationship_id = ?', $relId)
                ->where("isactive = 'Y'")
                ->limit(1);
            if ((bool)$db->fetchOne($empRelCheck)) {
                return true;
            }
        } catch (\Throwable $e) {
            // Legacy table may be consolidated into main_emp_relationship in Batch 4
            try {
                $modernCheck = $db->select()
                    ->from('main_emp_relationship', 'id')
                    ->where('relationship_id = ?', $relId)
                    ->where('isactive != 5')
                    ->limit(1);
                if ((bool)$db->fetchOne($modernCheck)) {
                    return true;
                }
            } catch (\Throwable $ignored) {
            }
        }

        return false;
    }
}
