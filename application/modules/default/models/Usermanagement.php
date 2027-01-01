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
 * External User Management Model
 *
 * Manages non-employee external accounts (`main_user` where `employee_id IS NULL`)
 * and role mappings (`map_user_role`), preserving legacy agency and report interfaces.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Usermanagement extends Zend_Db_Table_Abstract
{
    protected $_name    = 'main_user';
    protected $_primary = 'id';

    /**
     * Build Zend_Db_Select query for External Users DataGrid.
     */
    public function getUsersData($sort, $by, $pageNo, $perPage, $searchQuery)
    {
        $sortDir  = (strtoupper((string)$sort) === 'DESC') ? 'DESC' : 'ASC';
        $orderMap = [
            'code'           => 'u.code',
            'username'       => 'u.username',
            'emailaddress'   => 'u.emailaddress',
            'rolename'       => 'rolename',
            'status_text'    => 'u.isactive',
            'modifieddate'   => 'u.modifieddate',
            'u.modifieddate' => 'u.modifieddate',
        ];
        $orderCol = $orderMap[$by] ?? 'u.code';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['u' => $this->_name], [
                'id'           => 'u.id',
                'code'         => 'u.code',
                'username'     => 'u.username',
                'emailaddress' => 'u.emailaddress',
                'description'  => 'u.description',
                'rolename'     => new Zend_Db_Expr("COALESCE(r.name, 'Unassigned')"),
                'status_text'  => new Zend_Db_Expr("CASE WHEN u.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinLeft(
                ['ur' => 'map_user_role'],
                'u.id = ur.user_id AND ur.isactive = 1',
                ['role_id' => 'ur.role_id']
            )
            ->joinLeft(
                ['r' => 'main_role'],
                'ur.role_id = r.id AND r.isactive = "Y"',
                []
            )
            ->where('u.isactive != 5')
            ->where('u.id > 1')
            ->where('u.employee_id IS NULL');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$orderCol $sortDir")->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Compute next sequential code suffix for a given identity prefix.
     */
    public function getMaxEmpId($empIdentityCode)
    {
        $db     = $this->getAdapter();
        $prefix = (string)$empIdentityCode;
        $len    = strlen($prefix);

        $select = $db->select()
            ->from($this->_name, [
                'max_empid' => new Zend_Db_Expr('MAX(CAST(SUBSTR(code, ' . ($len + 1) . ') AS UNSIGNED))'),
            ])
            ->where('LOWER(SUBSTR(code, 1, ' . $len . ')) = LOWER(?)', $prefix)
            ->where('code IS NOT NULL')
            ->where("code != ''");

        $maxId = (int)$db->fetchOne($select);
        return ($maxId === 0) ? 1 : ($maxId + 1);
    }

    /**
     * Legacy user activity report query aligned to `main_user`, `map_user_role`, and `main_employee`.
     */
    public function getdata_user_report($search_arr, $per_page, $page_no, $sort_name, $sort_type)
    {
        if ($sort_name === 'isactive') {
            $sort_name = 'e.isactive';
        } elseif ($sort_name === 'createddate') {
            $sort_name = 'e.createddate';
        }

        $db         = $this->getAdapter();
        $search_str = '';
        $user_search = ' WHERE 1 ';

        foreach ($search_arr as $key => $value) {
            if ($value !== '') {
                if ($key === 'logindatetime') {
                    $search_str .= ' DATE(l.logindatetime) = ' . $db->quote(sapp_Global::change_date($value, 'database')) . ' AND ';
                } elseif ($key === 'createddate') {
                    $search_str .= ' DATE(u.createddate) = ' . $db->quote(sapp_Global::change_date($value, 'database')) . ' AND ';
                } elseif ($key !== 'e.isactive') {
                    $search_str .= ' ' . $key . ' = ' . $db->quote($value) . ' AND ';
                }
            }
        }
        if ($search_str !== '') {
            $search_str = ' AND ' . rtrim($search_str, ' AND ');
        }

        $offset    = ((int)$per_page * (int)$page_no) - (int)$per_page;
        $limit_str = ' LIMIT ' . (int)$per_page . ' OFFSET ' . max(0, $offset);

        $tot_query = 'SELECT DATE(MAX(l.logindatetime)) AS lastlog FROM main_user u '
            . 'INNER JOIN map_user_role ur ON u.id = ur.user_id '
            . 'LEFT JOIN main_userloginlog l ON u.id = l.userid '
            . 'LEFT JOIN ' . ROLE_ARRAY['tablename'] . ' r ON ur.role_id = r.id '
            . $user_search . $search_str . ' GROUP BY u.id';

        if (!empty($search_arr['logindatetime'])) {
            $tot_query = 'SELECT * FROM (' . $tot_query . ') res WHERE DATE(lastlog) = ' . $db->quote(
                sapp_Global::change_date(sapp_Global::getGMTformatdate($search_arr['logindatetime']), 'database')
            );
        }

        $count    = $db->query($tot_query)->rowCount();
        $page_cnt = ($per_page > 0) ? ceil($count / $per_page) : 1;

        $query = 'SELECT e.userfullname, e.primary_work_email AS emailaddress, u.code AS user, u.employee_id, '
            . 'DATE(MAX(l.logindatetime)) AS lastlog, IF(u.isactive = 1, 1, 0) AS isactive, DATE(u.createddate) AS createdate '
            . 'FROM main_employee e '
            . 'LEFT JOIN main_user u ON e.id = u.employee_id '
            . 'LEFT JOIN main_userloginlog l ON u.id = l.userid '
            . 'LEFT JOIN map_user_role ur ON u.id = ur.user_id '
            . 'LEFT JOIN ' . ROLE_ARRAY['tablename'] . ' r ON ur.role_id = r.id '
            . $user_search . $search_str
            . ' GROUP BY e.id ORDER BY ' . $sort_name . ' ' . $sort_type . $limit_str;

        return ['rows' => $db->fetchAll($query), 'page_cnt' => $page_cnt];
    }

    /**
     * Fetch user by primary key enriched with active role ID from `map_user_role`.
     */
    public function getUserDataById($id)
    {
        if (empty($id)) {
            return null;
        }

        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['u' => $this->_name])
            ->joinLeft(['ur' => 'map_user_role'], 'u.id = ur.user_id AND ur.isactive = 1', ['emprole' => 'ur.role_id'])
            ->where('u.id = ?', (int)$id)
            ->where('u.isactive != 5')
            ->limit(1);

        $row = $db->fetchRow($select);
        return $row ?: null;
    }

    /**
     * Insert or update user record.
     */
    public function SaveorUpdateUserData($data, $where)
    {
        if ($where != '') {
            $this->update($data, $where);
            return 'update';
        }
        $this->insert($data);
        return (int)$this->getAdapter()->lastInsertId($this->_name);
    }

    public function getTableName()
    {
        return $this->_name;
    }

    public function getUserCntByRole($role_id)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['u' => $this->_name], ['cnt' => new Zend_Db_Expr('COUNT(DISTINCT u.id)')])
            ->joinInner(['ur' => 'map_user_role'], 'u.id = ur.user_id AND ur.isactive = 1', [])
            ->where('u.isactive = 1')
            ->where('ur.role_id = ?', (int)$role_id);

        return (int)$db->fetchOne($select);
    }

    public function getRefferedByForUsers()
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['u' => 'main_employee'], [
                'id'    => 'u.id',
                'cname' => new Zend_Db_Expr('IFNULL(u.userfullname, c.candidate_name)'),
            ])
            ->joinLeft(['c' => 'main_candidatedetails'], 'c.id = u.candidatereferredby AND c.isactive = 1', [])
            ->where('u.isactive = 1');

        return $db->fetchPairs($select);
    }

    public function updateuserstatus($userid)
    {
        $this->update(['userstatus' => 'old'], ['id = ?' => (int)$userid]);
    }

    /**
     * Build DataGrid configuration for External Users.
     */
    public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall, $p2 = '', $p3 = '', $p4 = '', $p5 = '')
    {
        $db          = $this->getAdapter();
        $searchQuery = '';
        $searchArray = [];

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    $val = trim((string)$val);
                    if ($val === '') {
                        continue;
                    }
                    if ($key === 'status_text' || $key === 'u.isactive') {
                        $dbVal = ($val === 'Active' || $val === '1') ? 1 : 0;
                        $searchQuery .= ' u.isactive = ' . (int)$dbVal . ' AND ';
                    } elseif ($key === 'rolename') {
                        $searchQuery .= ' r.name LIKE ' . $db->quote('%' . $val . '%') . ' AND ';
                    } elseif (in_array($key, ['code', 'username', 'emailaddress'], true)) {
                        $searchQuery .= " u.$key LIKE " . $db->quote('%' . $val . '%') . ' AND ';
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableFields = [
            'action'       => 'Action',
            'code'         => 'User Code',
            'username'     => 'Username',
            'emailaddress' => 'Email',
            'rolename'     => 'Role',
            'status_text'  => 'Status',
        ];

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $this->getUsersData($sort, $by, $pageNo, $perPage, $searchQuery),
            'objectname'     => 'usermanagement',
            'extra'          => [],
            'tableheader'    => $tableFields,
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    public function getEmpForConfigMail()
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['u' => $this->_name], ['id' => 'u.id', 'emailaddress' => 'u.emailaddress'])
            ->joinInner(['ur' => 'map_user_role'], 'ur.user_id = u.id AND ur.isactive = 1', [])
            ->joinInner(['r' => ROLE_ARRAY['tablename']], 'r.' . ROLE_ARRAY['colid'] . ' = ur.role_id AND r.' . ROLE_ARRAY['colisactive'] . " = 'Y'", [])
            ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [
                'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), u.username)"),
            ])
            ->where('u.isactive = 1')
            ->where('r.' . ROLE_ARRAY['colgroupid'] . ' IN (?) OR (ur.role_id = ? AND u.id = ?)', [MANAGEMENT_GROUP, SYSTEMADMIN_GROUP, HR_GROUP], SUPERADMINROLE, SUPERADMIN)
            ->group('u.id');

        $empArr = [];
        foreach ($db->fetchAll($select) as $row) {
            $empArr[$row['id']] = [
                'userfullname' => $row['userfullname'],
                'emailaddress' => $row['emailaddress'],
            ];
        }
        return $empArr;
    }

    public function deleteAllagencydetails($agencyid, $userid)
    {
        if ($agencyid != '' && $userid != '') {
            $db  = $this->getAdapter();
            $now = gmdate('Y-m-d H:i:s');
            $db->update('main_bgagencylist', ['isactive' => 2, 'modifieddate' => $now, 'modifiedby' => (int)$userid], ['id = ?' => (int)$agencyid]);
            $db->update('main_bgpocdetails', ['isactive' => 2, 'modifieddate' => $now, 'modifiedby' => (int)$userid], ['isactive = ?' => 1, 'bg_agencyid = ?' => (int)$agencyid]);
            $db->update('main_bgcheckdetails', ['isactive' => 3, 'modifieddate' => $now, 'modifiedby' => (int)$userid], ['isactive = ?' => 1, 'bgagency_id = ?' => (int)$agencyid]);
        }
    }

    public function activateAllagencydetails($agencyid, $userid)
    {
        if ($agencyid != '' && $userid != '') {
            $db  = $this->getAdapter();
            $now = gmdate('Y-m-d H:i:s');
            $db->update('main_bgagencylist', ['isactive' => 1, 'modifieddate' => $now, 'modifiedby' => (int)$userid], ['id = ?' => (int)$agencyid]);
            $db->update('main_bgpocdetails', ['isactive' => 1, 'modifieddate' => $now, 'modifiedby' => (int)$userid], ['isactive IN (?)' => [2, 3], 'bg_agencyid = ?' => (int)$agencyid]);
        }
    }

    public function getAgencyData($userid)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['u' => $this->_name], ['emailaddress' => 'u.emailaddress', 'userfullname' => 'u.username', 'isactive' => 'u.isactive'])
            ->joinInner(['b' => 'main_bgagencylist'], 'u.id = b.user_id', ['agencyid' => 'b.id'])
            ->joinLeft(['ur' => 'map_user_role'], 'u.id = ur.user_id AND ur.isactive = 1', ['emprole' => 'ur.role_id'])
            ->where('u.id = ?', (int)$userid)
            ->limit(1);

        return $db->fetchRow($select);
    }

    public function getUsersList()
    {
        try {
            $select = $this->select()
                ->setIntegrityCheck(false)
                ->from(['u' => $this->_name], [
                    'id'   => 'u.id',
                    'name' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), NULLIF(CONCAT_WS(' ', e.firstname, e.lastname), ''), u.username)"),
                ])
                ->joinLeft(['e' => 'main_employee'], 'u.employee_id = e.id', [])
                ->where('u.isactive = ?', 1)
                ->order(new Zend_Db_Expr('name ASC'));

            return $this->fetchAll($select)->toArray();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @deprecated Use Default_Model_Userrole::checkUserExists().
     */
    public function checkUserExists($userId, $excludeId = null)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from('map_user_role')
            ->where('user_id = ?', (int)$userId)
            ->where('isactive != ?', 5);

        if ($excludeId) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $db->fetchRow($select);
    }
}
