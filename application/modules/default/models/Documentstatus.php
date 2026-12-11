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
 * Document Status Model
 *
 * Manages master document status schemes (SPECIFIC vs LIST) and synchronizes
 * child status list values in main_document_status_list.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Documentstatus extends Zend_Db_Table_Abstract
{
    /** @var string Table name */
    protected $_name = 'main_document_status';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted Document Status records.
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

        $allowedSearchCols = ['code', 'name', 'value_type', 'description'];
        if (!empty($search_val) && !empty($search_str) && in_array($search_val, $allowedSearchCols, true)) {
            $select->where("$search_val LIKE ?", '%' . $search_str . '%');
        }

        $select->order('name ASC');

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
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
     * @return array
     */
    public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall)
    {
        $searchQuery = '';
        $searchArray = [];
        $db = $this->getAdapter();
        $allowedSearchCols = ['code', 'name', 'value_type', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedSearchCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= ' ds.isactive = ' . $dbVal . ' AND ';
                    } else {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " ds.$key LIKE $quoted AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableHeaders = [
            'action'      => 'Action',
            'code'        => 'Status Code',
            'name'        => 'Status Scheme',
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
            'objectname'     => 'documentstatus',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Document Statuses',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'value_type'  => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'LIST' => 'Controlled List', 'SPECIFIC' => 'Specific Free-Text']
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Builds the Zend_Db_Select query for the DataGrid.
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
            'code'        => 'ds.code',
            'name'        => 'ds.name',
            'value_type'  => 'ds.value_type',
            'description' => 'ds.description',
            'status_text' => 'ds.isactive'
        ];
        $orderByCol = $allowedSortCols[$by] ?? 'ds.name';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ds' => $this->_name], [
                'id'          => 'ds.id',
                '*',
                'status_text' => new Zend_Db_Expr("CASE WHEN ds.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->where('ds.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$orderByCol $sortDir")->limitPage((int)$pageNo, (int)$perPage);

        return $select;
    }

    /**
     * Returns an associative array [id => name] for dropdown population.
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
     * Fetches a single non-deleted Document Status by ID.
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
     * Inserts or updates a Document Status record.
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
     * Soft-deletes a Document Status and unreferenced child options after dependency checks.
     *
     * @param int $id
     * @return int
     * @throws Exception If referenced by active Documents or Employee Documents
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Document Status. It is currently linked to one or more active Documents or Employee Documents.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => 5,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];

        $this->getAdapter()->update('main_document_status_list', $data, ['document_status_id = ?' => (int)$id]);

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /**
     * Toggles active/inactive status for a Document Status.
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
     * Checks whether a given field value already exists on an active/inactive record.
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

        if ($excludeId) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * Verifies if this Document Status is referenced by any active Document or Employee Document.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $docSelect = $db->select()
                ->from('main_document', 'id')
                ->where('document_status_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);

            if ((bool)$db->fetchOne($docSelect)) {
                return true;
            }

            $empDocSelect = $db->select()
                ->from(['med' => 'main_emp_document'], ['id'])
                ->joinInner(['dsl' => 'main_document_status_list'], 'med.document_status_list_id = dsl.id', [])
                ->where('dsl.document_status_id = ?', (int)$id)
                ->where('med.isactive != 5')
                ->limit(1);

            if ((bool)$db->fetchOne($empDocSelect)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Documentstatus Dependency Check: ' . $e->getMessage());
        }

        return false;
    }

    /* =================================================================================
     * GROUP 6: CHILD STATUS LIST SYNCHRONIZATION
     * ================================================================================= */

    /**
     * Atomically synchronizes child status list values for a Document Status.
     * Enforces SSOT IV.21 unique-constrained child synchronization safety.
     *
     * @param int    $statusId
     * @param string $valueType
     * @param array  $itemsPayload
     * @return void
     * @throws Exception On duplicate values or attempts to remove referenced items
     */
    public function syncStatusList($statusId, $valueType, array $itemsPayload)
    {
        $db         = $this->getAdapter();
        $userId     = (int)(Zend_Auth::getInstance()->getStorage()->read()->id ?? 0);
        $now        = gmdate('Y-m-d H:i:s');
        $childModel = new Default_Model_Documentstatuslist();

        $allExistingRows = $db->fetchAll(
            $db->select()
                ->from('main_document_status_list')
                ->where('document_status_id = ?', (int)$statusId)
        );

        // If SPECIFIC, ensure no child option is referenced downstream, then clean up child rows
        if ($valueType === 'SPECIFIC') {
            foreach ($allExistingRows as $row) {
                if ((int)$row['isactive'] !== 5 && $childModel->checkInUse((int)$row['id'])) {
                    throw new Exception('Cannot switch to Specific Free-Text because existing list values are referenced by Employee Documents.');
                }
            }
            $db->delete('main_document_status_list', ['document_status_id = ?' => (int)$statusId]);
            return;
        }

        // Validate payload for empty or duplicate values (case-insensitive)
        $seenValues = [];
        $cleanItems = [];
        $payloadIds = [];

        foreach ($itemsPayload as $index => $item) {
            $val = trim((string)($item['value'] ?? ''));
            if ($val === '') {
                continue;
            }
            $lowerVal = mb_strtolower($val, 'UTF-8');
            if (isset($seenValues[$lowerVal])) {
                throw new Exception("Duplicate status value '{$val}' is not allowed within the same status scheme.");
            }
            $seenValues[$lowerVal] = true;

            $itemId = !empty($item['id']) ? (int)$item['id'] : 0;
            if ($itemId > 0) {
                $payloadIds[] = $itemId;
            }

            $cleanItems[] = [
                'id'          => $itemId,
                'value'       => $val,
                'sort_order'  => !empty($item['sort_order']) ? (int)$item['sort_order'] : ($index + 1),
                'description' => trim((string)($item['description'] ?? ''))
            ];
        }

        // Verify omitted rows before hard-deleting to respect FKs and avoid UNIQUE collisions
        $existingById    = [];
        $existingByValue = [];
        foreach ($allExistingRows as $row) {
            $rowId = (int)$row['id'];
            $existingById[$rowId] = $row;
            $existingByValue[mb_strtolower(trim((string)$row['value']), 'UTF-8')] = $row;
        }

        foreach ($existingById as $existingId => $row) {
            if (!in_array($existingId, $payloadIds, true)) {
                $lowerExisting = mb_strtolower(trim((string)$row['value']), 'UTF-8');
                // Keep if it will be reactivated/reused by a new payload item with identical value
                if ((int)$row['isactive'] === 5 && isset($seenValues[$lowerExisting])) {
                    continue;
                }
                if ((int)$row['isactive'] !== 5 && $childModel->checkInUse($existingId)) {
                    throw new Exception("Cannot remove status value '{$row['value']}' because it is currently referenced by one or more Employee Documents.");
                }
                $db->delete('main_document_status_list', ['id = ?' => $existingId]);
                unset($existingByValue[$lowerExisting]);
            }
        }

        // Upsert active rows
        foreach ($cleanItems as $item) {
            $lowerVal = mb_strtolower($item['value'], 'UTF-8');

            if ($item['id'] > 0 && isset($existingById[$item['id']])) {
                $db->update('main_document_status_list', [
                    'value'        => $item['value'],
                    'sort_order'   => $item['sort_order'],
                    'description'  => $item['description'],
                    'isactive'     => 1,
                    'modifiedby'   => $userId,
                    'modifieddate' => $now
                ], ['id = ?' => $item['id']]);
            } elseif (isset($existingByValue[$lowerVal])) {
                $reactivateId = (int)$existingByValue[$lowerVal]['id'];
                $db->update('main_document_status_list', [
                    'value'        => $item['value'],
                    'sort_order'   => $item['sort_order'],
                    'description'  => $item['description'],
                    'isactive'     => 1,
                    'modifiedby'   => $userId,
                    'modifieddate' => $now
                ], ['id = ?' => $reactivateId]);
            } else {
                $db->insert('main_document_status_list', [
                    'document_status_id' => (int)$statusId,
                    'value'              => $item['value'],
                    'sort_order'         => $item['sort_order'],
                    'description'        => $item['description'],
                    'isactive'           => 1,
                    'createdby'          => $userId,
                    'createddate'        => $now
                ]);
            }
        }
    }
}
