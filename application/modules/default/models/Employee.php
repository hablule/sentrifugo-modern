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
 * Employee Model
 *
 * Canonical worker identity domain (`main_employee`), enforcing SSOT v7.1.0,
 * read-only cached state awareness, dependency integrity, and backward-compatible
 * adapters for downstream modules (PA, Service Desk, Org Info, User/Role, Reports).
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Employee extends Zend_Db_Table_Abstract
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */

    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_employee';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Retrieve non-deleted employee records with optional filtering and pagination.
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
            $allowedCols = ['code', 'firstname', 'lastname', 'primary_work_email', 'userfullname'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . trim((string)$search_str) . '%');
            }
        }

        $select->order('userfullname ASC');

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Fetch employee card directory items and total count using normalized tables.
     * Never exposes sensitive PII from main_emp_personaldetail (DIG 9.5 #9).
     *
     * @param int         $limit
     * @param int         $offset
     * @param string|null $searchVal
     * @param string|null $searchStr
     * @param int|null    $roleId
     * @param array|null  $allowedEmpIds
     * @param int|null    $managerEmpId
     * @param bool        $includeInactive
     * @return array ['rows' => array, 'total' => int]
     */
    public function getCardDirectory(
        $limit = 20,
        $offset = 0,
        $searchVal = null,
        $searchStr = null,
        $roleId = null,
        $allowedEmpIds = null,
        $managerEmpId = null,
        $statusFilter = 1
    ) {
        $db = $this->getAdapter();

        $select = $db->select()
            ->from(['e' => $this->_name], [
                'id'                   => 'e.id',
                'empid'                => 'e.id',
                'code'                 => 'e.code',
                'firstname'            => 'e.firstname',
                'lastname'             => 'e.lastname',
                'userfullname'         => 'e.userfullname',
                'primary_work_email'   => 'e.primary_work_email',
                'emailaddress'         => 'e.primary_work_email',
                'profileimg'           => 'e.profileimg',
                'isactive'             => 'e.isactive',
                'date_of_joining'      => 'e.date_of_joining',
                'reporting_manager_id' => 'e.reporting_manager_id',
            ])
            ->joinLeft(['t' => 'main_title'], 'e.title_id = t.id', [
                'title_name' => 't.name',
            ])
            ->joinLeft(['et' => 'main_employment_type'], 'e.employment_type_id = et.id', [
                'employment_type_name' => 'et.name',
            ])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [
                'position_code' => 'p.code',
                'position_name' => new Zend_Db_Expr('COALESCE(p.name, jt.name)'),
            ])
            ->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [
                'jobtitle_name' => 'jt.name',
            ])
            ->joinLeft(['tm' => 'main_team'], 'p.team_id = tm.id', [])
            ->joinLeft(['sec' => 'main_section'], 'p.section_id = sec.id', [])
            ->joinLeft(['dept' => 'main_department'], 'p.department_id = dept.id', [])
            ->joinLeft(['divn' => 'main_division'], 'p.division_id = divn.id', [])
            ->joinLeft(['bu' => 'main_businessunit'], 'p.businessunit_id = bu.id', [])
            ->joinLeft(['comp' => 'main_company'], 'p.company_id = comp.id', [
                'department_name' => new Zend_Db_Expr("COALESCE(tm.name, sec.name, dept.name, divn.name, bu.name, comp.name, '')"),
                'org_unit_name'   => new Zend_Db_Expr("COALESCE(tm.name, sec.name, dept.name, divn.name, bu.name, comp.name, '')"),
            ])
            ->joinLeft(['u' => 'main_user'], 'e.id = u.employee_id', [
                'user_id' => 'u.id',
            ])
            ->joinLeft(['ur' => 'map_user_role'], "u.id = ur.user_id AND ur.isactive IN ('Y', '1')", [])
            ->joinLeft(['r' => 'main_role'], 'ur.role_id = r.id', [
                'role'         => new Zend_Db_Expr("COALESCE(GROUP_CONCAT(DISTINCT r.name SEPARATOR ', '), '')"),
                'emprole_name' => new Zend_Db_Expr("COALESCE(GROUP_CONCAT(DISTINCT r.name SEPARATOR ', '), '')"),
            ])
            ->where('e.isactive != 5')
            ->group('e.id');

        if ($statusFilter === 1 || $statusFilter === 0) {
            $select->where('e.isactive = ?', (int)$statusFilter);
        }

        if ($managerEmpId !== null && (int)$managerEmpId > 0) {
            $select->where('e.reporting_manager_id = ?', (int)$managerEmpId);
        }
        
        if (is_array($allowedEmpIds)) {
            if (empty($allowedEmpIds)) {
                return ['rows' => [], 'total' => 0];
            }
            $ids = array_values(array_unique(array_map('intval', $allowedEmpIds)));
            $select->where('e.id IN (?)', $ids);
        }

        $searchStr = trim((string)$searchStr);
        if (!empty($searchVal) && ($searchStr !== '' || $searchVal === 'emp_role')) {
            if ($searchVal === 'emp_name') {
                $select->where('e.userfullname LIKE ?', '%' . $searchStr . '%');
            } elseif ($searchVal === 'emp_id') {
                $select->where('(e.code LIKE ? OR e.id = ?)', '%' . $searchStr . '%', (int)$searchStr);
            } elseif ($searchVal === 'emp_role' && !empty($roleId)) {
                $select->where('ur.role_id = ?', (int)$roleId);
            }
        }

        $countSelect = clone $select;
        $countSelect->reset(Zend_Db_Select::ORDER)
            ->reset(Zend_Db_Select::LIMIT_COUNT)
            ->reset(Zend_Db_Select::LIMIT_OFFSET);
        $total = count($db->fetchCol($db->select()->from(['sub' => $countSelect], ['id'])));

        $select->order('e.userfullname ASC');
        if ($limit !== null && (int)$limit > 0) {
            $select->limit((int)$limit, (int)$offset);
        }

        return [
            'rows'  => $db->fetchAll($select),
            'total' => $total,
        ];
    }

    /**
     * Resolve an Organizational Unit or Role into active Employee IDs.
     * Used by PA Campaign Audience targeting.
     *
     * @param string $unitType
     * @param int    $unitId
     * @return array
     */
    public function getEmployeeIdsByOrgUnit($unitType, $unitId)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], ['id'])
            ->where('e.isactive = 1');

        if ($unitType === 'All') {
            return $db->fetchCol($select);
        }

        if ($unitType === 'Employee') {
            return [(int)$unitId];
        }

        if ($unitType === 'Role') {
            $select->joinInner(['u' => 'main_user'], 'e.id = u.employee_id', [])
                ->joinInner(['ur' => 'map_user_role'], 'u.id = ur.user_id', [])
                ->where('ur.role_id = ?', (int)$unitId)
                ->where("ur.isactive IN ('Y', '1')")
                ->where('ur.datefrom <= CURDATE()')
                ->where('(ur.dateto IS NULL OR ur.dateto >= CURDATE())');
            return $db->fetchCol($select);
        }

        $select->joinInner(['a' => 'main_emp_assignment'], 'e.id = a.employee_id', [])
            ->joinInner(['p' => 'main_position'], 'a.position_id = p.id', [])
            ->where('a.isactive = 1')
            ->where('a.start_date <= CURDATE()')
            ->where('(a.end_date IS NULL OR a.end_date >= CURDATE())')
            ->where('p.isactive = 1');

        $columnMap = [
            'Company'      => 'company_id',
            'BusinessUnit' => 'businessunit_id',
            'Division'     => 'division_id',
            'Department'   => 'department_id',
            'Section'      => 'section_id',
            'Team'         => 'team_id',
        ];

        if (isset($columnMap[$unitType])) {
            $select->where('p.' . $columnMap[$unitType] . ' = ?', (int)$unitId);
        }

        return $db->fetchCol($select);
    }

    /**
     * Build DataGrid configuration for the Employee Directory.
     *
     * @param string      $sort
     * @param string      $by
     * @param int         $perPage
     * @param int         $pageNo
     * @param string      $searchData
     * @param string|null $call
     * @param string|null $dashboardcall
     * @param int|null    $exParam1
     * @return array
     */
    public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall, $exParam1 = null, $allowedEmpIds = null)
    {
        $db = $this->getAdapter();
        $searchQuery = '';
        $searchArray = [];
        $allowedSearchCols = [
            'code'                   => 'e.code',
            'userfullname'           => 'e.userfullname',
            'primary_work_email'     => 'e.primary_work_email',
            'position_name'          => 'COALESCE(p.name, jt.name)',
            'reporting_manager_name' => 'mgr.userfullname',
        ];

        $conditions = [];

        if (is_array($allowedEmpIds)) {
            if (empty($allowedEmpIds)) {
                $conditions[] = '1 = 0';
            } else {
                $safeIds = implode(',', array_map('intval', $allowedEmpIds));
                $conditions[] = "e.id IN ($safeIds)";
            }
        }

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    $val = trim((string)$val);
                    if ($val === '') {
                        continue;
                    }

                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $conditions[] = 'e.isactive = ' . (int)$dbVal;
                    } elseif ($key === 'employment_type_name') {
                        $conditions[] = 'e.employment_type_id = ' . (int)$val;
                    } elseif ($key === 'date_of_joining') {
                        $dbDate = sapp_Global::change_date(urldecode($val), 'database');
                        $conditions[] = 'e.date_of_joining = ' . $db->quote($dbDate);
                    } elseif (isset($allowedSearchCols[$key])) {
                        $colExpr = $allowedSearchCols[$key];
                        $conditions[] = "$colExpr LIKE " . $db->quote('%' . $val . '%');
                    }

                    $searchArray[$key] = $val;
                }
            }
        }

        $searchQuery = implode(' AND ', $conditions);

        $tableHeaders = [
            'action'                 => 'Action',
            'code'                   => 'Employee Code',
            'userfullname'           => 'Full Name',
            'primary_work_email'     => 'Work Email',
            'employment_type_name'   => 'Employment Type',
            'position_name'          => 'Position',
            'reporting_manager_name' => 'Reporting Manager',
            'date_of_joining'        => 'Joining Date',
            'status_text'            => 'Status',
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        $empTypePairs = $db->fetchPairs(
            $db->select()->from('main_employment_type', ['id', 'name'])->where('isactive != 5')->order('name ASC')
        );

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'employee',
            'extra'          => [],
            'tableheader'    => $tableHeaders,
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Employee Directory',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'employment_type_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $empTypePairs,
                ],
                'date_of_joining' => [
                    'type' => 'datepicker',
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive'],
                ],
            ],
        ];
    }

    /**
     * Build Zend_Db_Select for the Employee Directory DataGrid.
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
        $sortDir = (strtoupper((string)$sort) === 'DESC') ? 'DESC' : 'ASC';

        $orderMap = [
            'code'                   => 'e.code',
            'userfullname'           => 'e.userfullname',
            'primary_work_email'     => 'e.primary_work_email',
            'employment_type_name'   => 'et.name',
            'position_name'          => 'COALESCE(p.name, jt.name)',
            'reporting_manager_name' => 'mgr.userfullname',
            'date_of_joining'        => 'e.date_of_joining',
            'status_text'            => 'e.isactive',
        ];
        $orderCol = $orderMap[$by] ?? 'e.userfullname';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['e' => $this->_name], [
                'id'                 => 'e.id',
                'code'               => 'e.code',
                'userfullname'       => 'e.userfullname',
                'profileimg'         => 'e.profileimg',
                'primary_work_email' => 'e.primary_work_email',
                'date_of_joining'    => new Zend_Db_Expr("DATE_FORMAT(e.date_of_joining, '" . DATEFORMAT_MYSQL . "')"),
                'status_text'        => new Zend_Db_Expr("CASE WHEN e.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinLeft(['et' => 'main_employment_type'], 'e.employment_type_id = et.id', [
                'employment_type_name' => 'et.name',
            ])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
            ->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [
                'position_name' => new Zend_Db_Expr("COALESCE(p.name, jt.name, '-')"),
            ])
            ->joinLeft(['mgr' => $this->_name], 'e.reporting_manager_id = mgr.id', [
                'reporting_manager_name' => new Zend_Db_Expr("COALESCE(mgr.userfullname, '-')"),
            ])
            ->where('e.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$orderCol $sortDir")->limitPage((int)$pageNo, (int)$perPage);

        return $select;
    }

    /**
     * Return [id => userfullname] pairs for active or all non-deleted employees.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'userfullname'])
            ->where('isactive != 5')
            ->order('userfullname ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Retrieve enriched hero/header summary metadata for the Employee Profile shell.
     *
     * @param int $id
     * @return array|null
     */
    public function getProfileHeaderData($id)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], ['e.*'])
            ->joinLeft(['t' => 'main_title'], 'e.title_id = t.id', [
                'title_name' => 't.name',
                'is_prefix'  => 't.is_prefix',
                'is_suffix'  => 't.is_suffix',
            ])
            ->joinLeft(['et' => 'main_employment_type'], 'e.employment_type_id = et.id', [
                'employment_type_name' => 'et.name',
            ])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [
                'position_code' => 'p.code',
                'position_name' => new Zend_Db_Expr('COALESCE(p.name, jt.name)'),
            ])
            ->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [
                'jobtitle_name' => 'jt.name',
            ])
            ->joinLeft(['comp' => 'main_company'], 'p.company_id = comp.id', [
                'company_name' => 'comp.name',
            ])
            ->joinLeft(['bu' => 'main_businessunit'], 'p.businessunit_id = bu.id', [
                'businessunit_name' => 'bu.name',
            ])
            ->joinLeft(['divn' => 'main_division'], 'p.division_id = divn.id', [
                'division_name' => 'divn.name',
            ])
            ->joinLeft(['dept' => 'main_department'], 'p.department_id = dept.id', [
                'department_name' => 'dept.name',
            ])
            ->joinLeft(['sec' => 'main_section'], 'p.section_id = sec.id', [
                'section_name' => 'sec.name',
            ])
            ->joinLeft(['tm' => 'main_team'], 'p.team_id = tm.id', [
                'team_name' => 'tm.name',
            ])
            ->joinLeft(['mgr' => $this->_name], 'e.reporting_manager_id = mgr.id', [
                'reporting_manager_name' => 'mgr.userfullname',
            ])
            ->joinLeft(['ref' => $this->_name], 'e.candidatereferredby = ref.id', [
                'referrer_name' => 'ref.userfullname',
            ])
            ->joinLeft(['epd' => 'main_emp_personaldetail'], 'e.id = epd.employee_id AND epd.isactive != 5', [
                'primary_personal_email' => 'epd.primary_personal_email',
            ])
            ->where('e.id = ?', (int)$id)
            ->where('e.isactive != 5');

        $row = $db->fetchRow($select);
        if (!$row) {
            return null;
        }

        $row['org_unit_name'] = $row['team_name']
            ?: ($row['section_name']
                ?: ($row['department_name']
                    ?: ($row['division_name']
                        ?: ($row['businessunit_name']
                            ?: ($row['company_name'] ?: 'Unassigned')))));

        return $row;
    }

    /**
     * Retrieve a single non-deleted canonical employee record.
     *
     * @param int $id
     * @return array|null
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
     * Retrieve polymorphic physical addresses mapped to an employee (`map_address_owner`).
     *
     * @param int $employeeId
     * @return array
     */
    public function getAddressesByEmployee($employeeId)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['mao' => 'map_address_owner'], [
                'map_id'       => 'mao.id',
                'is_primary'   => 'mao.is_primary',
                'is_permanent' => 'mao.is_permanent',
            ])
            ->joinInner(['a' => 'main_address'], 'mao.address_id = a.id', [
                'address_id'     => 'a.id',
                'code'           => 'a.code',
                'name'           => 'a.name',
                'address_line_1' => 'a.address_line_1',
                'address_line_2' => 'a.address_line_2',
                'address_line_3' => 'a.address_line_3',
            ])
            ->joinInner(['at' => 'main_address_type'], 'a.address_type_id = at.id', ['address_type_name' => 'at.name'])
            ->joinInner(['c' => 'main_country'], 'a.country_id = c.id', ['country_name' => 'c.name'])
            ->joinInner(['s' => 'main_state'], 'a.state_id = s.id', ['state_name' => 's.name'])
            ->joinInner(['ci' => 'main_city'], 'a.city_id = ci.id', ['city_name' => 'ci.name'])
            ->joinLeft(['pc' => 'main_postal_code'], 'a.postal_code_id = pc.id', ['postal_code' => 'pc.code'])
            ->where('mao.owner_type = ?', 'Employee')
            ->where('mao.owner_id = ?', (int)$employeeId)
            ->where('mao.isactive != 5')
            ->where('a.isactive != 5')
            ->order(['mao.is_primary DESC', 'mao.is_permanent DESC', 'a.name ASC']);

        return $db->fetchAll($select);
    }

    /**
     * Retrieve digital presence handles owned by an employee (`main_digitalpresence`).
     *
     * @param int $employeeId
     * @return array
     */
    public function getDigitalPresenceByEmployee($employeeId)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['dp' => 'main_digitalpresence'], [
                'id'             => 'dp.id',
                'digitaladdress' => 'dp.digitaladdress',
                'isactive'       => 'dp.isactive',
            ])
            ->joinInner(['dm' => 'main_digitalmedia'], 'dp.digitalmedia_id = dm.id', ['media_name' => 'dm.name'])
            ->joinInner(['dmt' => 'main_digitalmediatype'], 'dm.digitalmediatype_id = dmt.id', ['media_type_name' => 'dmt.name'])
            ->joinInner(['dmc' => 'main_digitalmediacategory'], 'dm.digitalmediacategory_id = dmc.id', ['media_category_name' => 'dmc.name'])
            ->where('dp.employee_id = ?', (int)$employeeId)
            ->where('dp.isactive != 5')
            ->order('dm.name ASC');

        return $db->fetchAll($select);
    }

    /**
     * Retrieve polymorphic phone numbers mapped to an employee (`map_phone_owner`).
     *
     * @param int $employeeId
     * @return array
     */
    public function getPhonesByEmployee($employeeId)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['mpo' => 'map_phone_owner'], [
                'map_id'     => 'mpo.id',
                'is_primary' => 'mpo.is_primary',
            ])
            ->joinInner(['pn' => 'main_phone_number'], 'mpo.phone_number_id = pn.id', [
                'phone_id' => 'pn.id',
                'number'   => 'pn.number',
            ])
            ->joinInner(['pt' => 'main_phone_type'], 'pn.type_id = pt.id', ['type_name' => 'pt.name'])
            ->joinInner(['pc' => 'main_phone_category'], 'pn.category_id = pc.id', ['category_name' => 'pc.name'])
            ->where('mpo.owner_type = ?', 'Employee')
            ->where('mpo.owner_id = ?', (int)$employeeId)
            ->where('mpo.isactive != 5')
            ->where('pn.isactive != 5')
            ->order(['mpo.is_primary DESC', 'pn.number ASC']);

        return $db->fetchAll($select);
    }

    /**
     * Retrieve read-only profile sub-collections gated by per-module view privileges.
     *
     * @param int   $employeeId
     * @param array $perms Structured ACL map: [$moduleKey => ['view' => bool, ...]]
     * @return array
     */
    public function getProfileSubCollections($employeeId, array $perms = [])
    {
        $db    = $this->getAdapter();
        $empId = (int)$employeeId;
        $canView = function ($key) use ($perms) {
            return empty($perms) || !empty($perms[$key]['view']);
        };

        $out = [
            'assignments'    => [],
            'experiences'    => [],
            'educations'     => [],
            'skills'         => [],
            'certifications' => [],
            'compensations'  => [],
            'bank_accounts'  => [],
            'payment_cards'  => [],
            'documents'      => [],
            'relationships'  => [],
            'health_issues'  => [],
            'disabilities'   => [],
            'military'       => [],
            'veteran_status' => [],
        ];

        $safeFetch = function (Zend_Db_Select $select) use ($db) {
            try {
                return $db->fetchAll($select);
            } catch (\Throwable $e) {
                error_log('Employee Profile SubCollection Error: ' . $e->getMessage());
                return [];
            }
        };

        if ($canView('empassignment')) {
            $out['assignments'] = $safeFetch(
                $db->select()
                    ->from(['a' => 'main_emp_assignment'], ['id', 'assignment_type', 'allocated_fte', 'start_date', 'end_date', 'isactive'])
                    ->joinInner(['p' => 'main_position'], 'a.position_id = p.id', [
                        'position_code' => 'p.code',
                        'position_name' => new Zend_Db_Expr("COALESCE(NULLIF(p.name, ''), jt.name)"),
                    ])
                    ->joinInner(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', ['jobtitle_name' => 'jt.name'])
                    ->joinInner(['et' => 'main_employment_type'], 'a.employment_type_id = et.id', ['employment_type_name' => 'et.name'])
                    ->joinInner(['ar' => 'main_assignment_reason'], 'a.assignment_reason_id = ar.id', ['reason_name' => 'ar.name'])
                    ->joinLeft(['tm' => 'main_team'], 'p.team_id = tm.id', [])
                    ->joinLeft(['sec' => 'main_section'], 'p.section_id = sec.id', [])
                    ->joinLeft(['dept' => 'main_department'], 'p.department_id = dept.id', [])
                    ->joinLeft(['divn' => 'main_division'], 'p.division_id = divn.id', [])
                    ->joinLeft(['bu' => 'main_businessunit'], 'p.businessunit_id = bu.id', [])
                    ->joinLeft(['comp' => 'main_company'], 'p.company_id = comp.id', [
                        'org_unit_name' => new Zend_Db_Expr("COALESCE(tm.name, sec.name, dept.name, divn.name, bu.name, comp.name, '')"),
                    ])
                    ->where('a.employee_id = ?', $empId)
                    ->where('a.isactive != 5')
                    ->order([new Zend_Db_Expr('a.end_date IS NULL DESC'), 'a.start_date DESC'])
            );
        }

        if ($canView('empexperience')) {
            $out['experiences'] = (new Default_Model_Empexperience())->getByEmployee($empId, false);
        }

        if ($canView('emprelationship')) {
            $out['relationships'] = (new Default_Model_Emprelationship())->getByEmployee($empId, false);
        }

        if ($canView('empeducation')) {
            $out['educations'] = $safeFetch(
                $db->select()
                    ->from(['ed' => 'main_emp_education'], ['id', 'status', 'start_date', 'end_date', 'score_achieved', 'score_max', 'isactive'])
                    ->joinInner(['i' => 'main_institution'], 'ed.institution_id = i.id', ['institution_name' => 'i.name'])
                    ->joinInner(['sl' => 'main_study_level'], 'ed.study_level_id = sl.id', ['study_level_name' => 'sl.name'])
                    ->joinInner(['sf' => 'main_study_field'], 'ed.study_field_id = sf.id', ['study_field_name' => 'sf.name'])
                    ->where('ed.employee_id = ?', $empId)
                    ->where('ed.isactive != 5')
                    ->order('ed.end_date DESC')
            );
        }

        if ($canView('empskill')) {
            $out['skills'] = $safeFetch(
                $db->select()
                    ->from(['es' => 'main_emp_skill'], ['id', 'measurement_value', 'acquired_since', 'effective_from', 'effective_to', 'isactive'])
                    ->joinInner(['s' => 'main_skill'], 'es.skill_id = s.id', ['skill_name' => 's.name'])
                    ->joinInner(['ss' => 'main_skill_source'], 'es.skill_source_id = ss.id', ['source_name' => 'ss.name'])
                    ->joinLeft(['mi' => 'main_measurement_index'], 'es.measurement_index_id = mi.id', ['measurement_label' => 'mi.value'])
                    ->joinLeft(['cl' => 'main_competency_level'], 'es.competency_level_id = cl.id', ['competency_name' => 'cl.name'])
                    ->where('es.employee_id = ?', $empId)
                    ->where('es.isactive != 5')
                    ->order([new Zend_Db_Expr('es.effective_to IS NULL DESC'), 's.name ASC'])
            );
        }

        if ($canView('empcertification')) {
            $out['certifications'] = $safeFetch(
                $db->select()
                    ->from(['ec' => 'main_emp_certification'], ['id', 'credential_number', 'credential_status', 'issued_date', 'expiry_date', 'isactive'])
                    ->joinInner(['c' => 'main_certificate'], 'ec.certificate_id = c.id', ['certificate_name' => 'c.name'])
                    ->joinLeft(['cp' => 'main_certificate_provider'], 'ec.provider_id = cp.id', ['provider_name' => 'cp.name'])
                    ->where('ec.employee_id = ?', $empId)
                    ->where('ec.isactive != 5')
                    ->order('ec.issued_date DESC')
            );
        }

        if ($canView('empcompensation')) {
            $out['compensations'] = $safeFetch(
                $db->select()
                    ->from(['ec' => 'main_emp_compensation'], ['id', 'base_amount', 'start_date', 'end_date', 'isactive'])
                    ->joinInner(['pg' => 'main_pay_group'], 'ec.pay_group_id = pg.id', ['pay_group_name' => 'pg.name'])
                    ->joinInner(['rb' => 'main_remunerationbasis'], 'ec.remunerationbasis_id = rb.id', ['basis_name' => 'rb.name'])
                    ->joinInner(['cur' => 'main_currency'], 'ec.currency_id = cur.id', ['currency_code' => 'cur.code'])
                    ->where('ec.employee_id = ?', $empId)
                    ->where('ec.isactive != 5')
                    ->order([new Zend_Db_Expr('ec.end_date IS NULL DESC'), 'ec.start_date DESC'])
            );
        }

        if ($canView('empbankaccount')) {
            $out['bank_accounts'] = $safeFetch(
                $db->select()
                    ->from(['ba' => 'main_emp_bank_account'], ['id', 'account_number', 'iban', 'is_default', 'isactive'])
                    ->joinInner(['b' => 'main_bank'], 'ba.bank_id = b.id', ['bank_name' => 'b.name'])
                    ->joinInner(['bat' => 'main_bank_account_type'], 'ba.bank_account_type_id = bat.id', ['account_type_name' => 'bat.name'])
                    ->where('ba.employee_id = ?', $empId)
                    ->where('ba.isactive != 5')
                    ->order(['ba.is_default DESC', 'b.name ASC'])
            );
        }

        if ($canView('emppaymentcard')) {
            $out['payment_cards'] = $safeFetch(
                $db->select()
                    ->from(['pc' => 'main_emp_payment_card'], ['id', 'masked_card_number', 'card_last_four', 'issued_date', 'expiry_date', 'is_default', 'isactive'])
                    ->joinInner(['mpc' => 'main_payment_card'], 'pc.payment_card_id = mpc.id', ['card_name' => 'mpc.name'])
                    ->where('pc.employee_id = ?', $empId)
                    ->where('pc.isactive != 5')
                    ->order(['pc.is_default DESC', 'pc.expiry_date DESC'])
            );
        }

        if ($canView('empdocument')) {
            $out['documents'] = $safeFetch(
                $db->select()
                    ->from(['ed' => 'main_emp_document'], ['id', 'document_title', 'document_number', 'status_text', 'issued_date', 'expiry_date', 'isactive'])
                    ->joinInner(['d' => 'main_document'], 'ed.document_id = d.id', ['document_name' => 'd.name'])
                    ->joinLeft(['dp' => 'main_document_provider'], 'ed.document_provider_id = dp.id', ['provider_name' => 'dp.name'])
                    ->joinLeft(['dsl' => 'main_document_status_list'], 'ed.document_status_list_id = dsl.id', ['status_label' => 'dsl.value'])
                    ->where('ed.employee_id = ?', $empId)
                    ->where('ed.isactive != 5')
                    ->order('ed.issued_date DESC')
            );
        }

        if ($canView('emphealthissue')) {
            $out['health_issues'] = $safeFetch(
                $db->select()
                    ->from(['ehi' => 'main_emp_health_issue'], ['id', 'severity_value', 'condition_status', 'diagnosed_on', 'isactive'])
                    ->joinInner(['hi' => 'main_health_issue'], 'ehi.health_issue_id = hi.id', ['issue_name' => 'hi.name'])
                    ->joinLeft(['hsl' => 'main_health_severity_level'], 'ehi.severity_level_id = hsl.id', ['severity_label' => 'hsl.value'])
                    ->where('ehi.employee_id = ?', $empId)
                    ->where('ehi.isactive != 5')
                    ->order('ehi.diagnosed_on DESC')
            );
        }

        if ($canView('empdisability')) {
            $out['disabilities'] = $safeFetch(
                $db->select()
                    ->from(['edis' => 'main_emp_disability'], ['id', 'onset_date', 'accommodation_required', 'accommodation_notes', 'isactive'])
                    ->joinInner(['d' => 'main_disability'], 'edis.disability_id = d.id', ['disability_name' => 'd.name'])
                    ->where('edis.employee_id = ?', $empId)
                    ->where('edis.isactive != 5')
                    ->order('d.name ASC')
            );
        }

        if ($canView('empmilitaryservice')) {
            $out['military'] = (new Default_Model_Empmilitaryservice())->getByEmployee($empId, false);
        }

        if ($canView('empveteranstatus')) {
            $out['veteran_status'] = $safeFetch(
                $db->select()
                    ->from(['evs' => 'main_emp_veteran_status'], ['id', 'determination_source', 'effective_from', 'effective_to', 'isactive'])
                    ->joinInner(['c' => 'main_country'], 'evs.country_id = c.id', ['country_name' => 'c.name'])
                    ->joinInner(['vs' => 'main_veteran_status'], 'evs.veteran_status_id = vs.id', ['status_name' => 'vs.name'])
                    ->where('evs.employee_id = ?', $empId)
                    ->where('evs.isactive != 5')
                    ->order([new Zend_Db_Expr('evs.effective_to IS NULL DESC'), 'evs.effective_from DESC'])
            );
        }

        return $out;
    }

    /**
     * Resolve downward reporting employees via cycle-safe iterative BFS.
     * Returns an associative map [employee_id => depth_level] (1 = Direct Report).
     *
     * @param int  $managerEmpId
     * @param bool $includeIndirect True for L1+, false for direct L1 reports only
     * @return array
     */
    public function getDownwardReportIds($managerEmpId, $includeIndirect = true)
    {
        $rootId = (int)$managerEmpId;
        if ($rootId <= 0) {
            return [];
        }

        $db       = $this->getAdapter();
        $visited  = [$rootId => true];
        $result   = [];
        $frontier = [$rootId];
        $depth    = 1;

        while (!empty($frontier) && $depth <= 20) {
            $select = $db->select()
                ->from($this->_name, ['id'])
                ->where('reporting_manager_id IN (?)', $frontier)
                ->where('isactive != 5');

            $children     = $db->fetchCol($select);
            $nextFrontier = [];

            foreach ($children as $childId) {
                $cid = (int)$childId;
                if ($cid > 0 && !isset($visited[$cid])) {
                    $visited[$cid]  = true;
                    $result[$cid]   = $depth;
                    $nextFrontier[] = $cid;
                }
            }

            if (!$includeIndirect) {
                break;
            }
            $frontier = $nextFrontier;
            $depth++;
        }

        return $result;
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    /**
     * Insert or update an employee record with auto-computed display name and audit fields.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        if (isset($data['firstname']) || isset($data['lastname'])) {
            $first  = trim((string)($data['firstname'] ?? ''));
            $middle = trim((string)($data['middlename'] ?? ''));
            $last   = trim((string)($data['lastname'] ?? ''));
            $data['userfullname'] = preg_replace('/\s+/', ' ', trim($first . ' ' . $middle . ' ' . $last));
        }

        if (!empty($id)) {
            $data['modifiedby']   = (int)$userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int)$id]);
            return 'update';
        }

        $data['createdby']   = (int)$userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return (int)$this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete an employee after checking active downstream dependencies.
     *
     * @param int $id
     * @return int
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Employee. Active direct reports, assignments, or organizational unit leadership references exist.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => 5,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ];

        return $this->update($data, ['id = ?' => (int)$id]);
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
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => ((int)$status === 1) ? 1 : 0,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s'),
        ];

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & HIERARCHY HELPERS (Alphabetical)
     * ================================================================================= */

    /**
     * Check whether a unique employee field already exists.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        $allowedFields = ['code', 'primary_work_email'];
        if (!in_array($field, $allowedFields, true)) {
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
     * Check whether an employee has active blocking references prior to soft delete.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db    = $this->getAdapter();
        $empId = (int)$id;

        try {
            // 1. Active direct reports
            $subCheck = $db->select()->from($this->_name, 'id')
                ->where('reporting_manager_id = ?', $empId)
                ->where('isactive != 5')
                ->limit(1);
            if ((bool)$db->fetchOne($subCheck)) {
                return true;
            }

            // 2. Active position assignments
            $asnCheck = $db->select()->from('main_emp_assignment', 'id')
                ->where('employee_id = ?', $empId)
                ->where('isactive = 1')
                ->where('end_date IS NULL')
                ->limit(1);
            if ((bool)$db->fetchOne($asnCheck)) {
                return true;
            }

            // 3. Organizational unit heads / representatives
            $orgChecks = [
                ['main_company', 'representative_id'],
                ['main_businessunit', 'unithead_id'],
                ['main_division', 'representative_id'],
                ['main_department', 'representative_id'],
                ['main_section', 'representative_id'],
                ['main_team', 'representative_id'],
            ];
            foreach ($orgChecks as $pair) {
                $sel = $db->select()->from($pair[0], 'id')
                    ->where("{$pair[1]} = ?", $empId)
                    ->where('isactive = 1')
                    ->limit(1);
                if ((bool)$db->fetchOne($sel)) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            error_log('Employee Dependency Check Error: ' . $e->getMessage());
            return true;
        }

        return false;
    }

    /**
     * Retrieve active direct report IDs for a manager (used by PA 360).
     *
     * @param int $managerId
     * @return array
     */
    public function getDirectReportIdsByEmployee($managerId)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from($this->_name, ['id'])
            ->where('reporting_manager_id = ?', (int)$managerId)
            ->where('isactive = 1');

        return $db->fetchCol($select);
    }

    /**
     * Retrieve the reporting manager ID for an employee (used by PA).
     *
     * @param int $employeeId
     * @return int|null
     */
    public function getManagerIdByEmployee($employeeId)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from($this->_name, ['reporting_manager_id'])
            ->where('id = ?', (int)$employeeId)
            ->where('isactive != 5')
            ->limit(1);

        $result = $db->fetchOne($select);
        return $result ? (int)$result : null;
    }

    /**
     * Retrieve peer employee IDs sharing the same reporting manager (used by PA 360).
     *
     * @param int $employeeId
     * @return array
     */
    public function getPeerIdsByEmployee($employeeId)
    {
        $managerId = $this->getManagerIdByEmployee($employeeId);
        if (!$managerId) {
            return [];
        }

        $db = $this->getAdapter();
        $select = $db->select()
            ->from($this->_name, ['id'])
            ->where('reporting_manager_id = ?', (int)$managerId)
            ->where('id != ?', (int)$employeeId)
            ->where('isactive = 1');

        return $db->fetchCol($select);
    }

    /**
     * Check whether an active Primary assignment currently controls cached fields.
     *
     * @param int $employeeId
     * @return bool
     */
    public function hasActivePrimaryAssignment($employeeId)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from('main_emp_assignment', 'id')
            ->where('employee_id = ?', (int)$employeeId)
            ->where("assignment_type = 'Primary'")
            ->where('isactive = 1')
            ->where('end_date IS NULL')
            ->limit(1);

        return (bool)$db->fetchOne($select);
    }

    /* =================================================================================
     * GROUP 7: BACKWARD-COMPATIBILITY ADAPTERS (SSOT XI.4 / XI.5)
     * ================================================================================= */

    /**
     * @deprecated Use Default_Model_Employee::saveRecord() instead.
     */
    public function SaveorUpdateEmployeeData($data, $where)
    {
        $mapped = $this->_translateLegacyEmployeePayload((array)$data);

        if ($where !== '') {
            if (is_array($where)) {
                $normalizedWhere = [];
                foreach ($where as $k => $v) {
                    $normalizedWhere[str_replace('user_id', 'id', $k)] = $v;
                }
                $where = $normalizedWhere;
            } else {
                $where = str_replace('user_id', 'id', (string)$where);
            }

            $mapped['modifiedby']   = $mapped['modifiedby'] ?? (Zend_Auth::getInstance()->getStorage()->read()->id ?? 0);
            $mapped['modifieddate'] = $mapped['modifieddate'] ?? gmdate('Y-m-d H:i:s');
            $this->update($mapped, $where);
            return 'update';
        }

        return $this->saveRecord($mapped);
    }

    /**
     * @deprecated Use getRecordById() / getCardDirectory() instead.
     */
    public function getActiveEmployeeData($id)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], [
                'e.*',
                'emailaddress'      => 'e.primary_work_email',
                'emp_status_id'     => 'e.employment_type_id',
                'reporting_manager' => 'e.reporting_manager_id',
                'bname'             => new Zend_Db_Expr("COALESCE(bu.name, dept.name, comp.name, '')"),
            ])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
            ->joinLeft(['comp' => 'main_company'], 'p.company_id = comp.id', [])
            ->joinLeft(['bu' => 'main_businessunit'], 'p.businessunit_id = bu.id', [])
            ->joinLeft(['dept' => 'main_department'], 'p.department_id = dept.id', [])
            ->where('e.isactive = 1')
            ->where('e.id = ?', (int)$id);

        return $db->fetchAll($select);
    }

    /**
     * @deprecated Use getProfileHeaderData() / getRecordById() instead.
     */
    public function getsingleEmployeeData($id)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], [
                'e.*',
                'emailaddress'      => 'e.primary_work_email',
                'emp_status_id'     => 'e.employment_type_id',
                'reporting_manager' => 'e.reporting_manager_id',
                'is_orghead'        => new Zend_Db_Expr('IF(e.reporting_manager_id IS NULL, 1, 0)'),
                'jobtitle_id'       => 'p.jobtitle_id',
                'position_id'       => 'e.current_position_id',
                'businessunit_id'   => 'p.businessunit_id',
                'department_id'     => 'p.department_id',
                'branch'            => new Zend_Db_Expr("COALESCE(bu.name, dept.name, comp.name, '')"),
                'branch_id'         => 'p.businessunit_id',
            ])
            ->joinLeft(['t' => 'main_title'], 'e.title_id = t.id', ['name' => 't.name', 'title_name' => 't.name'])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', ['position' => new Zend_Db_Expr('COALESCE(p.name, jt.name)')])
            ->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', ['jobtitle' => 'jt.name'])
            ->joinLeft(['comp' => 'main_company'], 'p.company_id = comp.id', [])
            ->joinLeft(['bu' => 'main_businessunit'], 'p.businessunit_id = bu.id', [])
            ->joinLeft(['dept' => 'main_department'], 'p.department_id = dept.id', [])
            ->joinLeft(['mgr' => $this->_name], 'e.reporting_manager_id = mgr.id', ['reporting_manager_name' => 'mgr.userfullname'])
            ->joinLeft(['u' => 'main_user'], 'e.id = u.employee_id', ['user_id' => 'u.id'])
            ->joinLeft(['ur' => 'map_user_role'], "u.id = ur.user_id AND ur.isactive IN ('Y', '1')", [])
            ->joinLeft(['r' => 'main_role'], 'ur.role_id = r.id', [
                'emprole' => new Zend_Db_Expr('MAX(r.id)'),
                'role'    => new Zend_Db_Expr("GROUP_CONCAT(DISTINCT r.name SEPARATOR ', ')"),
            ])
            ->where('e.id = ?', (int)$id)
            ->where('e.isactive != 5')
            ->group('e.id');

        $res = $db->fetchAll($select);
        return (!empty($res)) ? $res : 'norows';
    }

    /**
     * @deprecated Use getAllRecords() / getPairs() instead.
     */
    public function getEmplist()
    {
        return $this->getAllRecords();
    }

    /**
     * @deprecated Use getAllRecords() instead.
     */
    public function getEmplistexclude($id)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from($this->_name, ['id', 'userfullname'])
            ->where('id != ?', (int)$id)
            ->where('isactive != 5')
            ->order('userfullname ASC');

        return $db->fetchAll($select);
    }

    /**
     * @deprecated Infers org root from reporting_manager_id IS NULL (ADR-07).
     */
    public function getCurrentOrgHead()
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from($this->_name, ['id'])
            ->where('reporting_manager_id IS NULL')
            ->where('isactive = 1')
            ->limit(1);

        return $db->fetchAll($select);
    }

    /**
     * @deprecated Use getCardDirectory() instead.
     */
    public function getEmployees($managerid = '', $loginUserId = null, $limit = null, $offset = null, $search_val = null, $search_str = null, $role_id = null, $empids = '')
    {
        $allowedIds = null;
        if (!empty($empids)) {
            $allowedIds = is_array($empids) ? $empids : array_filter(array_map('intval', explode(',', (string)$empids)));
        }

        $res = $this->getCardDirectory(
            ($limit !== '' && $limit !== null) ? (int)$limit : null,
            (int)$offset,
            $search_val,
            $search_str,
            $role_id,
            $allowedIds,
            (!empty($managerid) ? (int)$managerid : null),
            null
        );

        return $res['rows'];
    }

    /**
     * @deprecated Use getGridData() instead.
     */
    public function getEmployeesData($sort, $by, $pageNo, $perPage, $searchQuery, $managerid = '', $loginUserId = null)
    {
        return $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);
    }

    /**
     * @deprecated Queries normalized main_employee + main_position instead of employees_summary.
     */
    public function getEmployeesUnderRM($empid, $bunit = '', $deptid = '', $eligibility = '')
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], [
                'e.*',
                'emailaddress'      => 'e.primary_work_email',
                'reporting_manager' => 'e.reporting_manager_id',
                'emp_status_id'     => 'e.employment_type_id',
                'user_id'           => 'u.id',
            ])
            ->joinLeft(['u' => 'main_user'], 'e.id = u.employee_id', [])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [
                'businessunit_id' => 'p.businessunit_id',
                'department_id'   => 'p.department_id',
            ])
            ->where('e.reporting_manager_id = ?', (int)$empid)
            ->where('e.isactive = 1');

        if (!empty($bunit)) {
            $select->where('p.businessunit_id = ?', (int)$bunit);
        }
        if (!empty($deptid)) {
            $select->where('p.department_id = ?', (int)$deptid);
        }
        if (!empty($eligibility)) {
            $ids = is_array($eligibility) ? $eligibility : array_filter(array_map('intval', explode(',', (string)$eligibility)));
            if (!empty($ids)) {
                $select->where('e.employment_type_id IN (?)', $ids);
            }
        }

        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getCountEmpReporting($manager_id = '')
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from($this->_name, ['cnt' => new Zend_Db_Expr('COUNT(id)')])
            ->where('isactive != 5')
            ->where('reporting_manager_id = ?', (int)$manager_id);

        return (int)$db->fetchOne($select);
    }

    /**
     * @deprecated
     */
    public function getEmployeesForOrgHead($userid = '')
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], [
                'id'         => 'e.id',
                'name'       => new Zend_Db_Expr("CONCAT(e.userfullname, IF(jt.name IS NULL, '', CONCAT(' , ', jt.name)))"),
                'bname'      => new Zend_Db_Expr("CONCAT(e.userfullname, IF(jt.name IS NULL, '', CONCAT(' , ', jt.name)))"),
                'profileimg' => 'e.profileimg',
            ])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
            ->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [])
            ->where('e.isactive = 1');

        if (!empty($userid)) {
            $select->where('e.id != ?', (int)$userid);
        }

        $select->order('e.userfullname ASC');
        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getMngmntEmployees()
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], ['id' => 'e.id', 'user_id' => 'u.id', 'userfullname' => 'e.userfullname', 'emailaddress' => 'e.primary_work_email'])
            ->joinInner(['u' => 'main_user'], 'e.id = u.employee_id', [])
            ->joinInner(['ur' => 'map_user_role'], "u.id = ur.user_id AND ur.isactive IN ('Y', '1')", [])
            ->joinInner(['r' => 'main_role'], "ur.role_id = r.id AND r.isactive = 'Y'", [])
            ->where('r.group_id = ?', MANAGEMENT_GROUP)
            ->where('e.isactive = 1')
            ->group('e.id');

        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getHrEmployees()
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], ['id' => 'e.id', 'user_id' => 'u.id', 'userfullname' => 'e.userfullname'])
            ->joinInner(['u' => 'main_user'], 'e.id = u.employee_id', [])
            ->joinInner(['ur' => 'map_user_role'], "u.id = ur.user_id AND ur.isactive IN ('Y', '1')", [])
            ->joinInner(['r' => 'main_role'], "ur.role_id = r.id AND r.isactive = 'Y'", [])
            ->where('r.group_id = ?', HR_GROUP)
            ->where('e.isactive = 1')
            ->group('e.id');

        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getEmployeesForServiceDesk($bunitid = '', $deptid = '')
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], ['userfullname' => 'e.userfullname', 'user_id' => 'u.id', 'emprole' => 'ur.role_id'])
            ->joinInner(['u' => 'main_user'], 'e.id = u.employee_id', [])
            ->joinInner(['ur' => 'map_user_role'], "u.id = ur.user_id AND ur.isactive IN ('Y', '1')", [])
            ->joinInner(['r' => 'main_role'], "ur.role_id = r.id AND r.isactive = 'Y'", [])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
            ->where('e.isactive = 1')
            ->where('r.group_id IN (2, 3, 4, 6)')
            ->group('u.id')
            ->order('e.userfullname ASC');

        if (!empty($bunitid) && $bunitid !== 'null') {
            $select->where('p.businessunit_id = ?', (int)$bunitid);
        }
        if (!empty($deptid) && $deptid !== 'null') {
            $select->where('p.department_id = ?', (int)$deptid);
        }

        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getApproverForServiceDesk($bunitid = '', $deptid = '', $empstring = '')
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], [
                'userfullname' => new Zend_Db_Expr("CASE WHEN jt.name IS NOT NULL AND jt.name != '' THEN CONCAT(e.userfullname, ' , ', jt.name) ELSE e.userfullname END"),
                'id'           => 'e.id',
                'emprole'      => 'ur.role_id',
            ])
            ->joinInner(['u' => 'main_user'], 'e.id = u.employee_id', [])
            ->joinInner(['ur' => 'map_user_role'], "u.id = ur.user_id AND ur.isactive IN ('Y', '1')", [])
            ->joinInner(['r' => 'main_role'], "ur.role_id = r.id AND r.isactive = 'Y'", [])
            ->joinInner(['priv' => 'main_privileges'], 'ur.role_id = priv.role AND priv.isactive = 1 AND priv.object = ' . (int)SERVICEDESK, [])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
            ->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [])
            ->where('e.isactive = 1')
            ->where('r.group_id = 1')
            ->group('e.id')
            ->order('e.userfullname ASC');

        if (!empty($empstring) && $empstring !== 'null') {
            $ids = array_filter(array_map('intval', explode(',', (string)$empstring)));
            if (!empty($ids)) {
                $select->where('u.id NOT IN (?)', $ids);
            }
        }

        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getEmployeeDetails($useridstring = '')
    {
        $emparr = [];
        if (!empty($useridstring) && $useridstring !== 'null') {
            $ids = array_filter(array_map('intval', explode(',', (string)$useridstring)));
            if (!empty($ids)) {
                $db = $this->getAdapter();
                $select = $db->select()
                    ->from(['e' => $this->_name], ['user_id' => 'u.id', 'userfullname' => 'e.userfullname'])
                    ->joinInner(['u' => 'main_user'], 'e.id = u.employee_id', [])
                    ->where('u.id IN (?)', $ids);
                foreach ($db->fetchAll($select) as $row) {
                    $emparr[$row['user_id']] = $row['userfullname'];
                }
            }
        }
        return $emparr;
    }

    /**
     * @deprecated
     */
    public function getIndividualEmpDetails($userid)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], ['userfullname' => 'e.userfullname', 'user_id' => 'u.id', 'emprole' => 'ur.role_id'])
            ->joinInner(['u' => 'main_user'], 'e.id = u.employee_id', [])
            ->joinLeft(['ur' => 'map_user_role'], "u.id = ur.user_id AND ur.isactive IN ('Y', '1')", [])
            ->where('u.id = ?', (int)$userid)
            ->limit(1);

        return $db->fetchRow($select);
    }

    /**
     * @deprecated Use getProfileHeaderData() instead.
     */
    public function getEmp_from_summary($userid)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], [
                'e.*',
                'emailaddress'  => 'e.primary_work_email',
                'employeeId'    => 'e.code',
                'user_id'       => 'u.id',
                'prefix_name'   => 't.name',
                'jobtitle_name' => 'jt.name',
                'position_name' => new Zend_Db_Expr('COALESCE(p.name, jt.name)'),
                'emprole_name'  => new Zend_Db_Expr("GROUP_CONCAT(DISTINCT r.name SEPARATOR ', ')"),
            ])
            ->joinLeft(['u' => 'main_user'], 'e.id = u.employee_id', [])
            ->joinLeft(['ur' => 'map_user_role'], "u.id = ur.user_id AND ur.isactive IN ('Y', '1')", [])
            ->joinLeft(['r' => 'main_role'], 'ur.role_id = r.id', [])
            ->joinLeft(['t' => 'main_title'], 'e.title_id = t.id', [])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
            ->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [])
            ->where('u.id = ? OR e.id = ?', (int)$userid, (int)$userid)
            ->group('e.id')
            ->limit(1);

        return $db->fetchRow($select);
    }

    /**
     * @deprecated
     */
    public function getAutoReportEmp($search_str)
    {
        $db = $this->getAdapter();
        $term = '%' . trim((string)$search_str) . '%';
        $select = $db->select()
            ->from(['e' => $this->_name], [
                'id'         => 'e.id',
                'profileimg' => 'e.profileimg',
                'emp_name'   => new Zend_Db_Expr("CONCAT(e.userfullname, IF(jt.name IS NULL, '', CONCAT(' , ', jt.name)))"),
            ])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
            ->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [])
            ->where('e.isactive = 1')
            ->where('(e.userfullname LIKE ? OR e.primary_work_email LIKE ? OR jt.name LIKE ?)', $term)
            ->order('e.userfullname ASC')
            ->limit(10);

        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getAutoReportEmployee($params)
    {
        $auth = Zend_Auth::getInstance();
        $loginUserId = $auth->hasIdentity() ? (int)$auth->getStorage()->read()->id : 0;
        $db = $this->getAdapter();
        $term = '%' . trim((string)($params['term'] ?? '')) . '%';

        $empIdRow = $this->getempidformuserid($loginUserId);
        $mgrEmpId = !empty($empIdRow['empid']) ? (int)$empIdRow['empid'] : $loginUserId;

        $select = $db->select()
            ->from(['e' => $this->_name], [
                'user_id'      => 'u.id',
                'emailaddress' => 'e.primary_work_email',
                'userfullname' => 'e.userfullname',
                'profileimg'   => 'e.profileimg',
                'employeeId'   => 'e.code',
            ])
            ->joinLeft(['u' => 'main_user'], 'e.id = u.employee_id', [])
            ->where('e.reporting_manager_id = ?', $mgrEmpId)
            ->where('(e.userfullname LIKE ? OR e.primary_work_email LIKE ? OR e.code LIKE ?)', $term)
            ->order('e.userfullname ASC')
            ->limit(10);

        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getdata_emp_report($param_arr, $per_page, $page_no, $sort_name, $sort_type)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['e' => $this->_name], [
                'e.*',
                'emailaddress'      => 'e.primary_work_email',
                'employeeId'        => 'e.code',
                'emp_status_id'     => 'e.employment_type_id',
                'emp_status_name'   => 'et.name',
                'reporting_manager' => 'mgr.userfullname',
                'position'          => new Zend_Db_Expr('COALESCE(p.name, jt.name)'),
                'position_name'     => new Zend_Db_Expr('COALESCE(p.name, jt.name)'),
                'jobtitle'          => 'jt.name',
                'jobtitle_name'     => 'jt.name',
                'businessunit_name' => 'bu.name',
                'department_name'   => 'dept.name',
                'employemnt_status' => 'et.name',
                'user_id'           => 'u.id',
                'role'              => new Zend_Db_Expr("GROUP_CONCAT(DISTINCT r.name SEPARATOR ', ')"),
                'emprole_name'      => new Zend_Db_Expr("GROUP_CONCAT(DISTINCT r.name SEPARATOR ', ')"),
                'astatus'           => new Zend_Db_Expr("CASE WHEN e.isactive = 1 THEN 'Active' ELSE 'Inactive' END"),
            ])
            ->joinLeft(['et' => 'main_employment_type'], 'e.employment_type_id = et.id', [])
            ->joinLeft(['p' => 'main_position'], 'e.current_position_id = p.id', [])
            ->joinLeft(['jt' => 'main_jobtitle'], 'p.jobtitle_id = jt.id', [])
            ->joinLeft(['bu' => 'main_businessunit'], 'p.businessunit_id = bu.id', [])
            ->joinLeft(['dept' => 'main_department'], 'p.department_id = dept.id', [])
            ->joinLeft(['mgr' => $this->_name], 'e.reporting_manager_id = mgr.id', [])
            ->joinLeft(['u' => 'main_user'], 'e.id = u.employee_id', [])
            ->joinLeft(['ur' => 'map_user_role'], "u.id = ur.user_id AND ur.isactive IN ('Y', '1')", [])
            ->joinLeft(['r' => 'main_role'], 'ur.role_id = r.id', [])
            ->where('e.isactive != 5')
            ->group('e.id');

        foreach ($param_arr as $key => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            if ($key === 'date_of_joining') {
                $select->where('e.date_of_joining = ?', sapp_Global::change_date($value, 'database'));
            } elseif ($key === 'jobtitle_id') {
                $select->where('p.jobtitle_id = ?', (int)$value);
            } elseif ($key === 'position_id') {
                $select->where('e.current_position_id = ?', (int)$value);
            } elseif ($key === 'emp_status_id') {
                $select->where('e.employment_type_id = ?', (int)$value);
            } elseif ($key === 'reporting_manager') {
                $select->where('e.reporting_manager_id = ?', (int)$value);
            } elseif ($key === 'userfullname') {
                $select->where('e.id = ?', (int)$value);
            } elseif ($key === 'modeofentry') {
                $select->where('e.modeofentry = ?', $value);
            } elseif ($key === 'emprole') {
                $select->where('r.id = ?', (int)$value);
            }
        }

        $countSelect = clone $select;
        $count = count($db->fetchAll($countSelect));
        $pageCnt = ($per_page > 0) ? (int)ceil($count / $per_page) : 1;

        $sortDir = (strtoupper((string)$sort_type) === 'DESC') ? 'DESC' : 'ASC';
        $allowedSort = ['userfullname', 'code', 'date_of_joining', 'isactive'];
        $orderCol = in_array($sort_name, $allowedSort, true) ? ('e.' . $sort_name) : 'e.userfullname';

        $select->order("$orderCol $sortDir")->limitPage((int)$page_no, (int)$per_page);
        $rows = $db->fetchAll($select);

        return ['rows' => $rows, 'page_cnt' => $pageCnt, 'count_emp' => $count];
    }

    /**
     * @deprecated
     */
    public function emprolesgrouppopup($group_id, $role_id, $page_no, $sort_name, $sort_type, $per_page)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ur' => 'map_user_role'], [])
            ->joinInner(['r' => 'main_role'], 'ur.role_id = r.id', ['rolename_p' => 'r.name', 'emprole_name' => 'r.name'])
            ->joinInner(['u' => 'main_user'], 'ur.user_id = u.id', ['user_id' => 'u.id'])
            ->joinLeft(['e' => $this->_name], 'u.employee_id = e.id', [
                'userfullname' => new Zend_Db_Expr("COALESCE(e.userfullname, u.username)"),
                'employeeId'   => new Zend_Db_Expr("COALESCE(e.code, u.code)"),
                'emailaddress' => new Zend_Db_Expr("COALESCE(e.primary_work_email, u.emailaddress)"),
            ])
            ->where("ur.isactive IN ('Y', '1')")
            ->where('r.group_id = ?', (int)$group_id);

        if (!empty($role_id)) {
            $ids = array_filter(array_map('intval', explode(',', (string)$role_id)));
            if (!empty($ids)) {
                $select->where('r.id IN (?)', $ids);
            }
        }

        $count = count($db->fetchAll($select));
        $pageCnt = ($per_page > 0) ? (int)ceil($count / $per_page) : 1;
        $select->limitPage((int)$page_no, (int)$per_page);

        return ['rows' => $db->fetchAll($select), 'page_cnt' => $pageCnt];
    }

    /**
     * @deprecated
     */
    public function checkemployeeidexist($employeeId, $where_condition = '')
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from($this->_name, ['emp_count' => new Zend_Db_Expr('COUNT(id)')])
            ->where('code = ?', trim((string)$employeeId))
            ->where('isactive != 5');

        if (!empty($where_condition)) {
            $cleanWhere = ltrim(trim((string)$where_condition));
            if (stripos($cleanWhere, 'and ') === 0) {
                $cleanWhere = substr($cleanWhere, 4);
            }
            if ($cleanWhere !== '') {
                $select->where($cleanWhere);
            }
        }

        return (int)$db->fetchOne($select);
    }

    /**
     * @deprecated
     */
    public function changeRM($oldRM, $newRM, $status, $ishead)
    {
        $auth = Zend_Auth::getInstance();
        $loginUserId = $auth->hasIdentity() ? (int)$auth->getStorage()->read()->id : 0;
        $db = $this->getAdapter();
        $startedTx = false;
        if (!$db->getConnection()->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        try {
            $oldRMData = $this->getRecordById((int)$oldRM);
            $newActive = ($status === 'active') ? 1 : 0;

            $this->update([
                'isactive'     => $newActive,
                'modifiedby'   => $loginUserId,
                'modifieddate' => gmdate('Y-m-d H:i:s'),
            ], ['id = ?' => (int)$oldRM]);

            $db->update('main_user', [
                'isactive'     => $newActive,
                'emptemplock'  => ($newActive === 1) ? 0 : 1,
                'modifiedby'   => $loginUserId,
                'modifieddate' => gmdate('Y-m-d H:i:s'),
            ], ['empid = ?' => (int)$oldRM]);

            if ($status === 'inactive' && !empty($newRM)) {
                $this->update([
                    'reporting_manager_id' => (int)$newRM,
                    'modifiedby'           => $loginUserId,
                    'modifieddate'         => gmdate('Y-m-d H:i:s'),
                ], ['reporting_manager_id = ?' => (int)$oldRM, 'isactive = ?' => 1, 'id != ?' => (int)$newRM]);

                $parentMgr = $oldRMData ? $oldRMData['reporting_manager_id'] : null;
                $this->update([
                    'reporting_manager_id' => $parentMgr,
                    'modifiedby'           => $loginUserId,
                    'modifieddate'         => gmdate('Y-m-d H:i:s'),
                ], ['id = ?' => (int)$newRM]);
            }

            if ($startedTx) {
                $db->commit();
            }
            return 'success';
        } catch (\Throwable $e) {
            if ($startedTx && $db->getConnection()->inTransaction()) {
                $db->rollBack();
            }
            error_log('Employee changeRM Error: ' . $e->getMessage());
            return 'failed';
        }
    }

    /**
     * @deprecated Use Default_Model_Users::getEmpFromUser() instead.
     */
    public function getempidformuserid($id)
    {
        $db = $this->getAdapter();
        $select = $db->select()->from('main_user', ['empid'])->where('id = ?', (int)$id);
        $row = $db->fetchRow($select);
        return $row ?: [];
    }

    /**
     * @deprecated
     */
    public function getUserRole()
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['r' => ROLE_ARRAY['tablename']], ['roles' => new Zend_Db_Expr('GROUP_CONCAT(r.' . ROLE_ARRAY['colid'] . ')')])
            ->joinInner(['g' => GROUP_ARRAY['tablename']], 'r.' . ROLE_ARRAY['colgroupid'] . ' = g.' . GROUP_ARRAY['colid'], [])
            ->where('r.' . ROLE_ARRAY['colisactive'] . " = 'Y'")
            ->where('g.id IN (?)', [MANAGER_GROUP, HR_GROUP, EMPLOYEE_GROUP, SYSTEMADMIN_GROUP, MANAGEMENT_GROUP]);

        return $db->fetchAll($select);
    }

    /**
     * @deprecated Legacy record access helper preserved for AccessControl compatibility.
     */
    public function userAccess($loginid)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['ra' => 'main_emprecordaccess'], [
                'ra.*',
                'ax' => new Zend_Db_Expr("CASE WHEN ra.accesslevel='ALL' THEN 1 WHEN ra.accesslevel='GROUP' THEN 2 WHEN ra.accesslevel='CHAIN' THEN 3 WHEN ra.accesslevel='LINE' THEN 4 WHEN ra.accesslevel='INDIVIDUAL' THEN 5 ELSE 6 END"),
            ])
            ->joinLeft(['rd' => 'main_emprecordacessdetail'], 'ra.emprecordaccess_id = rd.emprecordaccess_id', ['rd.*'])
            ->joinLeft(['mu' => 'main_user'], 'ra.user_id = mu.id', ['loginempid' => 'mu.employee_id'])
            ->where('ra.user_id = ?', (int)$loginid)
            ->where("(rd.isactive = 'Y' OR ra.isactive = 'Y')")
            ->order(['ax ASC', 'ra.readwrite DESC']);

        $res = $db->fetchAll($select);
        return !empty($res) ? $res : 'norows';
    }

    /**
     * @deprecated Use getDirectReportIdsByEmployee() / CTE on main_employee instead.
     */
    public function getempchain($empid)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from($this->_name, ['employee_id' => 'id'])
            ->where('reporting_manager_id = ?', (int)$empid)
            ->where('isactive = 1');
        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getempgroup($userid)
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from(['a' => 'main_emp_assignment'], ['employee_id' => 'a.employee_id'])
            ->where('a.employee_id = ?', (int)$userid)
            ->where('a.isactive = 1');
        return $db->fetchAll($select);
    }

    /**
     * @deprecated
     */
    public function getempwithoutchain($empid, $type)
    {
        $db = $this->getAdapter();
        $select = $db->select()->from($this->_name, ['employee_id' => 'id'])->where('isactive = 1');
        if ($type === 'SELF' || $type === 'INDIVIDUAL') {
            $select->where('id = ?', (int)$empid);
        } elseif ($type === 'LINE') {
            $select->where('reporting_manager_id = ?', (int)$empid);
        }
        return $db->fetchAll($select);
    }

    /**
     * @deprecated Legacy payload translator for SaveorUpdateEmployeeData().
     */
    private function _translateLegacyEmployeePayload(array $data)
    {
        $map = [
            'emailaddress'      => 'primary_work_email',
            'emp_status_id'     => 'employment_type_id',
            'reporting_manager' => 'reporting_manager_id',
        ];
        foreach ($map as $legacyKey => $newKey) {
            if (array_key_exists($legacyKey, $data) && !array_key_exists($newKey, $data)) {
                $data[$newKey] = $data[$legacyKey];
            }
            unset($data[$legacyKey]);
        }

        $validColumns = [
            'code',
            'title_id',
            'firstname',
            'middlename',
            'lastname',
            'userfullname',
            'primary_work_email',
            'profileimg',
            'employment_type_id',
            'current_position_id',
            'reporting_manager_id',
            'backgroundchk_status',
            'date_of_joining',
            'date_of_leaving',
            'modeofentry',
            'candidatereferredby',
            'years_exp',
            'description',
            'isactive',
            'createdby',
            'modifiedby',
            'createddate',
            'modifieddate',
        ];

        return array_intersect_key($data, array_flip($validColumns));
    }
}
