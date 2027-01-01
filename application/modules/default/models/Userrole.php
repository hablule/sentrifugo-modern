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
 * User Role Assignment Model
 *
 * Manages effective-dated RBAC role assignments (`map_user_role`) between
 * `main_user` and `main_role`, supporting Card/Grid views and soft-delete
 * reactivation safety. Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Userrole extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name */
    protected $_name = 'map_user_role';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve all non-deleted user role records.
     */
    public function getAllRecords($limit = null, $offset = null, $search_val = null, $search_str = null, $activeStatus = null)
    {
        return $this->getAllUserRoles($limit, $offset, $search_val, $search_str, $activeStatus);
    }

    /**
     * Retrieve user role assignments joined with user, employee, and role metadata.
     *
     * @param int|null    $limit
     * @param int|null    $offset
     * @param string|null $search_val
     * @param string|null $search_str
     * @param int|null    $activeStatus
     * @return array
     */
    public function getAllUserRoles($limit = null, $offset = null, $search_val = null, $search_str = null, $activeStatus = null)
    {
        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ur' => $this->_name], [
                'id'          => 'ur.id',
                'user_id'     => 'ur.user_id',
                'role_id'     => 'ur.role_id',
                'datefrom'    => 'ur.datefrom',
                'dateto'      => 'ur.dateto',
                'description' => 'ur.description',
                'isactive'    => 'ur.isactive',
            ])
            ->joinInner(['r' => 'main_role'], 'ur.role_id = r.id', ['rolename' => 'r.name'])
            ->joinInner(['u' => 'main_user'], 'ur.user_id = u.id', [
                'username'    => 'u.username',
                'employee_id' => 'u.employee_id',
            ])
            ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [
                'profileimg'   => 'e.profileimg',
                'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), u.username)"),
            ])
            ->where('ur.isactive != 5');

        if ($activeStatus !== null) {
            $select->where('ur.isactive = ?', (int)$activeStatus);
        }

        if (!empty($search_val) && !empty($search_str)) {
            $kw = '%' . trim((string)$search_str) . '%';
            if ($search_val === 'user_name') {
                $select->where("COALESCE(NULLIF(e.userfullname, ''), u.username) LIKE ? OR u.username LIKE ?", $kw);
            } elseif ($search_val === 'role_name') {
                $select->where('r.name LIKE ?', $kw);
            }
        }

        $select->order(['userfullname ASC', 'r.name ASC']);

        if ($limit !== null && $limit !== '') {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Count active/matching assignments for Card View pagination.
     */
    public function getCardCount($search_val = null, $search_str = null, $activeStatus = null)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ur' => $this->_name], ['cnt' => new Zend_Db_Expr('COUNT(ur.id)')])
            ->joinInner(['r' => 'main_role'], 'ur.role_id = r.id', [])
            ->joinInner(['u' => 'main_user'], 'ur.user_id = u.id', [])
            ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [])
            ->where('ur.isactive != 5');

        if ($activeStatus !== null) {
            $select->where('ur.isactive = ?', (int)$activeStatus);
        }

        if (!empty($search_val) && !empty($search_str)) {
            $kw = '%' . trim((string)$search_str) . '%';
            if ($search_val === 'user_name') {
                $select->where("COALESCE(NULLIF(e.userfullname, ''), u.username) LIKE ? OR u.username LIKE ?", $kw);
            } elseif ($search_val === 'role_name') {
                $select->where('r.name LIKE ?', $kw);
            }
        }

        return (int)$db->fetchOne($select);
    }

    /**
     * Build DataGrid configuration for User Role Assignments.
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
                        $searchQuery .= ' ur.isactive = ' . (($val === 'Active') ? 1 : 0) . ' AND ';
                    } elseif ($key === 'datefrom') {
                        $searchQuery .= ' ur.datefrom >= ' . $db->quote(sapp_Global::change_date(urldecode($val), 'database')) . ' AND ';
                    } elseif ($key === 'dateto') {
                        $searchQuery .= ' ur.dateto <= ' . $db->quote(sapp_Global::change_date(urldecode($val), 'database')) . ' AND ';
                    } elseif ($key === 'rolename') {
                        $searchQuery .= ' r.name = ' . $db->quote($val) . ' AND ';
                    } elseif ($key === 'userfullname') {
                        $searchQuery .= " COALESCE(NULLIF(e.userfullname, ''), u.username) LIKE " . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableHeaders = [
            'action'       => 'Action',
            'userfullname' => 'User / Employee',
            'rolename'     => 'Role Name',
            'datefrom'     => 'Valid From',
            'dateto'       => 'Valid Until',
            'status_text'  => 'Status',
        ];

        $roleModel  = new Default_Model_Roles();
        $rolesList  = $roleModel->getRolesList('', false);
        $roleFilter = [];
        foreach ($rolesList as $r) {
            $roleFilter[$r['name']] = $r['name'];
        }

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery),
            'objectname'     => 'userrole',
            'extra'          => [],
            'tableheader'    => $tableHeaders,
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'User Role Assignment',
            'dashboardcall'  => $dashboardcall,
            'call'           => $call,
            'search_filters' => [
                'datefrom'    => ['type' => 'datepicker'],
                'dateto'      => ['type' => 'datepicker'],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
                'rolename' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $roleFilter,
                ],
            ],
        ];
    }

    /**
     * Build Zend_Db_Select query for User Role DataGrid (SSOT IV.20 raw DATE sort).
     */
    public function getGridData($sort, $by, $pageNo, $perPage, $searchQuery = '')
    {
        $sortDir = (strtoupper((string)$sort) === 'DESC') ? 'DESC' : 'ASC';
        $orderMap = [
            'userfullname' => 'userfullname',
            'rolename'     => 'r.name',
            'datefrom'     => 'ur.datefrom',
            'dateto'       => 'ur.dateto',
            'status_text'  => 'ur.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['ur' => $this->_name], [
                'id'          => 'ur.id',
                'role_id'     => 'ur.role_id',
                'user_id'     => 'ur.user_id',
                'description' => 'ur.description',
                'datefrom'    => new Zend_Db_Expr("DATE_FORMAT(ur.datefrom, '" . DATEFORMAT_MYSQL . "')"),
                'dateto'      => new Zend_Db_Expr("COALESCE(DATE_FORMAT(ur.dateto, '" . DATEFORMAT_MYSQL . "'), 'Ongoing')"),
                'status_text' => new Zend_Db_Expr("CASE WHEN ur.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinInner(['r' => 'main_role'], 'ur.role_id = r.id', ['rolename' => 'r.name'])
            ->joinInner(['u' => 'main_user'], 'ur.user_id = u.id', ['employee_id' => 'u.employee_id'])
            ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [
                'profileimg'   => 'e.profileimg',
                'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), u.username)"),
            ])
            ->where('ur.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$orderCol $sortDir")->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Return [id => label] pairs.
     */
    public function getPairs($activeOnly = true)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ur' => $this->_name], [
                'id'    => 'ur.id',
                'label' => new Zend_Db_Expr("CONCAT(u.username, ' - ', r.name)"),
            ])
            ->joinInner(['u' => 'main_user'], 'ur.user_id = u.id', [])
            ->joinInner(['r' => 'main_role'], 'ur.role_id = r.id', [])
            ->where('ur.isactive != 5')
            ->order('u.username ASC');

        if ($activeOnly) {
            $select->where('ur.isactive = 1');
        }

        return $db->fetchPairs($select);
    }

    /**
     * Retrieve a single non-deleted assignment by ID.
     */
    public function getRecordById($id)
    {
        $select = $this->select()
            ->where('id = ?', (int)$id)
            ->where('isactive != 5');

        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : null;
    }

    /**
     * Get active, date-valid roles for a user.
     */
    public function getActiveRolesByUserId($userId)
    {
        $select = $this->select()
            ->where('user_id = ?', (int)$userId)
            ->where('isactive = 1')
            ->where('datefrom <= CURDATE()')
            ->where('(dateto IS NULL OR dateto >= CURDATE())');

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Check if user holds a specific active role on today's date.
     */
    public function userHasRole($userId, $roleId)
    {
        $select = $this->select()
            ->from($this->_name, ['id'])
            ->where('user_id = ?', (int)$userId)
            ->where('role_id = ?', (int)$roleId)
            ->where('isactive = 1')
            ->where('datefrom <= CURDATE()')
            ->where('(dateto IS NULL OR dateto >= CURDATE())');

        return (bool)$this->fetchRow($select);
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    /**
     * Insert, update, or reactivate a soft-deleted (user_id, role_id) assignment safely (SSOT IV.21).
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     * @throws Exception
     */
    public function saveRecord(array $data, $id = null)
    {
        $actorId  = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $now      = gmdate('Y-m-d H:i:s');
        $dateFrom = !empty($data['datefrom']) ? $data['datefrom'] : null;
        $dateTo   = !empty($data['dateto']) ? $data['dateto'] : null;

        if ($dateFrom !== null && $dateTo !== null && $dateTo < $dateFrom) {
            throw new Exception('Valid Until date cannot be earlier than Valid From date.');
        }

        if (!empty($id)) {
            $data['modifiedby']   = (int)$actorId;
            $data['modifieddate'] = $now;
            $this->update($data, ['id = ?' => (int)$id]);
            return 'update';
        }

        $userId = (int)$data['user_id'];
        $roleId = (int)$data['role_id'];
        $anyExisting = $this->fetchRow(
            $this->select()->where('user_id = ?', $userId)->where('role_id = ?', $roleId)
        );

        if ($anyExisting) {
            if ((int)$anyExisting['isactive'] !== 5) {
                throw new Exception('This user is already assigned to the selected role.');
            }
            $data['modifiedby']   = (int)$actorId;
            $data['modifieddate'] = $now;
            $this->update($data, ['id = ?' => (int)$anyExisting['id']]);
            return (int)$anyExisting['id'];
        }

        $data['createdby']   = (int)$actorId;
        $data['createddate'] = $now;
        $this->insert($data);
        return (int)$this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete a user role assignment.
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete the only active role for the primary Super Admin.');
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

    public function checkDuplicate($field, $value, $excludeId = null)
    {
        return null;
    }

    public function checkInUse($id)
    {
        $row = $this->getRecordById((int)$id);
        if ($row && (int)$row['user_id'] === 1 && (int)$row['role_id'] === SUPERADMINROLE) {
            return true;
        }
        return false;
    }

    public function checkUserExists($userId, $excludeId = null)
    {
        $select = $this->select()
            ->where('user_id = ?', (int)$userId)
            ->where('isactive != 5');

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }

    public function checkUserRoleCombination($userId, $roleId, $excludeId = null)
    {
        $select = $this->select()
            ->where('user_id = ?', (int)$userId)
            ->where('role_id = ?', (int)$roleId)
            ->where('isactive != 5');

        if (!empty($excludeId)) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }
}
