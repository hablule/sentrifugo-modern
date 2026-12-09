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
 * Employee Education Model
 *
 * Manages employee academic qualifications, institutions, study levels,
 * disciplines, GPA/scores, and diploma attestations (`main_emp_education`).
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empeducation extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_emp_education';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted employee education records.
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
            $allowedCols = ['status', 'score_achieved', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . $search_str . '%');
            }
        }

        $select->order(['employee_id ASC', 'end_date DESC', 'start_date DESC', 'id DESC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieves academic history scoped to a single employee (prepared for future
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
            ->from(['ee' => $this->_name])
            ->joinInner(['inst' => 'main_institution'], 'ee.institution_id = inst.id', [
                'institution_name' => 'inst.name'
            ])
            ->joinInner(['sl' => 'main_study_level'], 'ee.study_level_id = sl.id', [
                'study_level_name' => 'sl.name',
                'isced'            => 'sl.isced'
            ])
            ->joinInner(['sf' => 'main_study_field'], 'ee.study_field_id = sf.id', [
                'study_field_name' => 'sf.name',
                'isced_f'          => 'sf.isced_f'
            ])
            ->where('ee.employee_id = ?', (int)$employeeId)
            ->where('ee.isactive != 5');

        if ($activeOnly) {
            $select->where('ee.isactive = 1');
        }

        $select->order([
            new Zend_Db_Expr("FIELD(ee.status, 'Studying', 'Graduated', 'Withdrawn', 'Terminated')"),
            'ee.end_date DESC',
            'ee.start_date DESC'
        ]);

        return $db->fetchAll($select);
    }

    /**
     * Builds the DataGrid configuration and query for Employee Education.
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
            $searchQuery .= " ee.employee_id = " . (int)$employeeIdFilter . " AND ";
        }

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " ee.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'status' && !empty($val)) {
                        $searchQuery .= $adapter->quoteInto(" ee.status = ?", $val) . " AND ";
                    } elseif ($key == 'study_level_name' && !empty($val)) {
                        $searchQuery .= " ee.study_level_id = " . (int)$val . " AND ";
                    } elseif ($key == 'employee_name') {
                        $searchQuery .= $adapter->quoteInto(" emp.userfullname LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'study_field_name') {
                        $searchQuery .= $adapter->quoteInto(" sf.name LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'institution_name') {
                        $searchQuery .= $adapter->quoteInto(" inst.name LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, " AND ");

        $tableHeaders = [
            'action'           => 'Action',
            'employee_name'    => 'Employee',
            'study_level_name' => 'Study Level',
            'study_field_name' => 'Study Field',
            'institution_name' => 'Institution',
            'status'           => 'Academic Status',
            'score_display'    => 'Score / GPA',
            'status_text'      => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        $levelModel      = new Default_Model_Studylevel();
        $levelFilterData = ['' => 'All'] + $levelModel->getPairs(false);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empeducation',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Education',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'study_level_name' => [
                    'type'        => 'select',
                    'filter_data' => $levelFilterData
                ],
                'status' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''           => 'All',
                        'Graduated'  => 'Graduated',
                        'Studying'   => 'Studying',
                        'Withdrawn'  => 'Withdrawn',
                        'Terminated' => 'Terminated'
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
     * Constructs the Zend_Db_Select query for the Employee Education DataGrid.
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
            $by = 'ee.isactive';
        } elseif ($by == 'employee_name') {
            $by = 'emp.userfullname';
        } elseif ($by == 'study_level_name') {
            $by = 'sl.name';
        } elseif ($by == 'study_field_name') {
            $by = 'sf.name';
        } elseif ($by == 'institution_name') {
            $by = 'inst.name';
        } elseif ($by == 'status') {
            $by = 'ee.status';
        } elseif ($by == 'score_display') {
            $by = 'ee.score_achieved';
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ee' => $this->_name], [
                'id'            => 'ee.id',
                'status'        => 'ee.status',
                'score_display' => new Zend_Db_Expr("CASE WHEN ee.score_achieved IS NOT NULL AND ee.score_max IS NOT NULL THEN CONCAT(ee.score_achieved, ' / ', ee.score_max) WHEN ee.score_achieved IS NOT NULL THEN ee.score_achieved ELSE '-' END"),
                'status_text'   => new Zend_Db_Expr("CASE WHEN ee.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ee.employee_id = emp.id', [
                'employee_name' => 'emp.userfullname'
            ])
            ->joinInner(['sl' => 'main_study_level'], 'ee.study_level_id = sl.id', [
                'study_level_name' => 'sl.name'
            ])
            ->joinInner(['sf' => 'main_study_field'], 'ee.study_field_id = sf.id', [
                'study_field_name' => 'sf.name'
            ])
            ->joinInner(['inst' => 'main_institution'], 'ee.institution_id = inst.id', [
                'institution_name' => 'inst.name'
            ])
            ->where('ee.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order(["$by $sort", 'ee.end_date DESC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Returns an associative [id => label] pair array of active employee education records.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ee' => $this->_name], [
                'id'    => 'ee.id',
                'label' => new Zend_Db_Expr("CONCAT(emp.userfullname, ' - ', sl.name, ' in ', sf.name)")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ee.employee_id = emp.id', [])
            ->joinInner(['sl' => 'main_study_level'], 'ee.study_level_id = sl.id', [])
            ->joinInner(['sf' => 'main_study_field'], 'ee.study_field_id = sf.id', [])
            ->where('ee.isactive != 5')
            ->order('emp.userfullname ASC');

        if ($activeOnly) {
            $select->where('ee.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Returns [id => label] pairs scoped to a single employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ee' => $this->_name], [
                'id'    => 'ee.id',
                'label' => new Zend_Db_Expr("CONCAT(sl.name, ' in ', sf.name, ' - ', inst.name)")
            ])
            ->joinInner(['sl' => 'main_study_level'], 'ee.study_level_id = sl.id', [])
            ->joinInner(['sf' => 'main_study_field'], 'ee.study_field_id = sf.id', [])
            ->joinInner(['inst' => 'main_institution'], 'ee.institution_id = inst.id', [])
            ->where('ee.employee_id = ?', (int)$employeeId)
            ->where('ee.isactive != 5')
            ->order('ee.end_date DESC');

        if ($activeOnly) {
            $select->where('ee.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Retrieves a single non-deleted employee education record by ID.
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
     * Inserts or updates an employee education record after validating dates,
     * numeric scores, and composite academic uniqueness.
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
            $startDate     = !empty($data['start_date']) ? $data['start_date'] : null;
            $endDate       = !empty($data['end_date']) ? $data['end_date'] : null;
            $status        = $data['status'] ?? 'Graduated';
            $scoreAchieved = isset($data['score_achieved']) ? trim((string)$data['score_achieved']) : '';
            $scoreMax      = isset($data['score_max']) ? trim((string)$data['score_max']) : '';

            if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
                throw new Exception('End Date cannot be earlier than Start Date.');
            }

            if ($status === 'Graduated' && $endDate === null) {
                throw new Exception('End Date (Graduation Date) is required when Academic Status is Graduated.');
            }

            if ($scoreAchieved !== '' && $scoreMax !== '' && is_numeric($scoreAchieved) && is_numeric($scoreMax)) {
                if ((float)$scoreAchieved > (float)$scoreMax) {
                    throw new Exception('Achieved Score cannot exceed the Maximum Possible Score.');
                }
            }

            if ($this->checkCompositeDuplicate(
                (int)$data['employee_id'],
                (int)$data['institution_id'],
                (int)$data['study_level_id'],
                (int)$data['study_field_id'],
                $startDate,
                ($id > 0 ? (int)$id : null)
            )) {
                throw new Exception('An identical education record already exists for this employee, institution, study level, study field, and start date.');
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
     * Soft-deletes an employee education record.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Education record because it is referenced downstream.');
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
     * Checks whether an identical academic qualification already exists for the employee.
     *
     * @param int         $employeeId
     * @param int         $institutionId
     * @param int         $studyLevelId
     * @param int         $studyFieldId
     * @param string|null $startDate
     * @param int|null    $excludeId
     * @return bool
     */
    public function checkCompositeDuplicate($employeeId, $institutionId, $studyLevelId, $studyFieldId, $startDate = null, $excludeId = null)
    {
        $select = $this->select()
            ->from($this->_name, ['id'])
            ->where('employee_id = ?', (int)$employeeId)
            ->where('institution_id = ?', (int)$institutionId)
            ->where('study_level_id = ?', (int)$studyLevelId)
            ->where('study_field_id = ?', (int)$studyFieldId)
            ->where('isactive != 5')
            ->limit(1);

        if ($startDate !== null) {
            $select->where('start_date = ?', $startDate);
        } else {
            $select->where('start_date IS NULL');
        }

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        return (bool)$this->getAdapter()->fetchOne($select);
    }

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
     * Verifies if downstream references prevent soft-deletion.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        return false;
    }
}
