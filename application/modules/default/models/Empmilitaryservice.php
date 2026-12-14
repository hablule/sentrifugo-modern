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
 * Employee Military Service Model
 *
 * Manages employee military service periods, cascading Armed Force / Branch /
 * Duty Type / Rank relationships, establishment temporal bounds, and strict
 * closed-period discharge characterization (`main_emp_military_service`).
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empmilitaryservice extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_emp_military_service';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted employee military service records.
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
            $allowedCols = ['service_number', 'special_training', 'awards', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . $search_str . '%');
            }
        }

        $select->order(['employee_id ASC', 'service_start_date DESC', 'id DESC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieves cascading Branch, Service Type, and Discharge Type options for an Armed Force.
     *
     * @param int  $armedForceId
     * @param bool $activeOnly
     * @return array
     */
    public function getArmedForceCascadeData($armedForceId, $activeOnly = true)
    {
        $branchModel    = new Default_Model_Militarybranch();
        $svcTypeModel   = new Default_Model_Militaryservicetype();
        $dischargeModel = new Default_Model_Militarydischargetype();

        return [
            'branches'        => $branchModel->getPairsByArmedforce((int)$armedForceId, $activeOnly),
            'service_types'   => $svcTypeModel->getPairsByArmedforce((int)$armedForceId, $activeOnly),
            'discharge_types' => $dischargeModel->getPairsByArmedforce((int)$armedForceId, $activeOnly)
        ];
    }

    /**
     * Retrieves military service periods scoped to a single employee
     * (prepared for future Employee Profile Tab integration).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getByEmployee($employeeId, $activeOnly = false)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ems' => $this->_name])
            ->joinInner(['af' => 'main_armed_force'], 'ems.armed_force_id = af.id', [
                'armed_force_name' => 'af.name'
            ])
            ->joinInner(['c' => 'main_country'], 'af.country_id = c.id', [
                'country_name' => 'c.name'
            ])
            ->joinInner(['mb' => 'main_military_branch'], 'ems.military_branch_id = mb.id', [
                'branch_name' => 'mb.name'
            ])
            ->joinInner(['mst' => 'main_military_service_type'], 'ems.military_service_type_id = mst.id', [
                'service_type_name' => 'mst.name'
            ])
            ->joinLeft(['mr' => 'main_military_rank'], 'ems.military_rank_id = mr.id', [
                'rank_name' => 'mr.name'
            ])
            ->joinLeft(['mdt' => 'main_military_discharge_type'], 'ems.discharge_type_id = mdt.id', [
                'discharge_name' => 'mdt.name'
            ])
            ->where('ems.employee_id = ?', (int)$employeeId)
            ->where('ems.isactive != 5');

        if ($activeOnly) {
            $select->where('ems.isactive = 1');
        }

        $select->order([
            new Zend_Db_Expr('ems.service_end_date IS NULL DESC'),
            'ems.service_start_date DESC'
        ]);

        return $db->fetchAll($select);
    }

    /**
     * Builds the DataGrid configuration and query for Employee Military Service.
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
            $searchQuery .= " ems.employee_id = " . (int)$employeeIdFilter . " AND ";
        }

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " ems.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'armed_force_name' && !empty($val)) {
                        $searchQuery .= " ems.armed_force_id = " . (int)$val . " AND ";
                    } elseif ($key == 'employee_name') {
                        $searchQuery .= $adapter->quoteInto(" emp.userfullname LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'branch_name') {
                        $searchQuery .= $adapter->quoteInto(" mb.name LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'rank_name') {
                        $searchQuery .= $adapter->quoteInto(" COALESCE(mr.name, '') LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, " AND ");

        $tableHeaders = [
            'action'             => 'Action',
            'employee_name'      => 'Employee',
            'armed_force_name'   => 'Armed Force',
            'branch_name'        => 'Branch',
            'rank_name'          => 'Rank',
            'service_start_date' => 'Start Date',
            'service_end_date'   => 'End Date',
            'status_text'        => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        $afModel = new Default_Model_Armedforce();

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empmilitaryservice',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Military Service',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'armed_force_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $afModel->getPairs(false)
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Constructs the Zend_Db_Select query for the Employee Military Service DataGrid.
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
            $by = 'ems.isactive';
        } elseif ($by == 'employee_name') {
            $by = 'emp.userfullname';
        } elseif ($by == 'armed_force_name') {
            $by = 'af.name';
        } elseif ($by == 'branch_name') {
            $by = 'mb.name';
        } elseif ($by == 'rank_name') {
            $by = new Zend_Db_Expr("COALESCE(mr.name, '')");
        } elseif ($by == 'service_start_date') {
            // SSOT IV.20: Qualify raw DATE column for chronological sorting
            $by = 'ems.service_start_date';
        } elseif ($by == 'service_end_date') {
            $by = 'ems.service_end_date';
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ems' => $this->_name], [
                'id'                 => 'ems.id',
                'service_start_date' => new Zend_Db_Expr("DATE_FORMAT(ems.service_start_date, '%Y-%m-%d')"),
                'service_end_date'   => new Zend_Db_Expr("COALESCE(DATE_FORMAT(ems.service_end_date, '%Y-%m-%d'), 'Serving')"),
                'status_text'        => new Zend_Db_Expr("CASE WHEN ems.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ems.employee_id = emp.id', [
                'employee_name' => 'emp.userfullname'
            ])
            ->joinInner(['af' => 'main_armed_force'], 'ems.armed_force_id = af.id', [
                'armed_force_name' => 'af.name'
            ])
            ->joinInner(['mb' => 'main_military_branch'], 'ems.military_branch_id = mb.id', [
                'branch_name' => 'mb.name'
            ])
            ->joinLeft(['mr' => 'main_military_rank'], 'ems.military_rank_id = mr.id', [
                'rank_name' => new Zend_Db_Expr("COALESCE(mr.name, '-')")
            ])
            ->where('ems.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $orderClause = ($by instanceof Zend_Db_Expr) ? new Zend_Db_Expr($by->__toString() . ' ' . $sort) : "$by $sort";
        $select->order([$orderClause, 'ems.service_start_date DESC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Returns an associative [id => label] pair array of active military service records.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ems' => $this->_name], [
                'id'    => 'ems.id',
                'label' => new Zend_Db_Expr("CONCAT(emp.userfullname, ' - ', mb.name, ' (', ems.service_start_date, ')')")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ems.employee_id = emp.id', [])
            ->joinInner(['mb' => 'main_military_branch'], 'ems.military_branch_id = mb.id', [])
            ->where('ems.isactive != 5')
            ->order('emp.userfullname ASC');

        if ($activeOnly) {
            $select->where('ems.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Returns active [id => label] pairs scoped to an employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ems' => $this->_name], [
                'id'    => 'ems.id',
                'label' => new Zend_Db_Expr("CONCAT(mb.name, ' (', ems.service_start_date, ')')")
            ])
            ->joinInner(['mb' => 'main_military_branch'], 'ems.military_branch_id = mb.id', [])
            ->where('ems.employee_id = ?', (int)$employeeId)
            ->where('ems.isactive != 5')
            ->order('ems.service_start_date DESC');

        if ($activeOnly) {
            $select->where('ems.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Retrieves a single non-deleted employee military service record by ID.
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
     * Inserts or updates an employee military service period after validating
     * hierarchical ownership, establishment date bounds, and closed-period discharge rules.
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
            $this->validateServicePeriodPayload($data);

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
     * Soft-deletes an employee military service record.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Military Service record because it is referenced downstream.');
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
     * Validates hierarchical parent ownership, establishment existence dates, and
     * closed-period-only mandatory discharge rules.
     *
     * @param array $data
     * @return void
     * @throws Exception
     */
    public function validateServicePeriodPayload(array $data)
    {
        $armedForceId  = (int)($data['armed_force_id'] ?? 0);
        $branchId      = (int)($data['military_branch_id'] ?? 0);
        $serviceTypeId = (int)($data['military_service_type_id'] ?? 0);
        $rankId        = !empty($data['military_rank_id']) ? (int)$data['military_rank_id'] : null;
        $dischargeId   = !empty($data['discharge_type_id']) ? (int)$data['discharge_type_id'] : null;
        $startDate     = $data['service_start_date'];
        $endDate       = !empty($data['service_end_date']) ? $data['service_end_date'] : null;

        $afModel = new Default_Model_Armedforce();
        $afRow   = $afModel->getRecordById($armedForceId);
        if (!$afRow) {
            throw new Exception('Selected Armed Force establishment was not found.');
        }

        $branchModel = new Default_Model_Militarybranch();
        $branchRow   = $branchModel->getRecordById($branchId);
        if (!$branchRow || (int)$branchRow['armed_force_id'] !== $armedForceId) {
            throw new Exception('Selected Military Branch does not belong to the chosen Armed Force establishment.');
        }

        $svcTypeModel = new Default_Model_Militaryservicetype();
        $svcTypeRow   = $svcTypeModel->getRecordById($serviceTypeId);
        if (!$svcTypeRow || (int)$svcTypeRow['armed_force_id'] !== $armedForceId) {
            throw new Exception('Selected Service Type does not belong to the chosen Armed Force establishment.');
        }

        if ($rankId !== null) {
            $rankModel = new Default_Model_Militaryrank();
            $rankRow   = $rankModel->getRecordById($rankId);
            if (!$rankRow || (int)$rankRow['military_branch_id'] !== $branchId) {
                throw new Exception('Selected Military Rank does not belong to the chosen Military Branch.');
            }
        }

        if ($endDate !== null && $endDate < $startDate) {
            throw new Exception('Service End Date cannot be earlier than Service Start Date.');
        }

        // Closed-Period Discharge Rule
        if ($endDate === null && $dischargeId !== null) {
            throw new Exception('Discharge Type applies only to closed service periods (Service End Date must be set).');
        }
        if ($endDate !== null) {
            if ($dischargeId === null) {
                throw new Exception('Discharge Type is mandatory when Service End Date is specified.');
            }
            $dischargeModel = new Default_Model_Militarydischargetype();
            $dischargeRow   = $dischargeModel->getRecordById($dischargeId);
            if (!$dischargeRow || (int)$dischargeRow['armed_force_id'] !== $armedForceId) {
                throw new Exception('Selected Discharge Type does not belong to the chosen Armed Force establishment.');
            }
        }

        // Institutional Existence Bounds
        if ($startDate < $afRow['effective_from'] || (!empty($afRow['effective_to']) && $startDate > $afRow['effective_to'])) {
            throw new Exception("Service Start Date ($startDate) falls outside the Armed Force existence period ({$afRow['effective_from']} to " . ($afRow['effective_to'] ?? 'Present') . ').');
        }
        if ($endDate !== null && !empty($afRow['effective_to']) && $endDate > $afRow['effective_to']) {
            throw new Exception("Service End Date ($endDate) exceeds the Armed Force retirement date ({$afRow['effective_to']}).");
        }
        if ($startDate < $branchRow['effective_from'] || (!empty($branchRow['effective_to']) && $startDate > $branchRow['effective_to'])) {
            throw new Exception("Service Start Date ($startDate) falls outside the Military Branch existence period ({$branchRow['effective_from']} to " . ($branchRow['effective_to'] ?? 'Present') . ').');
        }
        if ($endDate !== null && !empty($branchRow['effective_to']) && $endDate > $branchRow['effective_to']) {
            throw new Exception("Service End Date ($endDate) exceeds the Military Branch retirement date ({$branchRow['effective_to']}).");
        }
    }
}
