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
 * Legacy-Compatible Users Model (Auth & Session Service)
 *
 * Updated to query canonical `main_user`, `map_user_role`, and `main_employee`
 * while preserving all existing public method signatures and return contracts.
 * Refactored to comply with SSOT v7.1.0.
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
	protected $_name    = 'main_user';
	protected $_primary = 'id';

	/**
	 * Build DataGrid select for users (optional employee scope).
	 *
	 * @param string     $sort
	 * @param string     $by
	 * @param int        $pageNo
	 * @param int        $perPage
	 * @param string     $searchQuery
	 * @param int|string $a
	 * @return Zend_Db_Table_Select
	 */
	public function getData($sort, $by, $pageNo, $perPage, $searchQuery, $a)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from($this->_name, [
				'code'        => 'code',
				'username'    => 'username',
				'description' => 'description',
				'isactive'    => new Zend_Db_Expr('IF(isactive = 1, "Yes", "No")'),
				'id'          => 'id',
				'empid'       => 'employee_id',
			])
			->where('isactive != 5');

		if ($a !== '' && $a !== null) {
			$select->where('employee_id = ?', (int)$a);
		}
		if (!empty($searchQuery)) {
			$select->where($searchQuery);
		}

		$select->order("$by $sort")->limitPage((int)$pageNo, (int)$perPage);
		return $select;
	}

	/**
	 * Build DataGrid configuration.
	 */
	public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall, $a = '', $b = '', $c = '', $d = '')
	{
		try {
			$searchQuery = '';
			$objName     = ($a != '') ? 'empuser' : 'user';
			$searchArray = [];

			if ($searchData != '' && $searchData != 'undefined') {
				$searchValues = json_decode($searchData, true);
				if (is_array($searchValues)) {
					$db = $this->getAdapter();
					foreach ($searchValues as $key => $val) {
						if ($key === 'isactive') {
							$dbVal = ($val === 'Y' || $val === '1' || $val === 'Active') ? 1 : 0;
							$searchQuery .= ' isactive = ' . (int)$dbVal . ' AND ';
						} elseif (in_array($key, ['code', 'username', 'description'], true)) {
							$searchQuery .= " $key LIKE " . $db->quote('%' . $val . '%') . ' AND ';
						}
						$searchArray[$key] = $val;
					}
					$searchQuery = rtrim($searchQuery, ' AND ');
				}
			}

			$tableFields = [
				'action'      => 'Action',
				'code'        => 'Code',
				'username'    => 'User Name',
				'description' => 'Description',
				'isactive'    => 'Active',
			];

			$tablecontent = $this->getData($sort, $by, $pageNo, $perPage, $searchQuery, $a);
			$dataTmp = [
				'sort'          => $sort,
				'by'            => $by,
				'pageNo'        => $pageNo,
				'perPage'       => $perPage,
				'tablecontent'  => $tablecontent,
				'objectname'    => $objName,
				'extra'         => [],
				'tableheader'   => $tableFields,
				'jsGridFnName'  => 'getAjaxgridData',
				'menuName'      => 'Users',
				'jsFillFnName'  => '',
				'searchArray'   => $searchArray,
				'call'          => $call,
				'dashboardcall' => $dashboardcall,
				'search_filters' => [
					'isactive' => [
						'type'        => 'select',
						'filter_data' => ['' => 'All', 'Y' => 'Yes', 'N' => 'No'],
					],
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

	/**
	 * Check if a username is flagged strictly as an LDAP user.
	 *
	 * @param string $username
	 * @return bool
	 */
	public function isLdapUser($username)
	{
		if (empty($username)) {
			return false;
		}

		try {
			$db = $this->getAdapter();
			$select = $db->select()
				->from(['u' => $this->_name], ['id'])
				->where('u.ldapUserName = ?', $username)
				->where('u.is_ldap_user = 1')
				->where('u.isactive = 1')
				->limit(1);

			return (bool)$db->fetchOne($select);
		} catch (\Throwable $th) {
			error_log('isLdapUser Error: ' . $th->getMessage());
			return false;
		}
	}

	/**
	 * Check if a user has an LDAP fallback username configured.
	 *
	 * @param string $username
	 * @return bool
	 */
	public function hasLdapOption($username)
	{
		if (empty($username)) {
			return false;
		}

		try {
			$db = $this->getAdapter();
			$select = $db->select()
				->from(['u' => $this->_name], ['id'])
				->where('u.ldapUserName = ?', $username)
				->where('u.is_ldap_user = 0')
				->where('u.isactive = 1')
				->limit(1);

			return (bool)$db->fetchOne($select);
		} catch (\Throwable $th) {
			error_log('hasLdapOption Error: ' . $th->getMessage());
			return false;
		}
	}

	/**
	 * Build the Zend_Auth storage object for an authenticated user.
	 *
	 * @param string $username
	 * @return Zend_Db_Table_Row_Abstract|false
	 */
	public function getUserObject($username)
	{
		if (empty($username)) {
			return false;
		}

		$db    = $this->getAdapter();
		$ident = trim((string)$username);

		$query = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => $this->_name], [
				'u.*',
				'empid'      => 'u.employee_id',
				'isLdapUser' => new Zend_Db_Expr("IF(u.is_ldap_user = 1, 'Y', 'N')"),
				'emprole'    => 'r.id',
				'x_menu_id'  => new Zend_Db_Expr('0'),
			])
			->joinInner(
				['ur' => 'map_user_role'],
				'ur.user_id = u.id AND ur.isactive = 1 AND ur.datefrom <= CURDATE() AND (ur.dateto IS NULL OR ur.dateto >= CURDATE())',
				['urid' => 'ur.id']
			)
			->joinInner(
				['r' => ROLE_ARRAY['tablename']],
				'ur.role_id = r.' . ROLE_ARRAY['colid'] . ' AND r.' . ROLE_ARRAY['colisactive'] . " = 'Y'",
				['group_id' => ROLE_ARRAY['colgroupid']]
			)
			->joinLeft(
				['e' => 'main_employee'],
				'e.id = u.employee_id',
				[
					'profileimg'   => 'e.profileimg',
					'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), u.username)"),
					'is_orghead'   => new Zend_Db_Expr('CASE WHEN e.id IS NOT NULL AND e.reporting_manager_id IS NULL THEN 1 ELSE 0 END'),
				]
			)
			->where('u.isactive = 1')
			->where(
				$db->quoteInto('u.username = ?', $ident)
					. ' OR ' . $db->quoteInto('u.emailaddress = ?', $ident)
					. ' OR ' . $db->quoteInto('u.ldapUserName = ?', $ident)
			)
			->order('ur.id ASC')
			->limit(1);

		$resultOne = $this->fetchAll($query);

		if (isset($resultOne[0]) && (int)$resultOne[0]['isactive'] === 1) {
			return $resultOne[0];
		}
		return false;
	}

	/**
	 * Fetch single user row with role and employee summary.
	 *
	 * @param string $username
	 * @return Zend_Db_Table_Row_Abstract|null
	 */
	public function returnuser($username)
	{
		try {
			$db    = $this->getAdapter();
			$ident = trim((string)$username);

			$query = $this->select()
				->setIntegrityCheck(false)
				->from(['u' => $this->_name], [
					'u.*',
					'empid'     => 'u.employee_id',
					'emprole'   => 'r.id',
					'x_menu_id' => new Zend_Db_Expr('0'),
				])
				->joinInner(
					['ur' => 'map_user_role'],
					'ur.user_id = u.id AND ur.isactive = 1 AND ur.datefrom <= CURDATE() AND (ur.dateto IS NULL OR ur.dateto >= CURDATE())',
					[]
				)
				->joinInner(
					['r' => ROLE_ARRAY['tablename']],
					'ur.role_id = r.' . ROLE_ARRAY['colid'] . ' AND r.' . ROLE_ARRAY['colisactive'] . " = 'Y'",
					['group_id' => ROLE_ARRAY['colgroupid']]
				)
				->joinLeft(
					['e' => 'main_employee'],
					'e.id = u.employee_id',
					[
						'profileimg'   => 'e.profileimg',
						'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), u.username)"),
						'is_orghead'   => new Zend_Db_Expr('CASE WHEN e.id IS NOT NULL AND e.reporting_manager_id IS NULL THEN 1 ELSE 0 END'),
					]
				)
				->where('u.isactive = 1')
				->where(
					$db->quoteInto('u.username = ?', $ident)
						. ' OR ' . $db->quoteInto('u.emailaddress = ?', $ident)
						. ' OR ' . $db->quoteInto('u.ldapUserName = ?', $ident)
				)
				->order('ur.id ASC')
				->limit(1);

			return $this->fetchRow($query);
		} catch (\Throwable $th) {
			error_log('Users returnuser Error: ' . $th->getMessage());
			return null;
		}
	}

	/**
	 * Insert or update user record (legacy compatibility wrapper).
	 *
	 * @deprecated Prefer Default_Model_User::saveRecord().
	 */
	public function addOrUpdateUserModel($data, $where, $userid = '')
	{
		if ($where != '') {
			$bgStatus = $data['backgroundchk_status'] ?? null;
			unset(
				$data['backgroundchk_status'],
				$data['modeofentry'],
				$data['other_modeofentry'],
				$data['entrycomments'],
				$data['rccandidatename'],
				$data['selecteddate'],
				$data['candidatereferredby'],
				$data['contactnumber']
			);
			if (!empty($data)) {
				$this->update($data, $where);
			}
			if ($userid && $bgStatus !== null) {
				$this->getAdapter()->update('main_employee', [
					'backgroundchk_status' => $bgStatus,
					'modifiedby'           => $data['modifiedby'] ?? null,
					'modifieddate'         => $data['modifieddate'] ?? gmdate('Y-m-d H:i:s'),
				], ['id = ?' => (int)$userid]);
			}
			return 'update';
		}

		$this->insert($data);
		return (int)$this->getAdapter()->lastInsertId($this->_name);
	}

	public function updatePassword($data, $where)
	{
		$this->update($data, ['emailaddress = ?' => $where]);
	}

	/**
	 * Verify whether an active, unlocked user with a valid active role exists.
	 */
	public function isActiveUser($corpEmail)
	{
		try {
			$db    = $this->getAdapter();
			$ident = trim((string)$corpEmail);

			$userData = $db->select()
				->from(['a' => $this->_name], ['aid' => 'a.id'])
				->joinInner(
					['ur' => 'map_user_role'],
					'ur.user_id = a.id AND ur.isactive = 1 AND ur.datefrom <= CURDATE() AND (ur.dateto IS NULL OR ur.dateto >= CURDATE())',
					[]
				)
				->joinLeft(
					['r' => ROLE_ARRAY['tablename']],
					'r.' . ROLE_ARRAY['colid'] . ' = ur.role_id',
					['def_status' => new Zend_Db_Expr('IF(r.' . ROLE_ARRAY['colgroupid'] . " IN (1,5) AND a.userstatus = 'new', 'old', a.userstatus)")]
				)
				->where('a.isactive = 1')
				->where('r.' . ROLE_ARRAY['colisactive'] . " = 'Y'")
				->where('a.emptemplock = 0')
				->where(
					$db->quoteInto('a.username = ?', $ident)
						. ' OR ' . $db->quoteInto('a.emailaddress = ?', $ident)
						. ' OR ' . $db->quoteInto('a.ldapUserName = ?', $ident)
				);

			$countSelect = $db->select()
				->from(['ac' => $userData], ['count' => 'COUNT(*)'])
				->where("ac.def_status = 'old'");

			return $db->fetchAll($countSelect);
		} catch (\Throwable $e) {
			error_log('isActiveUser Error: ' . $e->getMessage());
			return [['count' => 0]];
		}
	}

	public function getActiveStatus($corpEmail)
	{
		try {
			$db    = $this->getAdapter();
			$ident = trim((string)$corpEmail);

			$userData = $this->select()
				->setIntegrityCheck(false)
				->from(['u' => $this->_name], ['status' => 'u.isactive', 'isaccountlock' => 'u.emptemplock'])
				->where(
					$db->quoteInto('u.username = ?', $ident)
						. ' OR ' . $db->quoteInto('u.emailaddress = ?', $ident)
						. ' OR ' . $db->quoteInto('u.ldapUserName = ?', $ident)
				);

			return $this->fetchAll($userData)->toArray();
		} catch (\Throwable $e) {
			error_log('getActiveStatus Error: ' . $e->getMessage());
			return [];
		}
	}

	public function getUserDateOfJoining($corpEmail)
	{
		try {
			$db    = $this->getAdapter();
			$ident = trim((string)$corpEmail);

			$userData = $this->select()
				->setIntegrityCheck(false)
				->from(['u' => $this->_name], [])
				->joinInner(['e' => 'main_employee'], 'e.id = u.employee_id', [
					'date_of_joining',
					'doj' => new Zend_Db_Expr('IF(e.date_of_joining <= CURDATE(), 1, 0)'),
				])
				->where(
					$db->quoteInto('u.username = ?', $ident)
						. ' OR ' . $db->quoteInto('u.emailaddress = ?', $ident)
						. ' OR ' . $db->quoteInto('u.ldapUserName = ?', $ident)
				);

			return $this->fetchAll($userData)->toArray();
		} catch (\Throwable $e) {
			error_log('getUserDateOfJoining Error: ' . $e->getMessage());
			return [];
		}
	}

	public function edituserPassword($data, $where)
	{
		$this->update($data, $where);
	}

	public function getUserDetailsByID($id, $flag = '')
	{
		if ($id === '' || $id === null) {
			return [];
		}

		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => $this->_name], ['u.*', 'empid' => 'u.employee_id'])
			->where('u.id = ?', (int)$id);

		if ($flag !== 'all') {
			$select->where('u.isactive = 1');
		}

		return $this->fetchAll($select)->toArray();
	}

	public function getUserDetails($id)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['e' => 'main_employee'], ['e.*'])
			->where('e.id = ?', (int)$id);

		return $this->fetchAll($select)->toArray();
	}

	public function getUserDetailsprofile($id)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['e' => 'main_employee'], ['e.*'])
			->joinInner(['u' => $this->_name], 'u.employee_id = e.id', ['user_id' => 'u.id'])
			->where('u.id = ?', (int)$id);

		return $this->fetchAll($select)->toArray();
	}

	public function getUsers()
	{
		$db = $this->getAdapter();
		$select = $db->select()
			->from(['u' => $this->_name], ['u.id'])
			->joinInner(['ur' => 'map_user_role'], 'u.id = ur.user_id AND ur.isactive = 1', [])
			->joinInner(['r' => ROLE_ARRAY['tablename']], 'ur.role_id = r.' . ROLE_ARRAY['colid'], [])
			->joinLeft(['e' => 'main_employee'], 'e.id = u.employee_id', [
				'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), u.username)"),
			])
			->where('r.' . ROLE_ARRAY['colgroupid'] . ' IN (?)', [MANAGER_GROUP, HR_GROUP, EMPLOYEE_GROUP, SYSTEMADMIN_GROUP])
			->where("u.userstatus = 'new'")
			->where('u.isactive = 1');

		return $db->fetchAll($select);
	}

	public function getUserDetailsByIDandFlag($id)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['e' => 'main_employee'], ['e.*'])
			->where('e.isactive IN (0,1)')
			->where('e.id = ?', (int)$id);

		return $this->fetchAll($select)->toArray();
	}

	public function getLoggedInUserPwd($id, $email, $employeid)
	{
		$db = $this->getAdapter();
		$select = $db->select()
			->from(['um' => $this->_name], ['emppassword'])
			->where('um.id = ?', (int)$id)
			->where('um.emailaddress = ?', $email)
			->where('um.username = ?', $employeid)
			->limit(1);

		return $db->fetchRow($select);
	}

	public function editadminPassword($newpswd, $id = '', $email = null, $employeid = '')
	{
		if ($id !== '' && $employeid !== '') {
			$this->update(['emppassword' => $newpswd], [
				'id = ?'           => (int)$id,
				'emailaddress = ?' => $email,
				'username = ?'     => $employeid,
			]);
		} else {
			$this->update(['emppassword' => $newpswd], ['emailaddress = ?' => $email]);
		}
	}

	public function getEmailAddressCount($email)
	{
		$db = $this->getAdapter();
		$select = $db->select()
			->from(['u' => $this->_name], ['emailcount' => 'COUNT(u.emailaddress)'])
			->joinLeft(['e' => 'main_employee'], 'e.id = u.employee_id', [
				'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), u.username)"),
			])
			->where('u.emailaddress = ?', $email)
			->where('u.isactive = 1')
			->where('u.emptemplock = 0');

		return $db->fetchAll($select);
	}

	public function getEmpDetailsByEmailAddress($email)
	{
		$db = $this->getAdapter();
		$select = $db->select()
			->from(['u' => $this->_name], ['u.emppassword', 'u.isactive', 'u.emptemplock'])
			->joinLeft(['e' => 'main_employee'], 'e.id = u.employee_id', [
				'userfullname' => new Zend_Db_Expr("COALESCE(NULLIF(e.userfullname, ''), u.username)"),
			])
			->where('u.emailaddress = ?', $email);

		return $db->fetchAll($select);
	}

	public function updatePwd($encodedPswd, $emailaddress)
	{
		$this->update(['emppassword' => $encodedPswd], ['emailaddress = ?' => $emailaddress]);
	}

	public function getOrganizationImg()
	{
		$db = $this->getAdapter();
		$val = $db->fetchOne($db->select()->from('main_company', ['org_image'])->where('isactive = 1')->limit(1));
		return ($val !== false) ? $val : '';
	}

	public function addUserLoginLogManager($dataTmp)
	{
		$db = $this->getAdapter();
		$db->insert('main_userloginlog', [
			'userid'        => (int)$dataTmp['id'],
			'emprole'       => (int)$dataTmp['emprole'],
			'group_id'      => (int)$dataTmp['group_id'],
			'username'      => (string)$dataTmp['username'],
			'emailaddress'  => (string)$dataTmp['emailaddress'],
			'userfullname'  => (string)$dataTmp['userfullname'],
			'logindatetime' => (string)$dataTmp['logindatetime'],
			'empipaddress'  => (string)$dataTmp['empipaddress'],
			'profileimg'    => (string)$dataTmp['profileimg'],
		]);

		return (int)$db->lastInsertId('main_userloginlog');
	}

	public function getUserData()
	{
		return $this->fetchAll($this->select())->toArray();
	}

	public function getMailSettingsData()
	{
		return $this->getAdapter()->fetchAll($this->getAdapter()->select()->from('main_mail_settings'));
	}

	public function getUserTimemanagementRole($userId)
	{
		try {
			if ((int)$userId === 1) {
				return 1;
			}

			$db = $this->getAdapter();
			$select = $db->select()
				->from(['u' => $this->_name], [
					'tm_role' => new Zend_Db_Expr(
						"(CASE WHEN g." . GROUP_ARRAY['colname'] . " IN ('Management', 'Manager') THEN 'Manager' "
							. "ELSE CASE WHEN EXISTS (SELECT 1 FROM main_employee rpt WHERE rpt.reporting_manager_id = u.employee_id AND rpt.isactive = 1) THEN 'Manager' "
							. "ELSE 'Employee' END END)"
					),
				])
				->joinInner(['ur' => 'map_user_role'], 'ur.user_id = u.id AND ur.isactive = 1', [])
				->joinInner(['r' => ROLE_ARRAY['tablename']], 'r.' . ROLE_ARRAY['colid'] . ' = ur.role_id', [])
				->joinInner(['g' => GROUP_ARRAY['tablename']], 'g.' . GROUP_ARRAY['colid'] . ' = r.' . ROLE_ARRAY['colgroupid'], [])
				->where('u.id = ?', (int)$userId)
				->limit(1);

			$row = $db->fetchOne($select);
			return ($row !== false) ? $row : 'Employee';
		} catch (\Throwable $th) {
			error_log('getUserTimemanagementRole Error: ' . $th->getMessage());
			return 'Employee';
		}
	}

	/**
	 * Resolve `main_user.id` for a given `main_employee.id`.
	 *
	 * @param int $empId
	 * @return array
	 */
	public function getUserFromEmp($empId)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => $this->_name], ['id'])
			->where('u.employee_id = ?', (int)$empId)
			->where('u.isactive != 5');

		return $this->fetchAll($select)->toArray();
	}

	/**
	 * Resolve `main_employee.id` (aliased as `empid` for caller parity) from `main_user.id`.
	 *
	 * @param int $userid
	 * @return array
	 */
	public function getEmpFromUser($userid)
	{
		$select = $this->select()
			->setIntegrityCheck(false)
			->from(['u' => $this->_name], ['empid' => 'u.employee_id'])
			->where('u.id = ?', (int)$userid)
			->where('u.isactive != 5');

		return $this->fetchAll($select)->toArray();
	}
}
