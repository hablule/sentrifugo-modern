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
 * Users Model (Legacy Auth & Session Bridge)
 *
 * Patched in Batch 2 to reference `main_employee` instead of deprecated `main_employees`.
 * Full `main_user` / `map_user_role` refactoring is scheduled for Batch 6.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Users extends Zend_Db_Table_Abstract
{
	protected $_name = 'main_users';
	protected $_primary = 'id';

	public function getData($sort, $by, $pageNo, $perPage, $searchQuery, $a)
	{
		$where = ($a != '') ? ('empid=' . (int)$a) : '';

		if ($searchQuery && $a != '') {
			$where .= ' AND ' . $searchQuery;
		} else {
			$where .= ' ' . $searchQuery;
		}

		if (trim($where) === '') {
			$where = '1';
		}

		return $this->select()
			->setIntegrityCheck(false)
			->from('main_users', ['code as code', 'username as username', 'description as description', 'if(isactive=1,"Yes","No") as isactive', 'id as id', 'empid as empid'])
			->order("$by $sort")
			->where($where)
			->limitPage($pageNo, $perPage);
	}

	public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall, $a = '', $b = '', $c = '', $d = '')
	{
		try {
			$searchQuery = '';
			$objName = ($a != '') ? 'empuser' : 'user';
			$searchArray = [];
			if ($searchData != '' && $searchData != 'undefined') {
				$searchValues = json_decode($searchData);
				foreach ($searchValues as $key => $val) {
					$searchQuery .= ' ' . $key . " like '%" . $val . "%' AND ";
					$searchArray[$key] = $val;
				}
				$searchQuery = rtrim($searchQuery, ' AND');
			}
			$tableFields = [
				'action'      => 'Action',
				'code'        => 'Code',
				'username'    => ' User Name',
				'description' => 'Description',
				'isactive'    => 'Active',
			];

			$tablecontent = $this->getData($sort, $by, $pageNo, $perPage, $searchQuery, $a);
			$dataTmp = [
				'sort'           => $sort,
				'by'             => $by,
				'pageNo'         => $pageNo,
				'perPage'        => $perPage,
				'tablecontent'   => $tablecontent,
				'objectname'     => $objName,
				'extra'          => [],
				'tableheader'    => $tableFields,
				'jsGridFnName'   => 'getAjaxgridData',
				'add'            => 'add',
				'menuName'       => 'Users',
				'jsFillFnName'   => '',
				'searchArray'    => $searchArray,
				'call'           => $call,
				'dashboardcall'  => $dashboardcall,
				'search_filters' => [
					'isactive' => ['type' => 'select', 'filter_data' => ['' => 'All', 'Y' => 'Yes', 'N' => 'No']],
				],
			];
			if ($a != '') {
				$dataTmp['jsGridFnName'] = 'getEmployeeAjaxgridData';
				$dataTmp['userAction']   = $c;
				$dataTmp['unitId']       = $a;
				$dataTmp['menuName']     = 'Employee User';
				$dataTmp['context']      = $b;
				$dataTmp['formgrid']     = 'true';
			}
			return $dataTmp;
		} catch (\Throwable $th) {
			error_log('Users getGrid Error: ' . $th->getMessage());
			return [];
		}
	}

	public function isLdapUser($username)
	{
		if (empty($username)) {
			return false;
		}
		try {
			$db = Zend_Db_Table::getDefaultAdapter();
			$query = $db->select()
				->from(['u' => $this->_name])
				->where("u.ldapUserName = ? AND u.isLdapuser = 'Y'", $username);
			return count($db->fetchAll($query)) > 0;
		} catch (\Throwable $th) {
			error_log('Users isLdapUser Error: ' . $th->getMessage());
			return false;
		}
	}

	public function hasLdapOption($username)
	{
		if (empty($username)) {
			return false;
		}
		try {
			$db = Zend_Db_Table::getDefaultAdapter();
			$query = $db->select()
				->from(['u' => $this->_name])
				->where("u.ldapUserName = ? AND u.isLdapuser = 'N'", $username);
			return count($db->fetchAll($query)) > 0;
		} catch (\Throwable $th) {
			error_log('Users hasLdapOption Error: ' . $th->getMessage());
			return false;
		}
	}

	public function getUserObject($username)
	{
		if (empty($username)) {
			return false;
		}

		$query = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => $this->_name], ['u.*', 'emprole' => 'r.id', 'x_menu_id' => new Zend_Db_Expr(0)])
			->joinInner(['ur' => 'main_userrole'], 'ur.user_id = u.id', ['urid' => 'ur.userrole_id'])
			->joinInner(['r' => ROLE_ARRAY['tablename']], 'ur.role_id = r.' . ROLE_ARRAY['colid'] . ' and r.' . ROLE_ARRAY['colisactive'] . " = 'Y'", ['group_id' => ROLE_ARRAY['colgroupid']])
			->joinLeft(['e' => 'main_employee'], 'e.id = u.empid', [
				'e.profileimg',
				'e.id as empid',
				'e.userfullname',
				'is_orghead' => new Zend_Db_Expr('IF(e.reporting_manager_id IS NULL, 1, 0)'),
			])
			->where('u.isactive = 1 AND (u.username = ? OR u.emailaddress = ? OR u.ldapUserName = ?)', $username);

		$result_one = $this->fetchAll($query);

		if (isset($result_one[0]) && (int)$result_one[0]['isactive'] === 1) {
			return $result_one[0];
		}
		return false;
	}

	public function returnuser($username)
	{
		try {
			$query = $this->select()
				->setIntegrityCheck(false)
				->from(['u' => $this->_name], ['u.*', 'emprole' => 'r.id', 'x_menu_id' => new Zend_Db_Expr(0)])
				->joinInner(['ur' => 'main_userrole'], 'ur.user_id = u.id')
				->joinInner(['r' => ROLE_ARRAY['tablename']], 'ur.role_id = r.' . ROLE_ARRAY['colid'] . ' and r.' . ROLE_ARRAY['colisactive'] . " = 'Y'", ['group_id' => ROLE_ARRAY['colgroupid']])
				->joinLeft(['e' => 'main_employee'], 'e.id = u.empid', [
					'e.profileimg',
					'e.id as empid',
					'e.userfullname',
					'is_orghead' => new Zend_Db_Expr('IF(e.reporting_manager_id IS NULL, 1, 0)'),
				])
				->where('u.isactive = 1 AND (u.username = ? OR u.emailaddress = ? OR u.ldapUserName = ?)', $username);

			return $this->fetchRow($query);
		} catch (\Throwable $th) {
			error_log('Users returnuser Error: ' . $th->getMessage());
			return null;
		}
	}

	public function addOrUpdateUserModel($data, $where, $userid = '')
	{
		if ($where != '') {
			$this->update($data, $where);
			if ($userid) {
				$db = Zend_Db_Table::getDefaultAdapter();
				$db->update('main_employee', [
					'backgroundchk_status' => $data['backgroundchk_status'],
					'modifiedby'           => $data['modifiedby'],
					'modifieddate'         => $data['modifieddate'],
				], ['id = ?' => (int)$userid]);
			}
			return 'update';
		}
		$this->insert($data);
		return $this->getAdapter()->lastInsertId('main_users');
	}

	public function updatePassword($data, $where)
	{
		$this->update($data, ['emailaddress = ?' => $where]);
	}

	public function isActiveUser($corpEmail)
	{
		try {
			$db = Zend_Db_Table::getDefaultAdapter();
			$userData = $db->select()
				->from(['a' => 'main_users'], ['aid' => 'a.id'])
				->joinInner(['ur' => 'main_userrole'], 'ur.user_id=a.id')
				->joinLeft(['r' => ROLE_ARRAY['tablename']], 'r.' . ROLE_ARRAY['colid'] . '=ur.role_id', ['def_status' => 'if(r.' . ROLE_ARRAY['colgroupid'] . " in (1,5) and a.userstatus = 'new','old',a.userstatus)"])
				->where('a.isactive = 1 AND r.' . ROLE_ARRAY['colisactive'] . " = 'Y' AND a.emptemplock = 0 AND (a.username = ? OR a.emailaddress = ? OR a.ldapUserName = ?)", $corpEmail);

			$new_userdata = $db->select()
				->from(['ac' => $userData], ['count' => 'count(*)'])
				->where("ac.def_status = 'old'");
			return $db->fetchAll($new_userdata);
		} catch (\Throwable $e) {
			error_log('Users isActiveUser Error: ' . $e->getMessage());
			return [];
		}
	}

	public function getActiveStatus($corpEmail)
	{
		try {
			$userData = $this->select()->setIntegrityCheck(false)
				->from(['u' => 'main_users'], ['status' => 'u.isactive', 'isaccountlock' => 'u.emptemplock'])
				->where('u.username = ? OR u.emailaddress = ? OR u.ldapUserName = ?', $corpEmail);
			return $this->fetchAll($userData)->toArray();
		} catch (\Throwable $e) {
			error_log('Users getActiveStatus Error: ' . $e->getMessage());
			return [];
		}
	}

	public function getUserDateOfJoining($corpEmail)
	{
		try {
			$userData = $this->select()->setIntegrityCheck(false)
				->from(['u' => 'main_users'], [])
				->joinInner(['e' => 'main_employee'], 'e.id = u.empid', ['date_of_joining', 'doj' => 'if(e.date_of_joining <= CURDATE(),1,0)'])
				->where('u.username = ? OR u.emailaddress = ? OR u.ldapUserName = ?', $corpEmail);
			return $this->fetchAll($userData)->toArray();
		} catch (\Throwable $e) {
			error_log('Users getUserDateOfJoining Error: ' . $e->getMessage());
			return [];
		}
	}

	public function edituserPassword($data, $where)
	{
		$this->update($data, $where);
	}

	public function getUserDetailsByID($id, $flag = '')
	{
		if ($id != '' && $id !== null) {
			$result = $this->select()
				->setIntegrityCheck(false)
				->from(['u' => 'main_users'], ['u.*'])
				->where('u.id = ?', (int)$id);
			if ($flag !== 'all') {
				$result->where('u.isactive = 1');
			}
			return $this->fetchAll($result)->toArray();
		}
		return [];
	}

	public function getUserDetails($id)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => 'main_employee'], ['u.*', 'emailaddress' => 'u.primary_work_email'])
			->where('u.id = ?', (int)$id);
		return $this->fetchAll($select)->toArray();
	}

	public function getUserDetailsprofile($id)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['e' => 'main_employee'], ['e.*', 'emailaddress' => 'e.primary_work_email'])
			->joinInner(['u' => 'main_users'], 'u.empid = e.id', ['user_id' => 'u.id'])
			->where('u.id = ?', (int)$id);
		return $this->fetchAll($select)->toArray();
	}

	public function getUsers()
	{
		$db = Zend_Db_Table::getDefaultAdapter();
		$select = $db->select()
			->from(['u' => 'main_users'], ['u.id', 'u.username'])
			->joinInner(['ur' => 'main_userrole'], 'u.id = ur.user_id', [])
			->joinInner(['r' => ROLE_ARRAY['tablename']], 'ur.role_id = r.' . ROLE_ARRAY['colid'], [])
			->where('r.' . ROLE_ARRAY['colgroupid'] . ' IN (?)', [MANAGER_GROUP, HR_GROUP, EMPLOYEE_GROUP, SYSTEMADMIN_GROUP])
			->where("u.userstatus = 'new'")
			->where('u.isactive = 1');
		return $db->fetchAll($select);
	}

	public function getUserDetailsByIDandFlag($id)
	{
		$result = $this->select()
			->setIntegrityCheck(false)
			->from(['e' => 'main_employee'], ['e.*', 'emailaddress' => 'e.primary_work_email'])
			->where('e.isactive IN (1, 0)')
			->where('e.id = ?', (int)$id);
		return $this->fetchAll($result)->toArray();
	}

	public function getReportingManagerList($dept_id, $employee_id = '', $employee_group = '')
	{
		$res = [];
		if ($dept_id != '') {
			$db = Zend_Db_Table::getDefaultAdapter();
			$select = $db->select()
				->from(['e' => 'main_employee'], [
					'id'         => 'e.id',
					'name'       => new Zend_Db_Expr("CONCAT(e.userfullname, IF(jt.name IS NULL, '', CONCAT(' , ', jt.name)))"),
					'profileimg' => 'e.profileimg',
				])
				->joinInner(['u' => 'main_users'], 'u.empid = e.id', [])
				->joinInner(['ur' => 'main_userrole'], 'u.id = ur.user_id', [])
				->joinInner(['r' => ROLE_ARRAY['tablename']], 'ur.role_id = r.' . ROLE_ARRAY['colid'], [])
				->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
				->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [])
				->where('e.isactive = 1')
				->where('u.isactive = 1')
				->where('p.department_id = ?', (int)$dept_id)
				->group('e.id')
				->order('e.userfullname ASC');

			if ($employee_id != '') {
				$select->where('e.id != ?', (int)$employee_id);
			}
			if (!empty($employee_group) && (int)$employee_group === MANAGEMENT_GROUP) {
				$select->where('r.' . ROLE_ARRAY['colgroupid'] . ' = ?', MANAGEMENT_GROUP);
			} else {
				$select->where('r.' . ROLE_ARRAY['colgroupid'] . ' IN (?)', [MANAGEMENT_GROUP, MANAGER_GROUP, HR_GROUP, SYSTEMADMIN_GROUP]);
			}
			$res = $db->fetchAll($select);
		}
		return $res;
	}

	public function getReportingManagerList_employees($dept_id = '', $employee_id = '', $employee_group = null)
	{
		if (empty($employee_group)) {
			return [];
		}
		$db = Zend_Db_Table::getDefaultAdapter();
		$select = $db->select()
			->from(['e' => 'main_employee'], [
				'id'         => 'e.id',
				'name'       => new Zend_Db_Expr("CONCAT(e.userfullname, IF(jt.name IS NULL, '', CONCAT(' , ', jt.name)))"),
				'profileimg' => 'e.profileimg',
			])
			->joinInner(['u' => 'main_users'], 'u.empid = e.id', [])
			->joinInner(['ur' => 'main_userrole'], 'u.id = ur.user_id', [])
			->joinInner(['r' => ROLE_ARRAY['tablename']], 'ur.role_id = r.' . ROLE_ARRAY['colid'], [])
			->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
			->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [])
			->where('e.isactive = 1')
			->where('u.isactive = 1')
			->group('e.id')
			->order('e.userfullname ASC');

		if ($employee_id != '') {
			$select->where('e.id != ?', (int)$employee_id);
		}
		if ((int)$employee_group === MANAGEMENT_GROUP) {
			$select->where('r.' . ROLE_ARRAY['colgroupid'] . ' = ?', MANAGEMENT_GROUP);
		} elseif ($dept_id != '') {
			$select->where('(p.department_id = ? OR r.' . ROLE_ARRAY['colgroupid'] . ' = ?)', (int)$dept_id, MANAGEMENT_GROUP);
		}

		return $db->fetchAll($select);
	}

	public function getReportingManagerList_30092013()
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => 'main_users'], ['u.id', 'u.username'])
			->joinInner(['ur' => 'main_userrole'], 'u.id = ur.user_id', [])
			->joinInner(['r' => ROLE_ARRAY['tablename']], 'ur.role_id = r.' . ROLE_ARRAY['colid'], [])
			->where('r.' . ROLE_ARRAY['colgroupid'] . ' = ' . MANAGER_GROUP . ' AND u.userstatus = "old" AND u.isactive = 1');

		return $this->fetchAll($select)->toArray();
	}

	public function updateuserstatus($userid)
	{
		$this->update(['userstatus' => 'old'], ['id = ?' => (int)$userid]);
	}

	public function addOrUpdateProfileImage($data, $where)
	{
		if ($where != '') {
			$this->update($data, $where);
			return 'update';
		}
		$this->insert($data);
		return $this->getAdapter()->lastInsertId($this->_name);
	}

	public function getLoggedInUserPwd($id, $email, $employeid)
	{
		$db = Zend_Db_Table::getDefaultAdapter();
		$select = $db->select()
			->from('main_users', ['emppassword'])
			->where('id = ?', (int)$id)
			->where('emailaddress = ?', $email)
			->where('username = ?', $employeid);
		return $db->fetchRow($select);
	}

	public function editadminPassword($newpswd, $id = '', $email = null, $employeid = '')
	{
		if ($id != '' && $employeid != '') {
			$this->update(['emppassword' => $newpswd], ['id = ?' => (int)$id, 'emailaddress = ?' => $email, 'username = ?' => $employeid]);
		} else {
			$this->update(['emppassword' => $newpswd], ['emailaddress = ?' => $email]);
		}
	}

	public function getEmailAddressCount($email)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => 'main_users'], ['emailcount' => 'count(u.emailaddress)', 'u.username'])
			->where('u.emailaddress = ? AND u.isactive = 1 AND u.emptemplock = 0', $email);

		return $this->fetchAll($select)->toArray();
	}

	public function getEmpDetailsByEmailAddress($email)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => 'main_users'], ['u.emppassword', 'u.username', 'u.isactive', 'u.emptemplock'])
			->where('u.emailaddress = ?', $email);

		return $this->fetchAll($select)->toArray();
	}

	public function updatePwd($encodedPswd, $emailaddress)
	{
		$this->update(['emppassword' => $encodedPswd], ['emailaddress = ?' => $emailaddress]);
	}

	public function getBGstatus($userId)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => 'main_users'], ['u.backgroundchk_status', 'u.isactive'])
			->joinInner(['ur' => 'main_userrole'], 'u.id = ur.user_id', [])
			->joinInner(['r' => ROLE_ARRAY['tablename']], 'ur.role_id = r.' . ROLE_ARRAY['colid'], ['r.' . ROLE_ARRAY['colgroupid']])
			->where('u.id = ? AND u.isactive = 1', (int)$userId);
		return $this->fetchAll($select)->toArray();
	}

	public function getDepartmentAddress($deptId)
	{
		if (!$deptId) {
			return [];
		}
		$db = Zend_Db_Table::getDefaultAdapter();
		$select = $db->select()
			->from(['d' => 'main_department'], [])
			->joinInner(['mao' => 'map_address_owner'], "mao.owner_type = 'Department' AND mao.owner_id = d.id AND mao.isactive = 1", [])
			->joinInner(['a' => 'main_address'], 'mao.address_id = a.id', ['address1' => 'a.address_line_1'])
			->joinLeft(['c' => 'main_country'], 'a.country_id = c.id', ['country' => 'c.name'])
			->joinLeft(['s' => 'main_state'], 'a.state_id = s.id', ['state' => 's.name'])
			->joinLeft(['ct' => 'main_city'], 'a.city_id = ct.id', ['city' => 'ct.name'])
			->where('d.id = ?', (int)$deptId)
			->where('d.isactive = 1')
			->limit(1);
		return $db->fetchRow($select) ?: [];
	}

	public function getOrganizationAddress()
	{
		$db = Zend_Db_Table::getDefaultAdapter();
		$select = $db->select()
			->from(['co' => 'main_company'], [])
			->joinInner(['mao' => 'map_address_owner'], "mao.owner_type = 'Company' AND mao.owner_id = co.id AND mao.isactive = 1", [])
			->joinInner(['a' => 'main_address'], 'mao.address_id = a.id', ['address1' => 'a.address_line_1'])
			->joinLeft(['c' => 'main_country'], 'a.country_id = c.id', ['country' => 'c.name'])
			->joinLeft(['s' => 'main_state'], 'a.state_id = s.id', ['state' => 's.name'])
			->joinLeft(['ct' => 'main_city'], 'a.city_id = ct.id', ['city' => 'ct.name'])
			->where('co.isactive = 1')
			->limit(1);
		return $db->fetchRow($select) ?: [];
	}

	public function addUserLoginLogManager($dataTmp)
	{
		$db = Zend_Db_Table::getDefaultAdapter();
		$db->insert('main_userloginlog', [
			'userid'        => $dataTmp['id'],
			'emprole'       => $dataTmp['emprole'],
			'group_id'      => $dataTmp['group_id'],
			'username'      => $dataTmp['username'],
			'emailaddress'  => $dataTmp['emailaddress'],
			'userfullname'  => $dataTmp['userfullname'],
			'logindatetime' => $dataTmp['logindatetime'],
			'empipaddress'  => $dataTmp['empipaddress'],
			'profileimg'    => $dataTmp['profileimg'],
		]);
		return $db->lastInsertId('main_userloginlog');
	}

	public function getUserListForActivitylog()
	{
		$db = Zend_Db_Table::getDefaultAdapter();
		$query = 'SELECT g.id, g.username, (SELECT COUNT(*) FROM main_logmanager WHERE is_active = 1 AND last_modifiedby = g.id) cnt FROM main_users g WHERE g.isactive = 1';
		$result = $db->query($query);
		$username_arr = [];
		while ($row = $result->fetch()) {
			$username_arr[$row['id']]['userfullname'] = $row['username'];
			$username_arr[$row['id']]['cnt']          = $row['cnt'];
		}
		return $username_arr;
	}

	public function getUserList($id)
	{
		$db = Zend_Db_Table::getDefaultAdapter();
		$query = 'SELECT g.id, g.username, (SELECT COUNT(*) FROM main_logmanager WHERE is_active = 1 AND last_modifiedby = g.id) cnt FROM main_users g WHERE g.isactive = 1 AND g.id != ' . (int)$id;
		$result = $db->query($query);
		$username_arr = [];
		while ($row = $result->fetch()) {
			$username_arr[$row['id']]['userfullname'] = $row['username'];
			$username_arr[$row['id']]['cnt']          = $row['cnt'];
		}
		return $username_arr;
	}

	public function getOrganizationImg()
	{
		$db = Zend_Db_Table::getDefaultAdapter();
		$select = $db->select()->from('main_company', ['org_image'])->where('isactive = 1')->limit(1);
		return $db->fetchOne($select);
	}

	public function getUserData()
	{
		$result = $this->select()->setIntegrityCheck(false)->from(['u' => 'main_users'], ['u.*']);
		return $this->fetchAll($result)->toArray();
	}

	public function getUserImageByIds($userIdArray)
	{
		$ids = array_filter(array_map('intval', (array)$userIdArray));
		$userArray = [];
		if (!empty($ids)) {
			$db = Zend_Db_Table::getDefaultAdapter();
			$select = $db->select()
				->from(['u' => 'main_users'], ['u.id'])
				->joinLeft(['e' => 'main_employee'], 'u.empid = e.id', ['profileimg' => 'e.profileimg'])
				->where('u.id IN (?)', $ids)
				->where('u.isactive = 1');
			foreach ($db->fetchAll($select) as $user) {
				$userArray[$user['id']] = $user['profileimg'];
			}
		}
		return $userArray;
	}

	public function getMailSettingsData()
	{
		$select = $this->select()->setIntegrityCheck(false)->from(['m' => 'main_mail_settings'], ['m.*']);
		return $this->fetchAll($select)->toArray();
	}

	public function addOrUpdateSettingsData($data, $where)
	{
		$date = gmdate('Y-m-d H:i:s');
		$db = Zend_Db_Table::getDefaultAdapter();
		$cnt = (int)$db->fetchOne($db->select()->from('main_mail_settings', ['COUNT(id)']));

		if ($cnt > 0) {
			$db->update('main_mail_settings', [
				'tls'          => $data['tls'],
				'auth'         => $data['auth'],
				'port'         => $data['port'],
				'username'     => $data['username'],
				'password'     => $data['password'],
				'server_name'  => $data['server_name'],
				'createddate'  => $date,
				'modifieddate' => $date,
			]);
			return 'update';
		}
		$db->insert('main_mail_settings', [
			'tls'          => $data['tls'],
			'auth'         => $data['auth'],
			'port'         => $data['port'],
			'username'     => $data['username'],
			'password'     => $data['password'],
			'server_name'  => $data['server_name'],
			'createddate'  => $date,
			'modifieddate' => $date,
		]);
		return 'insert';
	}

	public function getUserTimemanagementRole($userId)
	{
		try {
			if ((int)$userId !== 1) {
				$select = $this->select()
					->setIntegrityCheck(false)
					->from(['u' => $this->_name], [
						'tm_role' => new Zend_Db_Expr(
							"(CASE WHEN g." . GROUP_ARRAY['colname'] . " = 'Management' OR g." . GROUP_ARRAY['colname'] . " = 'Manager' THEN 'Manager' ELSE CASE WHEN u.empid IN (SELECT id FROM main_employee WHERE isactive = 1) THEN 'Manager' ELSE 'Employee' END END)"
						),
					])
					->joinInner(['ur' => 'main_userrole'], 'ur.user_id = u.id', [])
					->joinInner(['r' => ROLE_ARRAY['tablename']], 'r.' . ROLE_ARRAY['colid'] . ' = ur.role_id', [])
					->joinInner(['g' => GROUP_ARRAY['tablename']], 'g.' . GROUP_ARRAY['colid'] . ' = r.' . ROLE_ARRAY['colgroupid'], [])
					->where('u.id = ?', (int)$userId);

				$tmRole = $this->fetchAll($select);
				return $tmRole[0]['tm_role'] ?? 'Employee';
			}
			return 1;
		} catch (\Throwable $th) {
			error_log('Users getUserTimemanagementRole Error: ' . $th->getMessage());
			return 'Employee';
		}
	}

	public function getUserDetailsforView($data)
	{
		$ids = array_filter(array_map('intval', explode(',', (string)$data)));
		if (empty($ids)) {
			return [];
		}
		$db = Zend_Db_Table::getDefaultAdapter();
		$select = $db->select()
			->from(['u' => 'main_users'], [])
			->joinLeft(['e' => 'main_employee'], 'u.empid = e.id', ['name' => new Zend_Db_Expr('COALESCE(e.userfullname, u.username)')])
			->where('u.id IN (?)', $ids)
			->group('u.id');
		return $db->fetchAll($select);
	}

	public function getUserFromEmp($empId)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => 'main_users'], 'u.id')
			->where('u.empid = ?', (int)$empId);

		return $this->fetchAll($select)->toArray();
	}

	public function getEmpFromUser($userid)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => 'main_users'], 'u.empid')
			->where('u.id = ?', (int)$userid);
		return $this->fetchAll($select)->toArray();
	}
}
