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
 * Employee Skill Model
 *
 * Manages the effective-dated employee skill progression ledger (`main_emp_skill`),
 * enforcing leaf-only skills, polymorphic LIST/SPECIFIC measurement rules, optional
 * EQF competency tiers, and non-overlapping temporal slices.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empskill extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_emp_skill';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted employee skill records.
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
            $allowedCols = ['measurement_value', 'description'];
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
     * Retrieves skill records scoped to a single employee (prepared for future
     * Employee Profile Tab integration).
     *
     * @param int  $employeeId
     * @param bool $currentOnly
     * @return array
     */
    public function getByEmployee($employeeId, $currentOnly = false)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['es' => $this->_name])
            ->joinInner(['s' => 'main_skill'], 'es.skill_id = s.id', [
                'skill_name' => 's.name',
                'skill_code' => 's.code'
            ])
            ->joinInner(['ss' => 'main_skill_source'], 'es.skill_source_id = ss.id', [
                'source_name' => 'ss.name'
            ])
            ->joinInner(['m' => 'main_measurement'], 's.measurement_id = m.id', [
                'measurement_name' => 'm.name',
                'value_type'       => 'm.value_type'
            ])
            ->joinLeft(['mi' => 'main_measurement_index'], 'es.measurement_index_id = mi.id', [
                'index_label' => 'mi.value'
            ])
            ->joinLeft(['cl' => 'main_competency_level'], 'es.competency_level_id = cl.id', [
                'competency_name' => 'cl.name'
            ])
            ->where('es.employee_id = ?', (int)$employeeId)
            ->where('es.isactive != 5');

        if ($currentOnly) {
            $select->where('es.effective_to IS NULL')
                ->where('es.isactive = 1');
        }

        $select->order([
            new Zend_Db_Expr('es.effective_to IS NULL DESC'),
            'es.effective_from DESC',
            's.name ASC'
        ]);

        return $db->fetchAll($select);
    }

    /**
     * Retrieves the currently active open slice (effective_to IS NULL) for an
     * employee and skill pair, if one exists.
     *
     * @param int      $employeeId
     * @param int      $skillId
     * @param int|null $excludeId
     * @return array|null
     */
    public function getCurrentSlice($employeeId, $skillId, $excludeId = null)
    {
        $select = $this->select()
            ->where('employee_id = ?', (int)$employeeId)
            ->where('skill_id = ?', (int)$skillId)
            ->where('effective_to IS NULL')
            ->where('isactive = 1');

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : null;
    }

    /**
     * Builds the DataGrid configuration and query for Employee Skills.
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
            $searchQuery .= " es.employee_id = " . (int)$employeeIdFilter . " AND ";
        }

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " es.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'current_flag') {
                        if ($val === 'Current') {
                            $searchQuery .= " es.effective_to IS NULL AND ";
                        } elseif ($val === 'Historical') {
                            $searchQuery .= " es.effective_to IS NOT NULL AND ";
                        }
                    } elseif ($key == 'employee_name') {
                        $searchQuery .= $adapter->quoteInto(" emp.userfullname LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'skill_name') {
                        $searchQuery .= $adapter->quoteInto(" s.name LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'competency_name' && !empty($val)) {
                        $searchQuery .= " es.competency_level_id = " . (int)$val . " AND ";
                    } elseif ($key == 'proficiency_display') {
                        $searchQuery .= $adapter->quoteInto(" COALESCE(mi.value, es.measurement_value, '') LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, " AND ");

        $tableHeaders = [
            'action'              => 'Action',
            'employee_name'       => 'Employee',
            'skill_name'          => 'Skill',
            'proficiency_display' => 'Proficiency / Value',
            'competency_name'     => 'Competency Tier',
            'effective_from'      => 'Effective From',
            'current_flag'        => 'Timeline',
            'status_text'         => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        $compModel      = new Default_Model_Competencylevel();
        $compFilterData = ['' => 'All'] + $compModel->getPairs(false);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empskill',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Skills',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'competency_name' => [
                    'type'        => 'select',
                    'filter_data' => $compFilterData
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
     * Constructs the Zend_Db_Select query for the Employee Skills DataGrid.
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
            $by = 'es.isactive';
        } elseif ($by == 'employee_name') {
            $by = 'emp.userfullname';
        } elseif ($by == 'skill_name') {
            $by = 's.name';
        } elseif ($by == 'competency_name') {
            $by = 'cl.name';
        } elseif ($by == 'effective_from') {
            // SSOT IV.20: Qualify raw DATE column for chronological sorting
            $by = 'es.effective_from';
        } elseif ($by == 'current_flag') {
            $by = new Zend_Db_Expr('es.effective_to IS NULL');
        } elseif ($by == 'proficiency_display') {
            $by = new Zend_Db_Expr("COALESCE(mi.value, es.measurement_value, '')");
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['es' => $this->_name], [
                'id'                  => 'es.id',
                'proficiency_display' => new Zend_Db_Expr("COALESCE(mi.value, es.measurement_value, '-')"),
                'effective_from'      => new Zend_Db_Expr("DATE_FORMAT(es.effective_from, '%Y-%m-%d')"),
                'current_flag'        => new Zend_Db_Expr("CASE WHEN es.effective_to IS NULL THEN 'Current' ELSE CONCAT('Ended ', DATE_FORMAT(es.effective_to, '%Y-%m-%d')) END"),
                'status_text'         => new Zend_Db_Expr("CASE WHEN es.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['emp' => 'main_employee'], 'es.employee_id = emp.id', [
                'employee_name' => 'emp.userfullname'
            ])
            ->joinInner(['s' => 'main_skill'], 'es.skill_id = s.id', [
                'skill_name' => 's.name'
            ])
            ->joinLeft(['mi' => 'main_measurement_index'], 'es.measurement_index_id = mi.id', [])
            ->joinLeft(['cl' => 'main_competency_level'], 'es.competency_level_id = cl.id', [
                'competency_name' => new Zend_Db_Expr("COALESCE(cl.name, '-')")
            ])
            ->where('es.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $orderClause = ($by instanceof Zend_Db_Expr) ? new Zend_Db_Expr($by->__toString() . ' ' . $sort) : "$by $sort";
        $select->order([$orderClause, 'es.effective_from DESC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Returns an associative [id => label] pair array of active employee skill entries.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['es' => $this->_name], [
                'id'    => 'es.id',
                'label' => new Zend_Db_Expr("CONCAT(emp.userfullname, ' - ', s.name)")
            ])
            ->joinInner(['emp' => 'main_employee'], 'es.employee_id = emp.id', [])
            ->joinInner(['s' => 'main_skill'], 'es.skill_id = s.id', [])
            ->where('es.isactive != 5')
            ->order('emp.userfullname ASC');

        if ($activeOnly) {
            $select->where('es.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Returns active [id => skill_name] pairs for a specific employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['es' => $this->_name], [
                'id'   => 'es.id',
                'name' => 's.name'
            ])
            ->joinInner(['s' => 'main_skill'], 'es.skill_id = s.id', [])
            ->where('es.employee_id = ?', (int)$employeeId)
            ->where('es.isactive != 5')
            ->order('s.name ASC');

        if ($activeOnly) {
            $select->where('es.isactive = 1')->where('es.effective_to IS NULL');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Retrieves a single non-deleted employee skill record by ID.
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
     * Resolves a skill's measurement metadata and available LIST options for AJAX UI updates.
     *
     * @param int $skillId
     * @return array|null
     */
    public function getSkillMeasurementContext($skillId)
    {
        $db = $this->getAdapter();
        $row = $db->fetchRow(
            $db->select()
                ->from(['s' => 'main_skill'], ['id', 'name', 'is_summary', 'measurement_id'])
                ->joinInner(['m' => 'main_measurement'], 's.measurement_id = m.id', [
                    'measurement_name' => 'm.name',
                    'value_type'       => 'm.value_type'
                ])
                ->where('s.id = ?', (int)$skillId)
                ->where('s.isactive != 5')
        );

        if (!$row) {
            return null;
        }

        $options = [];
        if ($row['value_type'] === 'LIST') {
            $indexModel = new Default_Model_Measurementindex();
            $options    = $indexModel->getPairsByMeasurement((int)$row['measurement_id'], true);
        }

        $row['index_options'] = $options;
        return $row;
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates an employee skill record, handling both in-place corrections
     * and effective-dated proficiency progression slices atomically.
     *
     * @param array    $data
     * @param int|null $id
     * @param string   $saveMode 'correction' (in-place update) or 'progression' (close current & insert new)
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
            $skillId       = (int)$data['skill_id'];
            $effectiveFrom = $data['effective_from'];
            $effectiveTo   = !empty($data['effective_to']) ? $data['effective_to'] : null;

            if ($effectiveTo !== null && $effectiveTo < $effectiveFrom) {
                throw new Exception('Effective To date cannot be earlier than Effective From date.');
            }

            if (!empty($id) && $saveMode === 'progression') {
                $existing = $this->getRecordById((int)$id);
                if (!$existing) {
                    throw new Exception('Existing employee skill record not found.');
                }
                if ($existing['effective_to'] !== null) {
                    throw new Exception('Cannot log a progression from an already closed historical slice.');
                }
                if ($effectiveFrom <= $existing['effective_from']) {
                    throw new Exception('New progression Effective From date must be later than the current slice start date (' . $existing['effective_from'] . ').');
                }

                // Close prior active slice one day before new slice starts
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
                // In-place correction
                if ($this->hasDateOverlap($employeeId, $skillId, $effectiveFrom, $effectiveTo, (int)$id)) {
                    throw new Exception('The specified effective date range overlaps with an existing skill progression slice for this employee.');
                }
                if ($effectiveTo === null && (int)($data['isactive'] ?? 1) === 1) {
                    $otherCurrent = $this->getCurrentSlice($employeeId, $skillId, (int)$id);
                    if ($otherCurrent) {
                        throw new Exception('Another active current record already exists for this employee and skill.');
                    }
                }

                $data['modifiedby']   = $userId;
                $data['modifieddate'] = $now;
                $this->update($data, ['id = ?' => (int)$id]);
                $result = 'update';
            } else {
                // New record: if an open current slice already exists, supersede it cleanly if effectiveFrom > existing.effective_from
                $currentSlice = ($effectiveTo === null && (int)($data['isactive'] ?? 1) === 1)
                    ? $this->getCurrentSlice($employeeId, $skillId)
                    : null;

                if ($currentSlice) {
                    if ($effectiveFrom <= $currentSlice['effective_from']) {
                        throw new Exception('An active current slice already exists starting ' . $currentSlice['effective_from'] . '. Use a later Effective From date to log progression, or edit the existing record.');
                    }
                    $priorCloseDate = date('Y-m-d', strtotime($effectiveFrom . ' -1 day'));
                    $this->update([
                        'effective_to' => $priorCloseDate,
                        'modifiedby'   => $userId,
                        'modifieddate' => $now
                    ], ['id = ?' => (int)$currentSlice['id']]);
                } elseif ($this->hasDateOverlap($employeeId, $skillId, $effectiveFrom, $effectiveTo)) {
                    throw new Exception('The specified effective date range overlaps with an existing historical slice for this employee and skill.');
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
     * Soft-deletes an employee skill record.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Skill record because it is referenced downstream.');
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
     * Checks whether the employee skill record has downstream locks.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        return false;
    }

    /**
     * Checks for overlapping [effective_from, effective_to] slices for the same employee and skill.
     *
     * @param int         $employeeId
     * @param int         $skillId
     * @param string      $effectiveFrom
     * @param string|null $effectiveTo
     * @param int|null    $excludeId
     * @return bool
     */
    public function hasDateOverlap($employeeId, $skillId, $effectiveFrom, $effectiveTo = null, $excludeId = null)
    {
        $db     = $this->getAdapter();
        $endVal = $effectiveTo ?? '9999-12-31';

        $select = $db->select()
            ->from($this->_name, ['id'])
            ->where('employee_id = ?', (int)$employeeId)
            ->where('skill_id = ?', (int)$skillId)
            ->where('isactive != 5')
            ->where('effective_from <= ?', $endVal)
            ->where("COALESCE(effective_to, '9999-12-31') >= ?", $effectiveFrom)
            ->limit(1);

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        return (bool)$db->fetchOne($select);
    }

    /**
     * Validates that the selected skill is a Leaf Skill and enforces its measurement
     * mode (LIST index vs SPECIFIC numeric/string value).
     *
     * @param int         $skillId
     * @param int|null    $measurementIndexId
     * @param string|null $measurementValue
     * @return array Cleaned ['measurement_index_id' => int|null, 'measurement_value' => string|null]
     * @throws Exception
     */
    public function validateSkillMeasurementPayload($skillId, $measurementIndexId, $measurementValue)
    {
        $ctx = $this->getSkillMeasurementContext($skillId);
        if (!$ctx) {
            throw new Exception('Selected Skill does not exist or is inactive.');
        }

        if ((int)$ctx['is_summary'] === 1) {
            throw new Exception('Summary Group nodes cannot be assigned to employees. Please select a Leaf Skill.');
        }

        if ($ctx['value_type'] === 'LIST') {
            $idxId = (int)$measurementIndexId;
            if ($idxId <= 0 || !array_key_exists($idxId, $ctx['index_options'])) {
                throw new Exception('Please select a valid Measurement Index value for the chosen skill.');
            }
            return [
                'measurement_index_id' => $idxId,
                'measurement_value'    => null
            ];
        }

        // SPECIFIC mode
        $val = trim((string)$measurementValue);
        if ($val === '') {
            throw new Exception('Please enter a Measurement Value for the chosen skill.');
        }
        return [
            'measurement_index_id' => null,
            'measurement_value'    => $val
        ];
    }
}
