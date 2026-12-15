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
 * Bank Model
 *
 * Manages financial institutions, ISO 9362 SWIFT/BIC codes, and domestic clearing codes.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Bank extends Zend_Db_Table_Abstract
{
    /** @var string Table name */
    protected $_name = 'main_bank';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted Bank records.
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

        $allowedSearchCols = ['code', 'name', 'swift_code', 'routing_number', 'description'];
        if (!empty($search_val) && !empty($search_str) && in_array($search_val, $allowedSearchCols, true)) {
            $select->where("$search_val LIKE ?", '%' . $search_str . '%');
        }

        $select->order('name ASC');

        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Returns active [id => name] country pairs for dropdown population.
     *
     * @return array
     */
    public function getCountryPairs()
    {
        $db = $this->getAdapter();
        $select = $db->select()
            ->from('main_country', ['id', 'name'])
            ->where('isactive = 1')
            ->order('name ASC');

        return $db->fetchPairs($select);
    }

    /**
     * Builds the configuration array for the Sentrifugo DataGrid.
     *
     * @param string      $sort
     * @param string      $by
     * @param int         $perPage
     * @param int         $pageNo
     * @param string      $searchData
     * @param string|null $call
     * @param string|null $dashboardcall
     * @return array
     */
    public function getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall)
    {
        $searchQuery = '';
        $searchArray = [];
        $db = $this->getAdapter();
        $allowedSearchCols = ['code', 'name', 'swift_code', 'routing_number', 'country_name', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedSearchCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= ' b.isactive = ' . $dbVal . ' AND ';
                    } elseif ($key === 'country_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " c.name LIKE $quoted AND ";
                    } else {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " b.$key LIKE $quoted AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableHeaders = [
            'action'         => 'Action',
            'code'           => 'Bank Code',
            'name'           => 'Bank Name',
            'swift_code'     => 'SWIFT / BIC',
            'routing_number' => 'Routing No.',
            'country_name'   => 'Country',
            'status_text'    => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'bank',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Banks',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Builds the Zend_Db_Select query for the DataGrid.
     *
     * @param string $sort
     * @param string $by
     * @param int    $pageNo
     * @param int    $perPage
     * @param string $searchQuery
     * @return Zend_Db_Select
     */
    public function getGridData($sort, $by, $pageNo, $perPage, $searchQuery = '')
    {
        $sortDir = (strtoupper((string)$sort) === 'DESC') ? 'DESC' : 'ASC';
        $allowedSortCols = [
            'code'           => 'b.code',
            'name'           => 'b.name',
            'swift_code'     => 'b.swift_code',
            'routing_number' => 'b.routing_number',
            'country_name'   => 'c.name',
            'status_text'    => 'b.isactive'
        ];
        $orderByCol = $allowedSortCols[$by] ?? 'b.name';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['b' => $this->_name], [
                'id'             => 'b.id',
                'code'           => 'b.code',
                'name'           => 'b.name',
                'swift_code'     => new Zend_Db_Expr("COALESCE(b.swift_code, '-')"),
                'routing_number' => new Zend_Db_Expr("COALESCE(b.routing_number, '-')"),
                'status_text'    => new Zend_Db_Expr("CASE WHEN b.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinLeft(['c' => 'main_country'], 'b.country_id = c.id', [
                'country_name' => new Zend_Db_Expr("COALESCE(c.name, '-')")
            ])
            ->where('b.isactive != 5');

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$orderByCol $sortDir")->limitPage((int)$pageNo, (int)$perPage);

        return $select;
    }

    /**
     * Returns an associative array [id => name] for dropdown population.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'name'])
            ->where('isactive != 5')
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * SSOT IV.6: Returns [id => name] Banks filtered by Country.
     *
     * @param int  $countryId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByCountry($countryId, $activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'name'])
            ->where('country_id = ?', (int)$countryId)
            ->where('isactive != 5')
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted Bank record by ID.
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

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates a Bank record.
     *
     * @param array    $data
     * @param int|null $id
     * @return int
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        if (!empty($id)) {
            $data['modifiedby']   = (int)$userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int)$id]);
            return (int)$id;
        }

        $data['createdby']   = (int)$userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return (int)$this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a Bank after verifying no active Card Providers or Employee Bank Accounts depend on it.
     *
     * @param int $id
     * @return int
     * @throws Exception If referenced by active Card Providers or Employee Bank Accounts
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Bank. It is currently linked to one or more active Card Providers or Employee Bank Accounts.');
        }

        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $data = [
            'isactive'     => 5,
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /**
     * Toggles active/inactive status for a Bank.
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
            'modifiedby'   => (int)$userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Checks whether a given field value already exists on an active/inactive record.
     *
     * @param string   $field
     * @param string   $value
     * @param int|null $excludeId
     * @return Zend_Db_Table_Row_Abstract|null
     */
    public function checkDuplicate($field, $value, $excludeId = null)
    {
        $allowedFields = ['code', 'name'];
        if (!in_array($field, $allowedFields, true)) {
            return null;
        }

        $select = $this->select()
            ->where("$field = ?", trim((string)$value))
            ->where('isactive != 5');

        if ($excludeId) {
            $select->where('id != ?', (int)$excludeId);
        }

        return $this->fetchRow($select);
    }

    /**
     * Verifies if this Bank is referenced by any non-deleted Card Provider or Employee Bank Account.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $cpSelect = $db->select()
                ->from('main_card_provider', 'id')
                ->where('bank_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);

            if ((bool)$db->fetchOne($cpSelect)) {
                return true;
            }

            $empAcctSelect = $db->select()
                ->from('main_emp_bank_account', 'id')
                ->where('bank_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);

            if ((bool)$db->fetchOne($empAcctSelect)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Bank Dependency Check: ' . $e->getMessage());
        }

        return false;
    }
}
