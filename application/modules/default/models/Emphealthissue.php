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
 * Employee Health Issue Model
 *
 * Manages employee medical conditions, polymorphic LIST/SPECIFIC clinical severities,
 * condition status lifecycles, and workplace care instructions (`main_emp_health_issue`).
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Emphealthissue extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_emp_health_issue';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted employee health issue records.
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
            $allowedCols = ['severity_value', 'condition_status', 'clinical_attention', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . $search_str . '%');
            }
        }

        $select->order(['employee_id ASC', 'diagnosed_on DESC', 'id DESC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieves health issue records scoped to a single employee (prepared for future
     * Employee Profile Tab integration).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getByEmployee($employeeId, $activeOnly = false)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ehi' => $this->_name])
            ->joinInner(['hi' => 'main_health_issue'], 'ehi.health_issue_id = hi.id', [
                'issue_name' => 'hi.name',
                'icd_code'   => 'hi.icd_code'
            ])
            ->joinInner(['hs' => 'main_health_severity'], 'hi.health_severity_id = hs.id', [
                'severity_name' => 'hs.name',
                'value_type'    => 'hs.value_type'
            ])
            ->joinLeft(['hsl' => 'main_health_severity_level'], 'ehi.severity_level_id = hsl.id', [
                'severity_level_label' => 'hsl.value'
            ])
            ->where('ehi.employee_id = ?', (int)$employeeId)
            ->where('ehi.isactive != 5');

        if ($activeOnly) {
            $select->where('ehi.isactive = 1')
                ->where('ehi.condition_status != ?', 'Resolved');
        }

        $select->order([
            new Zend_Db_Expr("FIELD(ehi.condition_status, 'Active', 'Managed', 'In Remission', 'Resolved')"),
            'ehi.diagnosed_on DESC'
        ]);

        return $db->fetchAll($select);
    }

    /**
     * Builds the DataGrid configuration and query for Employee Health Issues.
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
        $searchQuery = '';
        $searchArray = [];
        $adapter     = $this->getAdapter();

        if (!empty($employeeIdFilter)) {
            $searchQuery .= " ehi.employee_id = " . (int)$employeeIdFilter . " AND ";
        }

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " ehi.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'condition_status' && !empty($val)) {
                        $searchQuery .= $adapter->quoteInto(" ehi.condition_status = ?", $val) . " AND ";
                    } elseif ($key == 'employee_name') {
                        $searchQuery .= $adapter->quoteInto(" emp.userfullname LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'issue_name') {
                        $searchQuery .= $adapter->quoteInto(" hi.name LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'severity_display') {
                        $searchQuery .= $adapter->quoteInto(" COALESCE(hsl.value, ehi.severity_value, '') LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, " AND ");

        $tableHeaders = [
            'action'           => 'Action',
            'employee_name'    => 'Employee',
            'issue_name'       => 'Health Issue',
            'severity_display' => 'Severity',
            'condition_status' => 'Condition Status',
            'diagnosed_on'     => 'Diagnosed On',
            'status_text'      => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'emphealthissue',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Health Issues',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'condition_status' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''             => 'All',
                        'Active'       => 'Active',
                        'Managed'      => 'Managed',
                        'In Remission' => 'In Remission',
                        'Resolved'     => 'Resolved'
                    ]
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Constructs the Zend_Db_Select query for the Employee Health Issues DataGrid.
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
            $by = 'ehi.isactive';
        } elseif ($by == 'employee_name') {
            $by = 'emp.userfullname';
        } elseif ($by == 'issue_name') {
            $by = 'hi.name';
        } elseif ($by == 'condition_status') {
            $by = 'ehi.condition_status';
        } elseif ($by == 'diagnosed_on') {
            // SSOT IV.20: Qualify raw DATE column for chronological sorting
            $by = 'ehi.diagnosed_on';
        } elseif ($by == 'severity_display') {
            $by = new Zend_Db_Expr("COALESCE(hsl.value, ehi.severity_value, '')");
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ehi' => $this->_name], [
                'id'               => 'ehi.id',
                'severity_display' => new Zend_Db_Expr("COALESCE(hsl.value, ehi.severity_value, '-')"),
                'condition_status' => 'ehi.condition_status',
                'diagnosed_on'     => new Zend_Db_Expr("COALESCE(DATE_FORMAT(ehi.diagnosed_on, '%Y-%m-%d'), '-')"),
                'status_text'      => new Zend_Db_Expr("CASE WHEN ehi.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ehi.employee_id = emp.id', [
                'employee_name' => 'emp.userfullname'
            ])
            ->joinInner(['hi' => 'main_health_issue'], 'ehi.health_issue_id = hi.id', [
                'issue_name' => 'hi.name'
            ])
            ->joinLeft(['hsl' => 'main_health_severity_level'], 'ehi.severity_level_id = hsl.id', [])
            ->where('ehi.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $orderClause = ($by instanceof Zend_Db_Expr) ? new Zend_Db_Expr($by->__toString() . ' ' . $sort) : "$by $sort";
        $select->order([$orderClause, 'ehi.diagnosed_on DESC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Resolves a Health Issue's severity scale mode (LIST vs SPECIFIC) and options.
     *
     * @param int $healthIssueId
     * @return array|null
     */
    public function getHealthIssueSeverityContext($healthIssueId)
    {
        $db = $this->getAdapter();
        $row = $db->fetchRow(
            $db->select()
                ->from(['hi' => 'main_health_issue'], ['id', 'name', 'health_severity_id'])
                ->joinInner(['hs' => 'main_health_severity'], 'hi.health_severity_id = hs.id', [
                    'severity_name' => 'hs.name',
                    'value_type'    => 'hs.value_type'
                ])
                ->where('hi.id = ?', (int)$healthIssueId)
                ->where('hi.isactive != 5')
        );

        if (!$row) {
            return null;
        }

        $options = [];
        if ($row['value_type'] === 'LIST') {
            $levelModel = new Default_Model_Healthseveritylevel();
            $options    = $levelModel->getPairsByHealthseverity((int)$row['health_severity_id'], true);
        }

        $row['level_options'] = $options;
        return $row;
    }

    /**
     * Returns an associative [id => label] pair array of active employee health issues.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ehi' => $this->_name], [
                'id'    => 'ehi.id',
                'label' => new Zend_Db_Expr("CONCAT(emp.userfullname, ' - ', hi.name)")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ehi.employee_id = emp.id', [])
            ->joinInner(['hi' => 'main_health_issue'], 'ehi.health_issue_id = hi.id', [])
            ->where('ehi.isactive != 5')
            ->order('emp.userfullname ASC');

        if ($activeOnly) {
            $select->where('ehi.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Returns active [id => issue_name] pairs scoped to an employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ehi' => $this->_name], [
                'id'   => 'ehi.id',
                'name' => 'hi.name'
            ])
            ->joinInner(['hi' => 'main_health_issue'], 'ehi.health_issue_id = hi.id', [])
            ->where('ehi.employee_id = ?', (int)$employeeId)
            ->where('ehi.isactive != 5')
            ->order('hi.name ASC');

        if ($activeOnly) {
            $select->where('ehi.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Retrieves a single non-deleted employee health issue record by ID.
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
     * Inserts or updates an employee health issue record after validating dates and status.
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
            $diagnosedOn = !empty($data['diagnosed_on']) ? $data['diagnosed_on'] : null;
            $resolvedOn  = !empty($data['resolved_on']) ? $data['resolved_on'] : null;
            $status      = $data['condition_status'] ?? 'Active';

            if ($diagnosedOn !== null && $resolvedOn !== null && $resolvedOn < $diagnosedOn) {
                throw new Exception('Resolved Date cannot be earlier than Diagnosed Date.');
            }

            if ($status === 'Resolved' && $resolvedOn === null) {
                throw new Exception('Resolved Date is required when Condition Status is Resolved.');
            }

            if (!empty($id)) {
                $data['modifiedby']   = $userId;
                $data['modifieddate'] = $now;
                $this->update($data, ['id = ?' => (int)$id]);
                $result = 'update';
            } else {
                $data['createdby']   = $userId;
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
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes an employee health issue record.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Health Issue record because it is referenced downstream.');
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
     * Placeholder dependency check.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        return false;
    }

    /**
     * Validates that the selected Health Issue exists and enforces its severity
     * scale mode (LIST level vs SPECIFIC numeric/string value).
     *
     * @param int         $healthIssueId
     * @param int|null    $severityLevelId
     * @param string|null $severityValue
     * @return array Cleaned ['severity_level_id' => int|null, 'severity_value' => string|null]
     * @throws Exception
     */
    public function validateSeverityPayload($healthIssueId, $severityLevelId, $severityValue)
    {
        $ctx = $this->getHealthIssueSeverityContext($healthIssueId);
        if (!$ctx) {
            throw new Exception('Selected Health Issue does not exist or is inactive.');
        }

        if ($ctx['value_type'] === 'LIST') {
            $lvlId = (int)$severityLevelId;
            if ($lvlId <= 0 || !array_key_exists($lvlId, $ctx['level_options'])) {
                throw new Exception('Please select a valid Severity Level for the chosen health issue.');
            }
            return [
                'severity_level_id' => $lvlId,
                'severity_value'    => null
            ];
        }

        $val = trim((string)$severityValue);
        if ($val === '') {
            throw new Exception('Please enter a Severity Value for the chosen health issue.');
        }
        return [
            'severity_level_id' => null,
            'severity_value'    => $val
        ];
    }
}
