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
 * Armed Force Model
 *
 * National military establishment, root of the military taxonomy and jurisdiction
 * anchor linked to `main_country`. Enforces country-scoped uniqueness and
 * "Retired, never deleted" policy.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Armedforce extends Zend_Db_Table_Abstract
{
    /** @var string Table name (SSOT II.1 Singular Naming) */
    protected $_name = 'main_armed_force';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all armed force records.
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
        $select = $this->select();
        if ($activeStatus !== null) {
            $select->where('isactive = ?', (int)$activeStatus);
        }
        if (!empty($search_val) && !empty($search_str)) {
            $allowedCols = ['code', 'name', 'description'];
            if (in_array($search_val, $allowedCols, true)) {
                $select->where("$search_val LIKE ?", '%' . $search_str . '%');
            }
        }
        $select->order('name ASC');
        if ($limit !== null) {
            $select->limit((int)$limit, (int)$offset);
        }
        return $this->fetchAll($select)->toArray();
    }

    /**
     * Builds the DataGrid configuration and query for Armed Forces.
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

        if ($searchData != '' && $searchData != 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                $adapter     = $this->getAdapter();
                $allowedCols = ['code', 'name'];
                foreach ($searchValues as $key => $val) {
                    if ($key == 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= " af.isactive = " . $dbVal . " AND ";
                    } elseif ($key == 'country_name' && !empty($val)) {
                        $searchQuery .= " af.country_id = " . (int)$val . " AND ";
                    } elseif (in_array($key, $allowedCols, true)) {
                        $searchQuery .= $adapter->quoteInto(" af.$key LIKE ?", '%' . $val . '%') . " AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, " AND ");
            }
        }

        $tableHeaders = [
            'action'         => 'Action',
            'code'           => 'Establishment Code',
            'name'           => 'Armed Force Name',
            'country_name'   => 'Jurisdiction (Country)',
            'effective_from' => 'Founded',
            'effective_to'   => 'Retired Date',
            'status_text'    => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        $countryModel = new Default_Model_Country();

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'armedforce',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Armed Forces',
            'call'           => $call,
            'dashboardcall'  => $dashboardcall,
            'search_filters' => [
                'country_name' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All'] + $countryModel->getPairs(false)
                ],
                'status_text' => [
                    'type'        => 'select',
                    'filter_data' => ['' => 'All', 'Active' => 'Active', 'Inactive' => 'Inactive']
                ]
            ]
        ];
    }

    /**
     * Constructs the Zend_Db_Select query for the Armed Force DataGrid.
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
            $by = 'af.isactive';
        } elseif ($by == 'country_name') {
            $by = 'c.name';
        } elseif ($by == 'effective_from') {
            $by = 'af.effective_from';
        } elseif ($by == 'effective_to') {
            $by = 'af.effective_to';
        }

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['af' => $this->_name], [
                'id'             => 'af.id',
                'code'           => 'af.code',
                'name'           => 'af.name',
                'effective_from' => new Zend_Db_Expr("DATE_FORMAT(af.effective_from, '%Y-%m-%d')"),
                'effective_to'   => new Zend_Db_Expr("COALESCE(DATE_FORMAT(af.effective_to, '%Y-%m-%d'), '-')"),
                'status_text'    => new Zend_Db_Expr("CASE WHEN af.isactive = 1 THEN 'Active' ELSE 'Retired' END")
            ])
            ->joinInner(['c' => 'main_country'], 'af.country_id = c.id', [
                'country_name' => 'c.name'
            ]);

        if (!empty($searchQuery)) {
            $select->where($searchQuery);
        }

        $select->order("$by $sort")->limitPage((int)$pageNo, (int)$perPage);
        return $select;
    }

    /**
     * Returns an associative [id => name] pair array for dropdowns.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()->from($this->_name, ['id', 'name'])->order('name ASC');
        if ($activeOnly) {
            $select->where('isactive = 1');
        }
        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Returns an associative [id => name] pair array filtered by Country (SSOT IV.6).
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
            ->order('name ASC');
        if ($activeOnly) {
            $select->where('isactive = 1');
        }
        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Retrieves a single armed force record by ID.
     *
     * @param int $id
     * @return array|null
     */
    public function getRecordById($id)
    {
        $select = $this->select()->where('id = ?', (int)$id);
        $row = $this->fetchRow($select);
        return ($row) ? $row->toArray() : null;
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Inserts or updates an armed force record with audit metadata.
     *
     * @param array    $data
     * @param int|null $id
     * @return int|string
     * @throws Exception
     */
    public function saveRecord(array $data, $id = null)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;

        $effFrom = $data['effective_from'];
        $effTo   = !empty($data['effective_to']) ? $data['effective_to'] : null;

        if ($effTo !== null && $effTo < $effFrom) {
            throw new Exception('Effective To date cannot be earlier than Effective From date.');
        }

        if (!empty($id)) {
            $data['modifiedby']   = $userId;
            $data['modifieddate'] = gmdate('Y-m-d H:i:s');
            $this->update($data, ['id = ?' => (int)$id]);
            return 'update';
        }

        $data['createdby']   = $userId;
        $data['createddate'] = gmdate('Y-m-d H:i:s');
        $this->insert($data);
        return $this->getAdapter()->lastInsertId($this->_name);
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Enforces the "Retired, never deleted" policy.
     * Rejects physical or soft deletion; directs users to retire/deactivate.
     *
     * @param int $id
     * @return void
     * @throws Exception
     */
    public function deleteRecord($id)
    {
        throw new Exception('Armed Force establishments cannot be deleted under national compliance policy. Please retire or deactivate the establishment instead.');
    }

    /**
     * Toggles active/retired status and manages effective_to date.
     *
     * @param int $id
     * @param int $status
     * @return int
     */
    public function toggleStatus($id, $status)
    {
        $userId = Zend_Auth::getInstance()->getStorage()->read()->id ?? 0;
        $now    = gmdate('Y-m-d');
        $data   = [
            'isactive'     => (int)$status,
            'modifiedby'   => $userId,
            'modifieddate' => gmdate('Y-m-d H:i:s')
        ];

        if ((int)$status === 0) {
            $row = $this->getRecordById((int)$id);
            if ($row && empty($row['effective_to'])) {
                $data['effective_to'] = $now;
            }
        } else {
            $data['effective_to'] = null;
        }

        return $this->update($data, ['id = ?' => (int)$id]);
    }

    /* =================================================================================
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Checks composite uniqueness within country jurisdiction: UNIQUE(country_id, field).
     *
     * @param string   $field
     * @param string   $value
     * @param int      $countryId
     * @param int|null $excludeId
     * @return bool
     */
    public function checkCompositeDuplicate($field, $value, $countryId, $excludeId = null)
    {
        $select = $this->select()
            ->from($this->_name, ['id'])
            ->where("$field = ?", trim($value))
            ->where('country_id = ?', (int)$countryId);

        if ($excludeId) {
            $select->where('id != ?', (int)$excludeId);
        }

        return (bool)$this->getAdapter()->fetchOne($select);
    }

    /**
     * Checks whether an establishment has dependent branches, service types, or discharge types.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $b = $db->fetchOne($db->select()->from('main_military_branch', 'id')->where('armed_force_id = ?', (int)$id)->limit(1));
            if ($b) return true;

            $st = $db->fetchOne($db->select()->from('main_military_service_type', 'id')->where('armed_force_id = ?', (int)$id)->limit(1));
            if ($st) return true;

            $dt = $db->fetchOne($db->select()->from('main_military_discharge_type', 'id')->where('armed_force_id = ?', (int)$id)->limit(1));
            if ($dt) return true;
        } catch (\Throwable $e) {
            error_log('Armedforce Dependency Check Error: ' . $e->getMessage());
        }
        return false;
    }
}
