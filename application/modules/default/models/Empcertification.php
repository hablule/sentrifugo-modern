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
 * Employee Certification Model
 *
 * Manages employee professional certifications, issuing providers, credential
 * verification metadata, validity windows, and renewal chains (`main_emp_certification`).
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Empcertification extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_emp_certification';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted employee certification records.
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
            $allowedCols = ['credential_number', 'credential_status', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . $search_str . '%');
            }
        }

        $select->order(['employee_id ASC', 'issued_date DESC', 'id DESC']);

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Retrieves certification records scoped to a single employee (prepared for future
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
            ->from(['ec' => $this->_name])
            ->joinInner(['c' => 'main_certificate'], 'ec.certificate_id = c.id', [
                'certificate_name' => 'c.name',
                'certificate_code' => 'c.code',
                'exam_code'        => 'c.exam_code'
            ])
            ->joinInner(['cc' => 'main_certificate_category'], 'c.certificate_category_id = cc.id', [
                'category_name' => 'cc.name'
            ])
            ->joinLeft(['cp' => 'main_certificate_provider'], 'ec.provider_id = cp.id', [
                'provider_name' => new Zend_Db_Expr("COALESCE(cp.name, 'Vendor-Agnostic')")
            ])
            ->where('ec.employee_id = ?', (int)$employeeId)
            ->where('ec.isactive != 5');

        if ($activeOnly) {
            $select->where('ec.isactive = 1')
                ->where('ec.credential_status = ?', 'Active');
        }

        $select->order([
            new Zend_Db_Expr("FIELD(ec.credential_status, 'Active', 'Pending Renewal', 'Expired', 'Revoked')"),
            'ec.issued_date DESC'
        ]);

        return $db->fetchAll($select);
    }

    /**
     * Resolves a certificate's default provider, category, and exam code metadata
     * for dynamic UI selection.
     *
     * @param int $certificateId
     * @return array|null
     */
    public function getCertificateMeta($certificateId)
    {
        $db = $this->getAdapter();
        return $db->fetchRow(
            $db->select()
                ->from(['c' => 'main_certificate'], ['id', 'code', 'name', 'exam_code', 'provider_id'])
                ->joinInner(['cc' => 'main_certificate_category'], 'c.certificate_category_id = cc.id', [
                    'category_name' => 'cc.name'
                ])
                ->joinLeft(['cp' => 'main_certificate_provider'], 'c.provider_id = cp.id', [
                    'provider_name' => 'cp.name'
                ])
                ->where('c.id = ?', (int)$certificateId)
                ->where('c.isactive != 5')
        );
    }

    /**
     * Builds the DataGrid configuration and query for Employee Certifications.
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
            $searchQuery .= " ec.employee_id = " . (int)$employeeIdFilter . " AND ";
        }

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " ec.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'credential_status' && !empty($val)) {
                        $searchQuery .= $adapter->quoteInto(" ec.credential_status = ?", $val) . " AND ";
                    } elseif ($key == 'employee_name') {
                        $searchQuery .= $adapter->quoteInto(" emp.userfullname LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'certificate_name') {
                        $searchQuery .= $adapter->quoteInto(" c.name LIKE ?", '%' . $val . '%') . " AND ";
                    } elseif ($key == 'provider_name') {
                        $searchQuery .= $adapter->quoteInto(" COALESCE(cp.name, 'Vendor-Agnostic') LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = rtrim($searchQuery, " AND ");

        $tableHeaders = [
            'action'            => 'Action',
            'employee_name'     => 'Employee',
            'certificate_name'  => 'Certificate',
            'provider_name'     => 'Provider',
            'issued_date'       => 'Issued On',
            'expiry_date'       => 'Expires On',
            'credential_status' => 'Credential Status',
            'status_text'       => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'empcertification',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Certifications',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'credential_status' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''                => 'All',
                        'Active'          => 'Active',
                        'Pending Renewal' => 'Pending Renewal',
                        'Expired'         => 'Expired',
                        'Revoked'         => 'Revoked'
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
     * Constructs the Zend_Db_Select query for the Employee Certifications DataGrid.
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
            $by = 'ec.isactive';
        } elseif ($by == 'employee_name') {
            $by = 'emp.userfullname';
        } elseif ($by == 'certificate_name') {
            $by = 'c.name';
        } elseif ($by == 'provider_name') {
            $by = new Zend_Db_Expr("COALESCE(cp.name, 'Vendor-Agnostic')");
        } elseif ($by == 'issued_date') {
            // SSOT IV.20: Qualify raw DATE column for chronological sorting
            $by = 'ec.issued_date';
        } elseif ($by == 'expiry_date') {
            $by = 'ec.expiry_date';
        } elseif ($by == 'credential_status') {
            $by = 'ec.credential_status';
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ec' => $this->_name], [
                'id'                => 'ec.id',
                'issued_date'       => new Zend_Db_Expr("DATE_FORMAT(ec.issued_date, '%Y-%m-%d')"),
                'expiry_date'       => new Zend_Db_Expr("COALESCE(DATE_FORMAT(ec.expiry_date, '%Y-%m-%d'), 'No Expiry')"),
                'credential_status' => 'ec.credential_status',
                'status_text'       => new Zend_Db_Expr("CASE WHEN ec.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ec.employee_id = emp.id', [
                'employee_name' => 'emp.userfullname'
            ])
            ->joinInner(['c' => 'main_certificate'], 'ec.certificate_id = c.id', [
                'certificate_name' => 'c.name'
            ])
            ->joinLeft(['cp' => 'main_certificate_provider'], 'ec.provider_id = cp.id', [
                'provider_name' => new Zend_Db_Expr("COALESCE(cp.name, 'Vendor-Agnostic')")
            ])
            ->where('ec.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $orderClause = ($by instanceof Zend_Db_Expr) ? new Zend_Db_Expr($by->__toString() . ' ' . $sort) : "$by $sort";
        $select->order([$orderClause, 'ec.issued_date DESC'])->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Returns an associative [id => label] pair array of active employee certifications.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ec' => $this->_name], [
                'id'    => 'ec.id',
                'label' => new Zend_Db_Expr("CONCAT(emp.userfullname, ' - ', c.name, ' (', ec.issued_date, ')')")
            ])
            ->joinInner(['emp' => 'main_employee'], 'ec.employee_id = emp.id', [])
            ->joinInner(['c' => 'main_certificate'], 'ec.certificate_id = c.id', [])
            ->where('ec.isactive != 5')
            ->order(['emp.userfullname ASC', 'ec.issued_date DESC']);

        if ($activeOnly) {
            $select->where('ec.isactive = 1');
        }
        return $db->fetchPairs($select);
    }

    /**
     * Returns [id => "Certificate Name (Issued YYYY-MM-DD)"] pairs scoped to an
     * employee for renewal-chain selection (SSOT IV.6).
     *
     * @param int      $employeeId
     * @param bool     $activeOnly
     * @param int|null $excludeId
     * @return array
     */
    public function getPairsByEmployee($employeeId, $activeOnly = true, $excludeId = null)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ec' => $this->_name], [
                'id'    => 'ec.id',
                'label' => new Zend_Db_Expr("CONCAT(c.name, ' (Issued ', ec.issued_date, ')')")
            ])
            ->joinInner(['c' => 'main_certificate'], 'ec.certificate_id = c.id', [])
            ->where('ec.employee_id = ?', (int)$employeeId)
            ->where('ec.isactive != 5')
            ->order('ec.issued_date DESC');

        if ($activeOnly) {
            $select->where('ec.isactive = 1');
        }
        if (!empty($excludeId)) {
            $select->where('ec.id != ?', (int)$excludeId);
        }
        return $db->fetchPairs($select);
    }

    /**
     * Retrieves a single non-deleted employee certification record by ID.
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
     * Inserts or updates an employee certification record after validating dates,
     * composite issuance uniqueness, and renewal ownership.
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
            $issuedDate = $data['issued_date'];
            $expiryDate = !empty($data['expiry_date']) ? $data['expiry_date'] : null;

            if ($expiryDate !== null && $expiryDate <= $issuedDate) {
                throw new Exception('Expiry Date must be later than Issued Date.');
            }

            if ($this->checkCompositeDuplicate((int)$data['employee_id'], (int)$data['certificate_id'], $issuedDate, ($id > 0 ? (int)$id : null))) {
                throw new Exception('This employee already has a certification record for the same certificate and issue date.');
            }

            if (!empty($data['renewed_from_id'])) {
                $renewedFromId = (int)$data['renewed_from_id'];
                if ($id > 0 && $renewedFromId === (int)$id) {
                    throw new Exception('A certification record cannot renew itself.');
                }
                $priorRow = $this->getRecordById($renewedFromId);
                if (!$priorRow || (int)$priorRow['employee_id'] !== (int)$data['employee_id']) {
                    throw new Exception('The referenced prior credential must belong to the same employee.');
                }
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
     * Soft-deletes an employee certification after checking for dependent renewal chains.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Certification record because another renewal record references it.');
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
     * Checks whether a composite (employee_id, certificate_id, issued_date) record
     * already exists among non-deleted rows.
     *
     * @param int      $employeeId
     * @param int      $certificateId
     * @param string   $issuedDate
     * @param int|null $excludeId
     * @return bool
     */
    public function checkCompositeDuplicate($employeeId, $certificateId, $issuedDate, $excludeId = null)
    {
        $select = $this->select()
            ->from($this->_name, ['id'])
            ->where('employee_id = ?', (int)$employeeId)
            ->where('certificate_id = ?', (int)$certificateId)
            ->where('issued_date = ?', $issuedDate)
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
     * Verifies if any active renewal record references this certification instance.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from($this->_name, 'id')
                ->where('renewed_from_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);
            if ((bool)$db->fetchOne($select)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Empcertification Dependency Check Error: ' . $e->getMessage());
        }
        return false;
    }
}
