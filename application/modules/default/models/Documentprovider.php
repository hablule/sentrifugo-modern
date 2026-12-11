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
 * Document Provider Model
 *
 * Manages issuing authorities, government agencies, and organizational document providers.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Documentprovider extends Zend_Db_Table_Abstract
{
    /** @var string Table name */
    protected $_name = 'main_document_provider';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted Document Provider records.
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

        $allowedSearchCols = ['code', 'name', 'authority_level', 'description'];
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
     * Returns active [id => name] city pairs for a given state.
     *
     * @param int $stateId
     * @return array
     */
    public function getCityPairsByState($stateId)
    {
        if (empty($stateId)) {
            return [];
        }

        $db = $this->getAdapter();
        $select = $db->select()
            ->from('main_city', ['id', 'name'])
            ->where('state_id = ?', (int)$stateId)
            ->where('isactive = 1')
            ->order('name ASC');

        return $db->fetchPairs($select);
    }

    /**
     * Returns active [id => name] country pairs.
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
        $allowedSearchCols = ['code', 'name', 'authority_level', 'country_name', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedSearchCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= ' dp.isactive = ' . $dbVal . ' AND ';
                    } elseif ($key === 'country_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " c.name LIKE $quoted AND ";
                    } elseif ($key === 'authority_level') {
                        $quoted = $db->quote($val);
                        $searchQuery .= " dp.authority_level = $quoted AND ";
                    } else {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " dp.$key LIKE $quoted AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableHeaders = [
            'action'          => 'Action',
            'code'            => 'Provider Code',
            'name'            => 'Provider Name',
            'authority_level' => 'Authority Level',
            'country_name'    => 'Country',
            'status_text'     => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'documentprovider',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Document Providers',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'authority_level' => [
                    'type'        => 'select',
                    'filter_data' => [
                        ''              => 'All',
                        'INTERNATIONAL' => 'International',
                        'NATIONAL'      => 'National',
                        'STATE'         => 'State / Provincial',
                        'MUNICIPAL'     => 'Municipal',
                        'ORGANIZATION'  => 'Organization'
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
            'code'            => 'dp.code',
            'name'            => 'dp.name',
            'authority_level' => 'dp.authority_level',
            'country_name'    => 'c.name',
            'status_text'     => 'dp.isactive'
        ];
        $orderByCol = $allowedSortCols[$by] ?? 'dp.name';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['dp' => $this->_name], [
                'id'              => 'dp.id',
                'code'            => 'dp.code',
                'name'            => 'dp.name',
                'authority_level' => 'dp.authority_level',
                'status_text'     => new Zend_Db_Expr("CASE WHEN dp.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinLeft(['c' => 'main_country'], 'dp.country_id = c.id', [
                'country_name' => new Zend_Db_Expr("COALESCE(c.name, '-')")
            ])
            ->where('dp.isactive != 5');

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
     * SSOT IV.6: Returns [id => name] Document Providers filtered by Country.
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
     * Fetches a single non-deleted Document Provider by ID.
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
     * Returns active [id => name] state pairs for a given country.
     *
     * @param int $countryId
     * @return array
     */
    public function getStatePairsByCountry($countryId)
    {
        if (empty($countryId)) {
            return [];
        }

        $db = $this->getAdapter();
        $select = $db->select()
            ->from('main_state', ['id', 'name'])
            ->where('country_id = ?', (int)$countryId)
            ->where('isactive = 1')
            ->order('name ASC');

        return $db->fetchPairs($select);
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates a Document Provider record.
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
     * Soft-deletes a Document Provider after verifying no active Employee Documents depend on it.
     *
     * @param int $id
     * @return int
     * @throws Exception If referenced by active records in main_emp_document
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Document Provider. It is currently linked to one or more active Employee Documents.');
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
     * Toggles active/inactive status for a Document Provider.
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
     * Verifies if this Document Provider is referenced by any non-deleted Employee Document.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from('main_emp_document', 'id')
                ->where('document_provider_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);

            if ((bool)$db->fetchOne($select)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Documentprovider Dependency Check: ' . $e->getMessage());
        }

        return false;
    }
}
