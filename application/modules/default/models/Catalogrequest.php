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
 * Catalog Request Model
 *
 * Manages self-service requests for missing master lookup values and orchestrates
 * atomic HR approval, catalog promotion, existing-record mapping, and rejection.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Catalogrequest extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_catalog_request';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted catalog request records.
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
            $allowedCols = ['target_entity', 'requested_name', 'status', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . $search_str . '%');
            }
        }

        $select->order(['createddate DESC', 'id DESC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieves a single non-deleted catalog request enriched with requester,
     * reviewer, and resolved canonical lookup metadata for View/Resolve screens.
     *
     * @param int $id
     * @return array|null
     */
    public function getDetailedRecordById($id)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['cr' => $this->_name], ['*'])
            ->joinLeft(['req_emp' => 'main_employee'], 'cr.requested_by_employee_id = req_emp.id', [])
            ->joinLeft(['req_usr' => 'main_users'], 'cr.createdby = req_usr.id', [
                'requester_name' => new Zend_Db_Expr("COALESCE(req_emp.userfullname, req_usr.username, 'System')")
            ])
            ->joinLeft(['rev_emp' => 'main_employee'], 'cr.reviewed_by_employee_id = rev_emp.id', [])
            ->joinLeft(['rev_usr' => 'main_users'], 'cr.modifiedby = rev_usr.id', [
                'reviewer_name' => new Zend_Db_Expr("CASE WHEN cr.reviewed_date IS NOT NULL THEN COALESCE(rev_emp.userfullname, rev_usr.username, 'System') ELSE NULL END")
            ])
            ->where('cr.id = ?', (int)$id)
            ->where('cr.isactive != 5');

        $row = $db->fetchRow($select);
        if (!$row) {
            return null;
        }

        $row['resolved_record_name'] = null;
        if (!empty($row['resolved_record_id'])) {
            $config = $this->_getEntityConfig($row['target_entity']);
            if ($config) {
                $modelClass = $config['model'];
                $targetModel = new $modelClass();
                $resolvedRow = $targetModel->getRecordById((int)$row['resolved_record_id']);
                if ($resolvedRow) {
                    $row['resolved_record_name'] = $resolvedRow['name'] . ' (' . $resolvedRow['code'] . ')';
                }
            }
        }

        return $row;
    }

    /**
     * Builds the DataGrid configuration and query for Self-Service ('mine') or HR Governance ('manage').
     *
     * @param string      $sort
     * @param string      $by
     * @param int         $perPage
     * @param int         $pageNo
     * @param string      $searchData
     * @param string|null $call
     * @param string|null $dashboardcall
     * @param string      $context
     * @param int|null    $employeeId
     * @param int|null    $userId
     * @return array
     */
    public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall, $context = 'manage', $employeeId = null, $userId = null)
    {
        $searchQuery = '';
        $searchArray = [];
        $adapter     = $this->getAdapter();

        if ($context === 'mine') {
            if ((int)$employeeId > 0) {
                $searchQuery .= $adapter->quoteInto(
                    "(cr.requested_by_employee_id = ? OR (cr.requested_by_employee_id IS NULL AND cr.createdby = " . (int)$userId . "))",
                    (int)$employeeId
                ) . " AND ";
            } else {
                $searchQuery .= " cr.createdby = " . (int)$userId . " AND ";
            }
        }

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if ($key == 'target_entity' && !empty($val)) {
                        $searchQuery .= $adapter->quoteInto(" cr.target_entity = ?", $val) . " AND ";
                    } elseif ($key == 'status' && !empty($val)) {
                        $searchQuery .= $adapter->quoteInto(" cr.status = ?", $val) . " AND ";
                    } elseif ($key == 'requested_name') {
                        $searchQuery .= $adapter->quoteInto(" cr.requested_name LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'requester_name') {
                        $searchQuery .= $adapter->quoteInto(" COALESCE(req_emp.userfullname, req_usr.username, 'System') LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'reviewer_notes') {
                        $searchQuery .= $adapter->quoteInto(" cr.reviewer_notes LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, " AND ");

        if ($context === 'mine') {
            $tableHeaders = [
                'action'         => 'Action',
                'target_entity'  => 'Catalog Entity',
                'requested_name' => 'Requested Name',
                'status'         => 'Status',
                'reviewer_notes' => 'Resolution Notes',
                'createddate'    => 'Submitted On'
            ];
            $menuName = 'My Catalog Requests';
        } else {
            $tableHeaders = [
                'action'         => 'Action',
                'target_entity'  => 'Catalog Entity',
                'requested_name' => 'Requested Name',
                'requester_name' => 'Requested By',
                'status'         => 'Status',
                'createddate'    => 'Submitted On'
            ];
            $menuName = 'Catalog Requests';
        }

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'catalogrequest',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => $menuName,
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'target_entity' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $this->getTargetEntityOptions()
                ],
                'status' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''         => 'All',
                        'Pending'  => 'Pending',
                        'Approved' => 'Approved',
                        'Mapped'   => 'Mapped',
                        'Rejected' => 'Rejected'
                    ]
                ]
            ]
        ];
    }

    /**
     * Constructs the Zend_Db_Select query for the Catalog Request DataGrid.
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
        if ($by == 'createddate') {
            $by = 'cr.createddate';
        } elseif ($by == 'requester_name') {
            $by = new Zend_Db_Expr("COALESCE(req_emp.userfullname, req_usr.username, 'System')");
        } elseif ($by == 'status') {
            $by = 'cr.status';
        } elseif ($by == 'target_entity') {
            $by = 'cr.target_entity';
        } elseif ($by == 'requested_name') {
            $by = 'cr.requested_name';
        } elseif ($by == 'reviewer_notes') {
            $by = 'cr.reviewer_notes';
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['cr' => $this->_name], [
                'id'             => 'cr.id',
                'target_entity'  => 'cr.target_entity',
                'requested_name' => 'cr.requested_name',
                'status'         => 'cr.status',
                'reviewer_notes' => new Zend_Db_Expr("COALESCE(cr.reviewer_notes, '-')"),
                'createddate'    => new Zend_Db_Expr("DATE_FORMAT(cr.createddate, '%Y-%m-%d %H:%i')")
            ])
            ->joinLeft(['req_emp' => 'main_employee'], 'cr.requested_by_employee_id = req_emp.id', [])
            ->joinLeft(['req_usr' => 'main_users'], 'cr.createdby = req_usr.id', [
                'requester_name' => new Zend_Db_Expr("COALESCE(req_emp.userfullname, req_usr.username, 'System')")
            ])
            ->where('cr.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $orderClause = ($by instanceof Zend_Db_Expr) ? new Zend_Db_Expr($by->__toString() . ' ' . $sort) : "$by $sort";
        $select->order([$orderClause, 'cr.createddate DESC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Returns an associative [id => requested_name] pair array.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()->from($this->_name, ['id', 'requested_name'])->order('requested_name ASC');
        if ($activeOnly) {
            $select->where('isactive = 1');
        }
        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Retrieves canonical [id => label] pairs from the target lookup table for
     * HR "Map to Existing" deduplication.
     *
     * @param string $targetEntity
     * @param bool   $activeOnly
     * @return array
     */
    public function getPairsByTargetEntity($targetEntity, $activeOnly = true)
    {
        $config = $this->_getEntityConfig($targetEntity);
        if (!$config) {
            return [];
        }

        $modelClass  = $config['model'];
        $targetModel = new $modelClass();

        if ($targetEntity === 'Skill') {
            return $targetModel->getLeafBreadcrumbPairs($activeOnly);
        }

        return $targetModel->getPairs($activeOnly);
    }

    /**
     * Retrieves a single non-deleted catalog request row by ID.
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

    /**
     * Returns the supported target entity ENUM options mapped to readable labels.
     *
     * @return array
     */
    public function getTargetEntityOptions()
    {
        return [
            'StudyLevel'          => 'Study Level',
            'StudyField'          => 'Study Field',
            'Institution'         => 'Institution',
            'Skill'               => 'Skill',
            'SkillSource'         => 'Skill Source',
            'Certificate'         => 'Certificate',
            'CertificateProvider' => 'Certificate Provider'
        ];
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates a pending catalog request.
     * Resolved requests cannot be edited via saveRecord().
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     * @throws Exception
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        if (!empty($id)) {
            $existing = $this->getRecordById((int)$id);
            if (!$existing) {
                throw new Exception('Catalog request record not found.');
            }
            if ($existing['status'] !== 'Pending') {
                throw new Exception('Only Pending catalog requests can be modified.');
            }

            $data['modifiedby']   = $userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int)$id]);
            return 'update';
        }

        $data['status']      = 'Pending';
        $data['isactive']    = 1;
        $data['createdby']   = $userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return $this->getAdapter()->lastInsertId($this->_name);
    }

    /**
     * Atomically resolves a Pending catalog request via Approve (create new lookup),
     * Map (link to existing lookup), or Reject.
     *
     * @param int      $id
     * @param string   $action
     * @param array    $payload
     * @param int|null $reviewerEmployeeId
     * @return int|null Resolved lookup ID or null on rejection
     * @throws Exception
     */
    public function resolveRequest($id, $action, array $payload, $reviewerEmployeeId = null)
    {
        $requestRow = $this->getRecordById((int)$id);
        if (!$requestRow) {
            throw new Exception('Catalog request not found.');
        }
        if ($requestRow['status'] !== 'Pending') {
            throw new Exception('This catalog request has already been resolved and is locked.');
        }

        $db                 = $this->getAdapter();
        $userId             = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $now                = gmdate('Y-m-d H:i:s');
        $notesVal           = trim((string)($payload['reviewer_notes'] ?? ''));
        $notes              = ($notesVal !== '') ? $notesVal : null;
        $startedTransaction = !$db->getConnection()->inTransaction();

        if ($startedTransaction) {
            $db->beginTransaction();
        }

        try {
            $resolvedId = null;
            $newStatus  = null;
            $config     = $this->_getEntityConfig($requestRow['target_entity']);

            if (!$config) {
                throw new Exception('Unsupported target catalog entity.');
            }

            $modelClass  = $config['model'];
            $targetModel = new $modelClass();

            if ($action === 'Approve') {
                $code          = strtoupper(trim((string)($payload['code'] ?? '')));
                $canonicalName = trim((string)($payload['canonical_name'] ?? ''));

                if ($code === '' || $canonicalName === '') {
                    throw new Exception('Code and Canonical Name are required when approving a catalog request.');
                }

                if ($targetModel->checkDuplicate('code', $code)) {
                    throw new Exception("The code '$code' already exists in {$config['label']}.");
                }
                if ($targetModel->checkDuplicate('name', $canonicalName)) {
                    throw new Exception("The name '$canonicalName' already exists in {$config['label']}. Consider using 'Map to Existing' instead.");
                }

                $insertData = $this->_buildTargetInsertData($requestRow['target_entity'], $code, $canonicalName, $payload, $requestRow);
                $saved      = $targetModel->saveRecord($insertData);
                $resolvedId = (int)$saved;
                $newStatus  = 'Approved';

                $targetMenuId = $config['menuId'];
                sapp_Global::logManager($targetMenuId, 1, $userId, $resolvedId);
            } elseif ($action === 'Map') {
                $existingId = (int)($payload['existing_record_id'] ?? 0);
                if ($existingId <= 0 || !$targetModel->getRecordById($existingId)) {
                    throw new Exception("Please select a valid existing {$config['label']} record to map.");
                }
                $resolvedId = $existingId;
                $newStatus  = 'Mapped';
            } elseif ($action === 'Reject') {
                if ($notes === null) {
                    throw new Exception('Reviewer notes are mandatory when rejecting a catalog request.');
                }
                $resolvedId = null;
                $newStatus  = 'Rejected';
            } else {
                throw new Exception('Invalid resolution action specified.');
            }

            $this->update([
                'status'                  => $newStatus,
                'resolved_record_id'      => $resolvedId,
                'reviewed_by_employee_id' => ($reviewerEmployeeId > 0) ? (int)$reviewerEmployeeId : null,
                'reviewed_date'           => $now,
                'reviewer_notes'          => $notes,
                'modifiedby'              => $userId,
                'modifieddate'            => $now
            ], ['id = ?' => (int)$id]);

            if ($startedTransaction) {
                $db->commit();
            }

            return $resolvedId;
        } catch (\Throwable $e) {
            if ($startedTransaction && $db->getConnection()->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a Pending catalog request.
     * Blocks deletion of resolved requests to preserve audit history.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        $existing = $this->getRecordById((int)$id);
        if (!$existing) {
            throw new Exception('Catalog request not found.');
        }

        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Catalog Request because it has already been resolved.');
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
     * Checks whether the requested name already exists as an active item in the target lookup table.
     *
     * @param string $targetEntity
     * @param string $requestedName
     * @return bool
     */
    public function checkExistsInTargetCatalog($targetEntity, $requestedName)
    {
        $config = $this->_getEntityConfig($targetEntity);
        if (!$config) {
            return false;
        }

        $db = $this->getAdapter();
        $select = $db->select()
            ->from($config['table'], 'id')
            ->where('LOWER(TRIM(name)) = ?', strtolower(trim($requestedName)))
            ->where('isactive != 5')
            ->limit(1);

        return (bool)$db->fetchOne($select);
    }

    /**
     * Verifies whether a request has already been resolved and must remain immutable.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $row = $this->getRecordById((int)$id);
        if (!$row) {
            return false;
        }
        return ($row['status'] !== 'Pending');
    }

    /**
     * Checks if an identical Pending request already exists for the same target entity and name.
     *
     * @param string   $targetEntity
     * @param string   $requestedName
     * @param int|null $excludeId
     * @return bool
     */
    public function checkPendingDuplicate($targetEntity, $requestedName, $excludeId = null)
    {
        $select = $this->select()
            ->from($this->_name, ['id'])
            ->where('target_entity = ?', $targetEntity)
            ->where('LOWER(TRIM(requested_name)) = ?', strtolower(trim($requestedName)))
            ->where('status = ?', 'Pending')
            ->where('isactive != 5')
            ->limit(1);

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        return (bool)$this->getAdapter()->fetchOne($select);
    }

    /**
     * Checks whether the given user/employee owns the specified request.
     *
     * @param array    $requestRow
     * @param int|null $employeeId
     * @param int      $userId
     * @return bool
     */
    public function isOwnedByActor(array $requestRow, $employeeId, $userId)
    {
        if ((int)$employeeId > 0 && (int)$requestRow['requested_by_employee_id'] === (int)$employeeId) {
            return true;
        }
        return ((int)$requestRow['createdby'] === (int)$userId);
    }

    /**
     * Builds the target lookup insert array from HR promotion inputs.
     *
     * @param string $targetEntity
     * @param string $code
     * @param string $canonicalName
     * @param array  $payload
     * @param array  $requestRow
     * @return array
     * @throws Exception
     */
    private function _buildTargetInsertData($targetEntity, $code, $canonicalName, array $payload, array $requestRow)
    {
        $descVal = trim((string)($requestRow['description'] ?? ''));
        $base    = [
            'code'        => $code,
            'name'        => $canonicalName,
            'description' => ($descVal !== '') ? mb_substr($descVal, 0, 255) : null,
            'isactive'    => 1
        ];

        switch ($targetEntity) {
            case 'StudyLevel':
                $isced = trim((string)($payload['isced'] ?? ''));
                $base['isced'] = ($isced !== '') ? $isced : null;
                return $base;

            case 'StudyField':
                $iscedF = trim((string)($payload['isced_f'] ?? ''));
                $base['isced_f'] = ($iscedF !== '') ? $iscedF : null;
                return $base;

            case 'Institution':
                $ror = strtolower(trim((string)($payload['ror_id'] ?? '')));
                $base['ror_id'] = ($ror !== '') ? $ror : null;
                return $base;

            case 'Skill':
                $catId  = (int)($payload['skill_category_id'] ?? 0);
                $measId = (int)($payload['measurement_id'] ?? 0);
                if ($catId <= 0 || $measId <= 0) {
                    throw new Exception('Skill Category and Measurement Scale are required when approving a Skill.');
                }
                $parentRaw = trim((string)($payload['parent_id'] ?? ''));
                $parentId  = ($parentRaw !== '' && (int)$parentRaw > 0) ? (int)$parentRaw : null;
                if ($parentId !== null) {
                    $skillModel = new Default_Model_Skill();
                    $parentRow  = $skillModel->getRecordById($parentId);
                    if (!$parentRow || (int)$parentRow['is_summary'] !== 1) {
                        throw new Exception('Selected Parent Skill Group must be an active Summary Group.');
                    }
                }
                $taxCode = trim((string)($payload['taxonomy_code'] ?? ''));
                $base['taxonomy_code']     = ($taxCode !== '') ? $taxCode : null;
                $base['skill_category_id'] = $catId;
                $base['measurement_id']    = $measId;
                $base['parent_id']         = $parentId;
                $base['is_summary']        = (int)($payload['is_summary'] ?? 0);
                $base['sort_order']        = max(1, (int)($payload['sort_order'] ?? 1));
                return $base;

            case 'SkillSource':
                return $base;

            case 'CertificateProvider':
                $provCatId = (int)($payload['provider_category_id'] ?? 0);
                if ($provCatId <= 0) {
                    throw new Exception('Provider Category is required when approving a Certificate Provider.');
                }
                $base['provider_category_id'] = $provCatId;
                return $base;

            case 'Certificate':
                $certCatId = (int)($payload['certificate_category_id'] ?? 0);
                if ($certCatId <= 0) {
                    throw new Exception('Certificate Category is required when approving a Certificate.');
                }
                $provRaw  = trim((string)($payload['provider_id'] ?? ''));
                $examCode = strtoupper(trim((string)($payload['exam_code'] ?? '')));
                $base['certificate_category_id'] = $certCatId;
                $base['provider_id']             = ($provRaw !== '' && (int)$provRaw > 0) ? (int)$provRaw : null;
                $base['exam_code']               = ($examCode !== '') ? $examCode : null;
                return $base;

            default:
                throw new Exception('Unsupported target entity.');
        }
    }

    /**
     * Resolves Model, Table, Label, and Menu ID metadata for a supported target entity.
     *
     * @param string $targetEntity
     * @return array|null
     */
    private function _getEntityConfig($targetEntity)
    {
        $map = [
            'StudyLevel' => [
                'model'  => 'Default_Model_Studylevel',
                'table'  => 'main_study_level',
                'label'  => 'Study Level',
                'menuId' => defined('STUDYLEVEL_MENU_ID') ? STUDYLEVEL_MENU_ID : 320
            ],
            'StudyField' => [
                'model'  => 'Default_Model_Studyfield',
                'table'  => 'main_study_field',
                'label'  => 'Study Field',
                'menuId' => defined('STUDYFIELD_MENU_ID') ? STUDYFIELD_MENU_ID : 316
            ],
            'Institution' => [
                'model'  => 'Default_Model_Institution',
                'table'  => 'main_institution',
                'label'  => 'Institution',
                'menuId' => defined('INSTITUTION_MENU_ID') ? INSTITUTION_MENU_ID : 312
            ],
            'Skill' => [
                'model'  => 'Default_Model_Skill',
                'table'  => 'main_skill',
                'label'  => 'Skill',
                'menuId' => defined('SKILL_MENU_ID') ? SKILL_MENU_ID : 319
            ],
            'SkillSource' => [
                'model'  => 'Default_Model_Skillsource',
                'table'  => 'main_skill_source',
                'label'  => 'Skill Source',
                'menuId' => defined('SKILLSOURCE_MENU_ID') ? SKILLSOURCE_MENU_ID : 315
            ],
            'Certificate' => [
                'model'  => 'Default_Model_Certificate',
                'table'  => 'main_certificate',
                'label'  => 'Certificate',
                'menuId' => defined('CERTIFICATE_MENU_ID') ? CERTIFICATE_MENU_ID : 329
            ],
            'CertificateProvider' => [
                'model'  => 'Default_Model_Certificateprovider',
                'table'  => 'main_certificate_provider',
                'label'  => 'Certificate Provider',
                'menuId' => defined('CERTIFICATEPROVIDER_MENU_ID') ? CERTIFICATEPROVIDER_MENU_ID : 322
            ]
        ];

        return $map[$targetEntity] ?? null;
    }
}
