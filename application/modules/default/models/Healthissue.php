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
 * Health Issue Model
 *
 * Manages clinical health issues with WHO ICD-10/ICD-11 codes, linking each
 * issue to its Category, Type, and Severity Scale (`main_health_issue`).
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Healthissue extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_health_issue';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted health issue records.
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
            $allowedCols = ['code', 'name', 'icd_code', 'description'];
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
     * Builds the DataGrid configuration and query for Health Issues.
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
        $searchQuery = '';
        $searchArray = [];

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                $adapter     = $this->getAdapter();
                $allowedCols = ['code', 'name', 'icd_code'];
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " hi.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'category_name' && !empty($val)) {
                        $searchQuery .= " hi.issue_category_id = " . (int)$val . " AND ";
                    } elseif ($key == 'type_name' && !empty($val)) {
                        $searchQuery .= " hi.issue_type_id = " . (int)$val . " AND ";
                    } elseif ($key == 'severity_name' && !empty($val)) {
                        $searchQuery .= " hi.health_severity_id = " . (int)$val . " AND ";
                    } elseif (in_array($key, $allowedCols, true)) {
                        $searchQuery .= $adapter->quoteInto(" hi.$key LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, " AND ");
            }
        }

        $tableHeaders = [
            'action'        => 'Action',
            'code'          => 'Issue Code',
            'name'          => 'Health Issue',
            'icd_code'      => 'ICD Code',
            'category_name' => 'Category',
            'type_name'     => 'Type',
            'severity_name' => 'Severity Scale',
            'status_text'   => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        $catModel  = new Default_Model_Healthissuecategory();
        $typeModel = new Default_Model_Healthissuetype();
        $sevModel  = new Default_Model_Healthseverity();

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'healthissue',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Health Issues',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'category_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $catModel->getPairs(false)
                ],
                'type_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $typeModel->getPairs(false)
                ],
                'severity_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $sevModel->getPairs(false)
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Constructs the Zend_Db_Select query for the Health Issue DataGrid.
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
        if ($by == 'status_text') {
            $by = 'hi.isactive';
        } elseif ($by == 'category_name') {
            $by = 'hic.name';
        } elseif ($by == 'type_name') {
            $by = 'hit.name';
        } elseif ($by == 'severity_name') {
            $by = 'hs.name';
        } elseif ($by == 'icd_code') {
            $by = 'hi.icd_code';
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['hi' => $this->_name], [
                'id'          => 'hi.id',
                'code'        => 'hi.code',
                'name'        => 'hi.name',
                'icd_code'    => new Zend_Db_Expr("COALESCE(hi.icd_code, '-')"),
                'status_text' => new Zend_Db_Expr("CASE WHEN hi.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['hic' => 'main_health_issue_category'], 'hi.issue_category_id = hic.id', [
                'category_name' => 'hic.name'
            ])
            ->joinInner(['hit' => 'main_health_issue_type'], 'hi.issue_type_id = hit.id', [
                'type_name' => 'hit.name'
            ])
            ->joinInner(['hs' => 'main_health_severity'], 'hi.health_severity_id = hs.id', [
                'severity_name' => 'hs.name'
            ])
            ->where('hi.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$by $sort")->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Returns an associative [id => name] pair array for dropdowns.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()->from($this->_name, ['id', 'name'])->order('name ASC');
        if ($activeOnly) {
            $select->where('isactive = 1');
        }
        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Returns an associative [id => name] pair array filtered by Issue Category (SSOT IV.6).
     *
     * @param int  $categoryId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByHealthissuecategory($categoryId, $activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'name'])
            ->where('issue_category_id = ?', (int)$categoryId)
            ->where('isactive != 5')
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }
        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Retrieves a single non-deleted health issue by ID.
     *
     * @param int $id
     * @return array|null
     */
    public function getRecordById($id)
    {
        $select = $this->select()->where('id = ?', (int)$id)->where('isactive != 5');
        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : null;
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates a health issue record with audit metadata.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        if (!empty($id)) {
            $data['modifiedby']   = $userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int)$id]);
            return 'update';
        }

        $data['createdby']   = $userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return $this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a health issue after verifying no employee health records reference it.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Health Issue. It is currently linked to employee health records.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => 5,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];
        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /**
     * Toggles active/inactive status.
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
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];
        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Checks whether a given field value already exists on a non-deleted record.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        $select = $this->select()
            ->where("$field = ?", trim($value))
            ->where('isactive != 5');

        if ($excludeId) {
            $select->where('id != ?', (int)$excludeId);
        }
        return $this->fetchRow($select);
    }

    /**
     * Verifies if the health issue is referenced by any active employee health records.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from('main_emphealthissue', 'emphealthissue_id')
                ->where('healthissue_id = ?', (int)$id)
                ->where('isactive = ?', 'Y')
                ->limit(1);
            if ((bool)$db->fetchOne($select)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Healthissue Dependency Check Error: ' . $e->getMessage());
        }
        return false;
    }
}
