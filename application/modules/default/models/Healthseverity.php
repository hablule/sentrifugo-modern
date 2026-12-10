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
 * Health Severity Model
 *
 * Manages clinical severity scales (LIST and SPECIFIC modes) and orchestrates
 * atomic synchronization of child severity levels (`main_health_severity_level`).
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Healthseverity extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_health_severity';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted health severity records.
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
            $allowedCols = ['code', 'name', 'value_type', 'description'];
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
     * Builds the DataGrid configuration and query for Health Severities.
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
                $allowedCols = ['code', 'name', 'description'];
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " hs.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'value_type' && !empty($val)) {
                        $searchQuery .= $adapter->quoteInto(" hs.value_type = ?", $val) . " AND ";
                    } elseif (in_array($key, $allowedCols, true)) {
                        $searchQuery .= $adapter->quoteInto(" hs.$key LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, " AND ");
            }
        }

        $tableHeaders = [
            'action'      => 'Action',
            'code'        => 'Severity Code',
            'name'        => 'Severity Name',
            'value_type'  => 'Value Type',
            'description' => 'Description',
            'status_text' => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'healthseverity',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Health Severities',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'value_type' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'LIST' => 'LIST', 'SPECIFIC' => 'SPECIFIC']
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Constructs the Zend_Db_Select query for the Health Severity grid.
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
            $by = 'hs.isactive';
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['hs' => $this->_name], [
                'id'          => 'hs.id',
                '*',
                'status_text' => new Zend_Db_Expr("CASE WHEN hs.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->where('hs.isactive != 5');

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
     * Retrieves a single non-deleted health severity by ID.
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
     * Inserts or updates a health severity record with audit metadata.
     *
     * @param array    $data
     * @param int|null $id
     * @return int
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        if (!empty($id)) {
            $data['modifiedby']   = $userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int)$id]);
            return (int)$id;
        }

        $data['createdby']   = $userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return (int)$this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a health severity and cascades soft-deletion to unused child levels.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Health Severity. It is currently linked to one or more active Health Issues.');
        }

        $levelModel = new Default_Model_Healthseveritylevel();
        $children   = $levelModel->getLevelsBySeverityId($id, true);
        foreach ($children as $child) {
            if ($levelModel->checkInUse((int)$child['id'])) {
                throw new Exception('Cannot delete this Health Severity because one of its levels is referenced by employee health records.');
            }
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => 5,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];

        $this->getAdapter()->update('main_health_severity_level', $data, ['health_severity_id = ?' => (int)$id]);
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
     * Verifies if the severity scale is referenced by any active health issues.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from('main_health_issue', 'id')
                ->where('health_severity_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);
            if ((bool)$db->fetchOne($select)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Healthseverity Dependency Check Error: ' . $e->getMessage());
        }
        return false;
    }

    /* =================================================================================
     * GROUP 6: CHILD LEVEL SYNCHRONIZATION
     * ================================================================================= */

    /**
     * Atomically synchronizes child rows in main_health_severity_level for a parent
     * Health Severity scale. Handles LIST upserts, SPECIFIC cleanup, and FK checks.
     *
     * @param int    $severityId
     * @param string $valueType
     * @param array  $levelsPayload
     * @return void
     * @throws Exception
     */
    public function syncLevels($severityId, $valueType, array $levelsPayload)
    {
        $db         = $this->getAdapter();
        $userId     = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $date       = gmdate('Y-m-d H:i:s');
        $levelModel = new Default_Model_Healthseveritylevel();

        $existingSelect = $db->select()
            ->from('main_health_severity_level', ['id', 'value'])
            ->where('health_severity_id = ?', (int)$severityId)
            ->where('isactive != 5');
        $existingRows = $db->fetchPairs($existingSelect);

        if ($valueType === 'SPECIFIC') {
            foreach ($existingRows as $lvlId => $lvlVal) {
                if ($levelModel->checkInUse((int)$lvlId)) {
                    throw new Exception("Cannot switch to SPECIFIC mode because level '$lvlVal' is referenced by employee health records.");
                }
                $db->delete('main_health_severity_level', ['id = ?' => (int)$lvlId]);
            }
            return;
        }

        $payloadIds = [];
        $seenValues = [];

        foreach ($levelsPayload as $position => $item) {
            $val       = trim((string)($item['value'] ?? ''));
            $sortOrder = isset($item['sort_order']) && is_numeric($item['sort_order']) && (int)$item['sort_order'] > 0
                ? (int)$item['sort_order']
                : ($position + 1);
            $desc      = isset($item['description']) && trim((string)$item['description']) !== ''
                ? trim((string)$item['description'])
                : null;

            if ($val === '') {
                continue;
            }

            $lowerVal = strtolower($val);
            if (isset($seenValues[$lowerVal])) {
                throw new Exception("Duplicate severity level '$val' is not allowed within the same scale.");
            }
            $seenValues[$lowerVal] = true;

            if (!empty($item['id']) && isset($existingRows[(int)$item['id']])) {
                $lvlId        = (int)$item['id'];
                $payloadIds[] = $lvlId;
                $db->update('main_health_severity_level', [
                    'value'        => $val,
                    'sort_order'   => $sortOrder,
                    'description'  => $desc,
                    'isactive'     => 1,
                    'modifiedby'   => $userId,
                    'modifieddate' => $date
                ], ['id = ?' => $lvlId]);
            } else {
                $softDeletedId = $db->fetchOne(
                    $db->select()
                        ->from('main_health_severity_level', 'id')
                        ->where('health_severity_id = ?', (int)$severityId)
                        ->where('value = ?', $val)
                        ->limit(1)
                );

                if ($softDeletedId) {
                    $payloadIds[] = (int)$softDeletedId;
                    $db->update('main_health_severity_level', [
                        'sort_order'   => $sortOrder,
                        'description'  => $desc,
                        'isactive'     => 1,
                        'modifiedby'   => $userId,
                        'modifieddate' => $date
                    ], ['id = ?' => (int)$softDeletedId]);
                } else {
                    $db->insert('main_health_severity_level', [
                        'health_severity_id' => (int)$severityId,
                        'value'              => $val,
                        'sort_order'         => $sortOrder,
                        'description'        => $desc,
                        'isactive'           => 1,
                        'createdby'          => $userId,
                        'createddate'        => $date
                    ]);
                    $payloadIds[] = (int)$db->lastInsertId('main_health_severity_level');
                }
            }
        }

        $toRemove = array_diff(array_keys($existingRows), $payloadIds);
        foreach ($toRemove as $removeId) {
            if ($levelModel->checkInUse((int)$removeId)) {
                $usedLabel = $existingRows[$removeId];
                throw new Exception("Cannot remove severity level '$usedLabel'. It is currently referenced by employee health records.");
            }
            $db->delete('main_health_severity_level', ['id = ?' => (int)$removeId]);
        }
    }
}
