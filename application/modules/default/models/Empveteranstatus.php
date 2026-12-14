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
 * Employee Veteran Status Model
 *
 * Manages person-level, country-scoped, versioned statutory veteran status
 * determinations (`main_emp_veteran_status`).
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empveteranstatus extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_emp_veteran_status';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted employee veteran status records.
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
            $allowedCols = ['determination_source', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . $search_str . '%');
            }
        }

        $select->order(['employee_id ASC', 'effective_from DESC', 'id DESC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieves versioned veteran status determinations scoped to a single employee
     * (prepared for future Employee Profile Tab integration).
     *
     * @param int  $employeeId
     * @param bool $currentOnly
     * @return array
     */
    public function getByEmployee($employeeId, $currentOnly = false)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['evs' => $this->_name])
            ->joinInner(['c' => 'main_country'], 'evs.country_id = c.id', [
                'country_name' => 'c.name'
            ])
            ->joinInner(['vs' => 'main_veteran_status'], 'evs.veteran_status_id = vs.id', [
                'veteran_status_name' => 'vs.name',
                'veteran_status_code' => 'vs.code'
            ])
            ->where('evs.employee_id = ?', (int)$employeeId)
            ->where('evs.isactive != 5');

        if ($currentOnly) {
            $select->where('evs.effective_to IS NULL')
                ->where('evs.isactive = 1');
        }

        $select->order([
            new Zend_Db_Expr('evs.effective_to IS NULL DESC'),
            'evs.effective_from DESC',
            'c.name ASC'
        ]);

        return $db->fetchAll($select);
    }

    /**
     * Retrieves the currently authoritative determination (effective_to IS NULL)
     * for an employee and country statute pair, if one exists.
     *
     * @param int      $employeeId
     * @param int      $countryId
     * @param int|null $excludeId
     * @return array|null
     */
    public function getCurrentSlice($employeeId, $countryId, $excludeId = null)
    {
        $select = $this->select()
            ->where('employee_id = ?', (int)$employeeId)
            ->where('country_id = ?', (int)$countryId)
            ->where('effective_to IS NULL')
            ->where('isactive = 1');

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : null;
    }

    /**
     * Builds the DataGrid configuration and query for Employee Veteran Statuses.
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
            $searchQuery .= " evs.employee_id = " . (int)$employeeIdFilter . " AND ";
        }

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " evs.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'current_flag') {
                        if ($val === 'Current') {
                            $searchQuery .= " evs.effective_to IS NULL AND ";
                        } elseif ($val === 'Historical') {
                            $searchQuery .= " evs.effective_to IS NOT NULL AND ";
                        }
                    } elseif ($key == 'country_name' && !empty($val)) {
                        $searchQuery .= " evs.country_id = " . (int)$val . " AND ";
                    } elseif ($key == 'determination_source' && !empty($val)) {
                        $searchQuery .= $adapter->quoteInto(" evs.determination_source = ?", $val) . " AND ";
                    } elseif ($key == 'employee_name') {
                        $searchQuery .= $adapter->quoteInto(" emp.userfullname LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'veteran_status_name') {
                        $searchQuery .= $adapter->quoteInto(" vs.name LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, " AND ");

        $tableHeaders = [
            'action'               => 'Action',
            'employee_name'        => 'Employee',
            'country_name'         => 'Jurisdiction',
            'veteran_status_name'  => 'Veteran Status',
            'determination_source' => 'Source',
            'effective_from'       => 'Effective From',
            'current_flag'         => 'Timeline',
            'status_text'          => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        $countryModel = new Default_Model_Country();

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empveteranstatus',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Veteran Status',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'country_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $countryModel->getPairs(false)
                ],
                'determination_source' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''                   => 'All',
                        'Self-Identified'    => 'Self-Identified',
                        'HR Verified'        => 'HR Verified',
                        'Statutory Document' => 'Statutory Document'
                    ]
                ],
                'current_flag' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Current' => 'Current', 'Historical' => 'Historical']
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Constructs the Zend_Db_Select query for the Employee Veteran Status DataGrid.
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
            $by = 'evs.isactive';
        } elseif ($by == 'employee_name') {
            $by = 'emp.userfullname';
        } elseif ($by == 'country_name') {
            $by = 'c.name';
        } elseif ($by == 'veteran_status_name') {
            $by = 'vs.name';
        } elseif ($by == 'determination_source') {
            $by = 'evs.determination_source';
        } elseif ($by == 'effective_from') {
            // SSOT IV.20: Qualify raw DATE column for chronological sorting
            $by = 'evs.effective_from';
        } elseif ($by == 'current_flag') {
            $by = new Zend_Db_Expr('evs.effective_to IS NULL');
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['evs' => $this->_name], [
                'id'                   => 'evs.id',
                'determination_source' => 'evs.determination_source',
                'effective_from'       => new Zend_Db_Expr("DATE_FORMAT(evs.effective_from, '%Y-%m-%d')"),
                'current_flag'         => new Zend_Db_Expr("CASE WHEN evs.effective_to IS NULL THEN 'Current' ELSE CONCAT('Ended ', DATE_FORMAT(evs.effective_to, '%Y-%m-%d')) END"),
                'status_text'          => new Zend_Db_Expr("CASE WHEN evs.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['emp' => 'main_employee'], 'evs.employee_id = emp.id', [
                'employee_name' => 'emp.userfullname'
            ])
            ->joinInner(['c' => 'main_country'], 'evs.country_id = c.id', [
                'country_name' => 'c.name'
            ])
            ->joinInner(['vs' => 'main_veteran_status'], 'evs.veteran_status_id = vs.id', [
                'veteran_status_name' => 'vs.name'
            ])
            ->where('evs.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $orderClause = ($by instanceof Zend_Db_Expr) ? new Zend_Db_Expr($by->__toString() . ' ' . $sort) : "$by $sort";
        $select->order([$orderClause, 'evs.effective_from DESC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Returns an associative [id => label] pair array of active veteran determinations.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['evs' => $this->_name], [
                'id'    => 'evs.id',
                'label' => new Zend_Db_Expr("CONCAT(emp.userfullname, ' - ', vs.name, ' (', c.iso_alpha2, ')')")
            ])
            ->joinInner(['emp' => 'main_employee'], 'evs.employee_id = emp.id', [])
            ->joinInner(['c' => 'main_country'], 'evs.country_id = c.id', [])
            ->joinInner(['vs' => 'main_veteran_status'], 'evs.veteran_status_id = vs.id', [])
            ->where('evs.isactive != 5')
            ->order('emp.userfullname ASC');

        if ($activeOnly) {
            $select->where('evs.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Returns active [id => veteran_status_name] pairs scoped to an employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['evs' => $this->_name], [
                'id'   => 'evs.id',
                'name' => 'vs.name'
            ])
            ->joinInner(['vs' => 'main_veteran_status'], 'evs.veteran_status_id = vs.id', [])
            ->where('evs.employee_id = ?', (int)$employeeId)
            ->where('evs.isactive != 5')
            ->order('evs.effective_from DESC');

        if ($activeOnly) {
            $select->where('evs.isactive = 1')->where('evs.effective_to IS NULL');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Retrieves a single non-deleted employee veteran status record by ID.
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
     * Inserts or updates a versioned employee veteran status determination,
     * validating statute jurisdiction ownership and non-overlapping timelines.
     *
     * @param array    $data
     * @param int|null $id
     * @param string   $saveMode 'correction' or 'version_update'
     * @return int|string
     * @throws Exception
     */
    public function saveRecord(array $data, $id = null, $saveMode = 'correction')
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
            $countryId     = (int)$data['country_id'];
            $vetStatusId   = (int)$data['veteran_status_id'];
            $effectiveFrom = $data['effective_from'];
            $effectiveTo   = !empty($data['effective_to']) ? $data['effective_to'] : null;

            // Enforce veteran status belongs to chosen country statute
            $vsModel = new Default_Model_Veteranstatus();
            $vsRow   = $vsModel->getRecordById($vetStatusId);
            if (!$vsRow || (int)$vsRow['country_id'] !== $countryId) {
                throw new Exception('Selected Veteran Status does not belong to the chosen Country jurisdiction.');
            }

            if ($effectiveTo !== null && $effectiveTo < $effectiveFrom) {
                throw new Exception('Effective To date cannot be earlier than Effective From date.');
            }

            if (!empty($id) && $saveMode === 'version_update') {
                $existing = $this->getRecordById((int)$id);
                if (!$existing) {
                    throw new Exception('Existing veteran status determination not found.');
                }
                if ($existing['effective_to'] !== null) {
                    throw new Exception('Cannot supersede an already closed historical determination.');
                }
                if ($effectiveFrom <= $existing['effective_from']) {
                    throw new Exception('New determination Effective From date must be later than the current determination start date (' . $existing['effective_from'] . ').');
                }

                $priorCloseDate = date('Y-m-d', strtotime($effectiveFrom . ' -1 day'));
                $this->update([
                    'effective_to' => $priorCloseDate,
                    'modifiedby'   => $userId,
                    'modifieddate' => $now
                ], ['id = ?' => (int)$id]);

                $data['effective_to'] = null;
                $data['createdby']    = $userId;
                $data['createddate']  = $now;
                $this->insert($data);
                $result = (int)$db->lastInsertId($this->_name);
            } elseif (!empty($id)) {
                if ($this->hasDateOverlap($employeeId, $countryId, $effectiveFrom, $effectiveTo, (int)$id)) {
                    throw new Exception('The specified effective date range overlaps with an existing determination for this employee and country.');
                }
                if ($effectiveTo === null && (int)($data['isactive'] ?? 1) === 1) {
                    $otherCurrent = $this->getCurrentSlice($employeeId, $countryId, (int)$id);
                    if ($otherCurrent) {
                        throw new Exception('Another active current determination already exists for this employee and country.');
                    }
                }

                $data['modifiedby']   = $userId;
                $data['modifieddate'] = $now;
                $this->update($data, ['id = ?' => (int)$id]);
                $result = 'update';
            } else {
                $currentSlice = ($effectiveTo === null && (int)($data['isactive'] ?? 1) === 1)
                    ? $this->getCurrentSlice($employeeId, $countryId)
                    : null;

                if ($currentSlice) {
                    if ($effectiveFrom <= $currentSlice['effective_from']) {
                        throw new Exception('An active current determination already exists starting ' . $currentSlice['effective_from'] . '. Use a later Effective From date to version it, or edit the existing record.');
                    }
                    $priorCloseDate = date('Y-m-d', strtotime($effectiveFrom . ' -1 day'));
                    $this->update([
                        'effective_to' => $priorCloseDate,
                        'modifiedby'   => $userId,
                        'modifieddate' => $now
                    ], ['id = ?' => (int)$currentSlice['id']]);
                } elseif ($this->hasDateOverlap($employeeId, $countryId, $effectiveFrom, $effectiveTo)) {
                    throw new Exception('The specified effective date range overlaps with an existing historical determination for this employee and country.');
                }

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
     * Soft-deletes an employee veteran status record.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Veteran Status determination because it is referenced downstream.');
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
     * Checks for overlapping [effective_from, effective_to] determinations for the same
     * employee and country jurisdiction.
     *
     * @param int         $employeeId
     * @param int         $countryId
     * @param string      $effectiveFrom
     * @param string|null $effectiveTo
     * @param int|null    $excludeId
     * @return bool
     */
    public function hasDateOverlap($employeeId, $countryId, $effectiveFrom, $effectiveTo = null, $excludeId = null)
    {
        $db     = $this->getAdapter();
        $endVal = $effectiveTo ?? '9999-12-31';

        $select = $db->select()
            ->from($this->_name, ['id'])
            ->where('employee_id = ?', (int)$employeeId)
            ->where('country_id = ?', (int)$countryId)
            ->where('isactive != 5')
            ->where('effective_from <= ?', $endVal)
            ->where("COALESCE(effective_to, '9999-12-31') >= ?", $effectiveFrom)
            ->limit(1);

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        return (bool)$db->fetchOne($select);
    }
}
