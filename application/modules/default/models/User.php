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
 *
 ********************************************************************************/

/**
 * System User Model
 *
 * Manages authentication accounts (`main_user`) with optional 1:0..1 links
 * to `main_employee`, LDAP bindings, lock state, and role dependency checks.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_User extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'main_user';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve paginated/searchable user list for Card View and service consumers.
     *
     * @param string      $sort
     * @param string      $by
     * @param int|null    $limit
     * @param int|null    $offset
     * @param string|null $search_val
     * @param string|null $search_str
     * @param int|null    $activeStatus
     * @return array
     */
    public function getAllData($sort = 'ASC', $by = 'username', $limit = null, $offset = null, $search_val = null, $search_str = null, $activeStatus = null)
    {
        $db      = $this->getAdapter();
        $sortDir = (strtoupper((string)$sort) === 'DESC') ? 'DESC' : 'ASC';
        $orderMap = [
            'code'         => 'u.code',
            'username'     => 'u.username',
            'userfullname' => 'userfullname',
            'emailaddress' => 'u.emailaddress',
            'status_text'  => 'u.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'u.username';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['u' => $this->_name], [
                'id'           => 'u.id',
                'code'         => 'u.code',
                'username'     => 'u.username',
                'emailaddress' => 'u.emailaddress',
                'employee_id'  => 'u.employee_id',
                'is_ldap_user' => 'u.is_ldap_user',
                'emptemplock'  => 'u.emptemplock',
                'isactive'     => 'u.isactive',
                'status_text'  => new Zend_Db_Expr("CASE WHEN u.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [
                'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), u.username)"),
                'emp_code'     => 'e.code',
                'profileimg'   => 'e.profileimg',
            ])
            ->where('u.isactive != 5');

        if ($activeStatus !== null) {
            $select->where('u.isactive = ?', (int)$activeStatus);
        }

        if (!empty($search_val) && !empty($search_str)) {
            $kw = '%' . trim((string)$search_str) . '%';
            if ($search_val === 'username') {
                $select->where('u.username LIKE ?', $kw);
            } elseif ($search_val === 'userfullname') {
                $select->where("COALESCE(NULLIF(e.userfullname, ''), u.username) LIKE ?", $kw);
            } elseif ($search_val === 'code') {
                $select->where('u.code LIKE ?', $kw);
            }
        }

        $select->order("$orderCol $sortDir");

        if ($limit !== null && $limit !== '') {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Standard SSOT getAllRecords signature.
     */
    public function getAllRecords($limit = null, $offset = null, $search_val = null, $search_str = null, $activeStatus = null)
    {
        return $this->getAllData('ASC', 'username', $limit, $offset, $search_val, $search_str, $activeStatus);
    }

    /**
     * Count active/matching user records for Card View pagination.
     *
     * @param string|null $search_val
     * @param string|null $search_str
     * @param int|null    $activeStatus
     * @return int
     */
    public function getCardCount($search_val = null, $search_str = null, $activeStatus = null)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['u' => $this->_name], ['cnt' => new Zend_Db_Expr('COUNT(u.id)')])
            ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [])
            ->where('u.isactive != 5');

        if ($activeStatus !== null) {
            $select->where('u.isactive = ?', (int)$activeStatus);
        }

        if (!empty($search_val) && !empty($search_str)) {
            $kw = '%' . trim((string)$search_str) . '%';
            if ($search_val === 'username') {
                $select->where('u.username LIKE ?', $kw);
            } elseif ($search_val === 'userfullname') {
                $select->where("COALESCE(NULLIF(e.userfullname, ''), u.username) LIKE ?", $kw);
            } elseif ($search_val === 'code') {
                $select->where('u.code LIKE ?', $kw);
            }
        }

        return (int)$db->fetchOne($select);
    }

    /**
     * Build DataGrid configuration for System Users.
     */
    public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall)
    {
        $db = $this->getAdapter();
        $searchQuery = '';
        $searchArray = [];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    $val = trim((string)$val);
                    if ($val === '') {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $searchQuery .= ' u.isactive = ' . (($val === 'Active') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'account_type') {
                        $searchQuery .= ($val === 'Internal') ? ' u.employee_id IS NOT NULL AND ' : ' u.employee_id IS NULL AND ';
                    } elseif ($key === 'userfullname') {
                        $searchQuery .= " COALESCE(NULLIF(e.userfullname, ''), u.username) LIKE " . $db->quote('%' . $val . '%') . ' AND ';
                    } elseif (in_array($key, ['code', 'username', 'emailaddress'], true)) {
                        $searchQuery .= " u.$key LIKE " . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableHeaders = [
            'action'       => 'Action',
            'code'         => 'Code',
            'username'     => 'User Name',
            'userfullname' => 'Linked Employee',
            'account_type' => 'Account Type',
            'emailaddress' => 'Email',
            'status_text'  => 'Status',
        ];

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery),
            'objectname'     => 'user',
            'extra'          => [],
            'tableheader'    => $tableHeaders,
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'System Users',
            'dashboardcall'  => $dashboardcall,
            'call'           => $call,
            'search_filters' => [
                'account_type' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Internal' => 'Internal', 'External' => 'External'],
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    /**
     * Build Zend_Db_Select query for System Users DataGrid.
     */
    public function getGridData($sort, $by, $pageNo, $perPage, $searchQuery = '')
    {
        $sortDir = (strtoupper((string)$sort) === 'DESC') ? 'DESC' : 'ASC';
        $orderMap = [
            'code'         => 'u.code',
            'username'     => 'u.username',
            'userfullname' => 'userfullname',
            'account_type' => 'account_type',
            'emailaddress' => 'u.emailaddress',
            'status_text'  => 'u.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'u.username';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['u' => $this->_name], [
                'id'           => 'u.id',
                'code'         => 'u.code',
                'username'     => 'u.username',
                'emailaddress' => 'u.emailaddress',
                'employee_id'  => 'u.employee_id',
                'account_type' => new Zend_Db_Expr("CASE WHEN u.employee_id IS NOT NULL THEN 'Internal' ELSE 'External' END"),
                'status_text'  => new Zend_Db_Expr("CASE WHEN u.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [
                'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), '-')"),
                'profileimg'   => 'e.profileimg',
            ])
            ->where('u.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$orderCol $sortDir")->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Return [id => display_label] pairs for dropdowns (e.g. User Role Assignment).
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['u' => $this->_name], [
                'id'    => 'u.id',
                'label' => new Zend_Db_Expr("CONCAT(u.username, COALESCE(CONCAT(' (', NULLIF(e.userfullname, ''), ')'), ' (External)'))"),
            ])
            ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [])
            ->where('u.isactive != 5')
            ->order('u.username ASC');

        if ($activeOnly) {
            $select->where('u.isactive = 1');
        }

        return $db->fetchPairs($select);
    }

    /**
     * Retrieve a single non-deleted user record joined with employee name.
     *
     * @param int $id
     * @return array|null
     */
    public function getRecordById($id)
    {
        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['u' => $this->_name])
            ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [
                'emp_fullname' => 'e.userfullname',
                'profileimg'   => 'e.profileimg',
            ])
            ->where('u.id = ?', (int)$id)
            ->where('u.isactive != 5');

        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : null;
    }

    /** @deprecated Use getPairs(true). */
    public function getActiveUsersForSelect()
    {
        return $this->getPairs(true);
    }

    /** @deprecated Legacy lookup by username. */
    public function getUserByUserName($username, $activeOnly = true)
    {
        $select = $this->select()->where('username = ?', trim((string)$username))->where('isactive != 5');
        if ($activeOnly) {
            $select->where('isactive = 1');
        }
        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : [];
    }

    /** @deprecated Legacy lookup by code. */
    public function getUserByCode($code, $activeOnly = true)
    {
        $select = $this->select()->where('code = ?', trim((string)$code))->where('isactive != 5');
        if ($activeOnly) {
            $select->where('isactive = 1');
        }
        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : [];
    }

    /** @deprecated Legacy lookup by employee ID. */
    public function getUserByEmployee($empId, $activeOnly = true)
    {
        $select = $this->select()->where('employee_id = ?', (int)$empId)->where('isactive != 5');
        if ($activeOnly) {
            $select->where('isactive = 1');
        }
        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : [];
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    /**
     * Insert or update a user record.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     */
    public function saveRecord(array $data, $id = null)
    {
        $actorId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        if (!empty($id)) {
            $data['modifiedby']   = (int)$actorId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int)$id]);
            return 'update';
        }

        $data['createdby']   = (int)$actorId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return (int)$this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete a user account after checking active role mappings.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ((int)$id === 1) {
            throw new Exception('The primary Super Admin account cannot be deleted.');
        }
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this User. Active role assignments exist in User Role Assignment.');
        }

        $actorId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        return $this->update([
            'isactive'     => 5,
            'modifiedby'   => (int)$actorId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);
    }

    /**
     * Toggle active/inactive status.
     *
     * @param int $id
     * @param int $status
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $actorId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        return $this->update([
            'isactive'     => ((int)$status === 1) ? 1 : 0,
            'modifiedby'   => (int)$actorId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ], ['id = ?' => (int)$id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS (Alphabetical)
     * ================================================================================= */

    /**
     * Check uniqueness on whitelisted columns.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        $allowed = ['code', 'username', 'emailaddress', 'ldapUserName', 'employee_id'];
        if (!in_array($field, $allowed, true)) {
            return null;
        }

        $select = $this->select()
            ->where("$field = ?", trim((string)$value))
            ->where('isactive != 5');

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * Check if user has active role mappings in `map_user_role`.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from('map_user_role', 'id')
                ->where('user_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);
            if ((bool)$db->fetchOne($select)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('User Dependency Check Error: ' . $e->getMessage());
        }
        return false;
    }
}
