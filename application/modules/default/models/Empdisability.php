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
 * Employee Disability Model
 *
 * Manages employee disability profiles, onset dates, and workplace accommodation
 * requirements (`main_emp_disability`).
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empdisability extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_emp_disability';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted employee disability records.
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
            $allowedCols = ['accommodation_notes', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . $search_str . '%');
            }
        }

        $select->order(['employee_id ASC', 'id DESC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieves disability and accommodation records scoped to a single employee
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
            ->from(['ed' => $this->_name])
            ->joinInner(['d' => 'main_disability'], 'ed.disability_id = d.id', [
                'disability_name' => 'd.name',
                'icf_code'        => 'd.icf_code'
            ])
            ->joinInner(['dc' => 'main_disability_category'], 'd.disability_category_id = dc.id', [
                'category_name' => 'dc.name'
            ])
            ->where('ed.employee_id = ?', (int)$employeeId)
            ->where('ed.isactive != 5');

        if ($activeOnly) {
            $select->where('ed.isactive = 1');
        }

        $select->order('d.name ASC');
        return $db->fetchAll($select);
    }

    /**
     * Builds the DataGrid configuration and query for Employee Disabilities.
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
            $searchQuery .= " ed.employee_id = " . (int)$employeeIdFilter . " AND ";
        }

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " ed.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'accommodation_text' && !empty($val)) {
                        $accVal = ($val === 'Yes') ? 1 : 0;
                        $searchQuery .= " ed.accommodation_required = " . $accVal . " AND ";
                    } elseif ($key == 'employee_name') {
                        $searchQuery .= $adapter->quoteInto(" emp.userfullname LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'disability_name') {
                        $searchQuery .= $adapter->quoteInto(" d.name LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'category_name' && !empty($val)) {
                        $searchQuery .= " d.disability_category_id = " . (int)$val . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, " AND ");

        $tableHeaders = [
            'action'             => 'Action',
            'employee_name'      => 'Employee',
            'disability_name'    => 'Disability',
            'category_name'      => 'Category',
            'onset_date'         => 'Onset Date',
            'accommodation_text' => 'Accommodation Req.',
            'status_text'        => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        $catModel = new Default_Model_Disabilitycategory();

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empdisability',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Disabilities',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'category_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $catModel->getPairs(false)
                ],
                'accommodation_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Yes' => 'Yes', 'No' => 'No']
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Constructs the Zend_Db_Select query for the Employee Disabilities DataGrid.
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
            $by = 'ed.isactive';
        } elseif ($by == 'employee_name') {
            $by = 'emp.userfullname';
        } elseif ($by == 'disability_name') {
            $by = 'd.name';
        } elseif ($by == 'category_name') {
            $by = 'dc.name';
        } elseif ($by == 'onset_date') {
            $by = 'ed.onset_date';
        } elseif ($by == 'accommodation_text') {
            $by = 'ed.accommodation_required';
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ed' => $this->_name], [
                'id'                 => 'ed.id',
                'onset_date'         => new Zend_Db_Expr("COALESCE(DATE_FORMAT(ed.onset_date, '%Y-%m-%d'), '-')"),
                'accommodation_text' => new Zend_Db_Expr("CASE WHEN ed.accommodation_required = 1 THEN 'Yes' ELSE 'No' END"),
                'status_text'        => new Zend_Db_Expr("CASE WHEN ed.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ed.employee_id = emp.id', [
                'employee_name' => 'emp.userfullname'
            ])
            ->joinInner(['d' => 'main_disability'], 'ed.disability_id = d.id', [
                'disability_name' => 'd.name'
            ])
            ->joinInner(['dc' => 'main_disability_category'], 'd.disability_category_id = dc.id', [
                'category_name' => 'dc.name'
            ])
            ->where('ed.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order(["$by $sort", 'ed.id DESC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Returns an associative [id => label] pair array of active employee disabilities.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ed' => $this->_name], [
                'id'    => 'ed.id',
                'label' => new Zend_Db_Expr("CONCAT(emp.userfullname, ' - ', d.name)")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ed.employee_id = emp.id', [])
            ->joinInner(['d' => 'main_disability'], 'ed.disability_id = d.id', [])
            ->where('ed.isactive != 5')
            ->order('emp.userfullname ASC');

        if ($activeOnly) {
            $select->where('ed.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Returns active [id => disability_name] pairs scoped to an employee (SSOT IV.6).
     *
     * @param int  $employeeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ed' => $this->_name], [
                'id'   => 'ed.id',
                'name' => 'd.name'
            ])
            ->joinInner(['d' => 'main_disability'], 'ed.disability_id = d.id', [])
            ->where('ed.employee_id = ?', (int)$employeeId)
            ->where('ed.isactive != 5')
            ->order('d.name ASC');

        if ($activeOnly) {
            $select->where('ed.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Retrieves a single non-deleted employee disability record by ID.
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
     * Inserts or updates an employee disability record after verifying composite uniqueness.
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
            if ($this->checkCompositeDuplicate((int)$data['employee_id'], (int)$data['disability_id'], ($id > 0 ? (int)$id : null))) {
                throw new Exception('This employee already has an active record for the selected disability.');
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
     * Soft-deletes an employee disability record.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee Disability record because it is referenced downstream.');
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
     * Checks whether a composite (employee_id, disability_id) record already exists.
     *
     * @param int      $employeeId
     * @param int      $disabilityId
     * @param int|null $excludeId
     * @return bool
     */
    public function checkCompositeDuplicate($employeeId, $disabilityId, $excludeId = null)
    {
        $select = $this->select()
            ->from($this->_name, ['id'])
            ->where('employee_id = ?', (int)$employeeId)
            ->where('disability_id = ?', (int)$disabilityId)
            ->where('isactive != 5')
            ->limit(1);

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
     * Placeholder dependency check.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        return false;
    }
}
