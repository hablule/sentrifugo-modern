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
 * Payment Card Model
 *
 * Manages payment card products combining card types and card providers.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Paymentcard extends Zend_Db_Table_Abstract
{
    /** @var string Table name */
    protected $_name = 'main_payment_card';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all non-deleted Payment Card records.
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

        $allowedSearchCols = ['code', 'name', 'description'];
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
        $allowedSearchCols = ['code', 'name', 'card_type_name', 'provider_name', 'status_text'];

        if ($searchData !== '' && $searchData !== 'undefined') {
            $searchValues = json_decode($searchData, true);
            if (is_array($searchValues)) {
                foreach ($searchValues as $key => $val) {
                    if (!in_array($key, $allowedSearchCols, true)) {
                        continue;
                    }
                    if ($key === 'status_text') {
                        $dbVal = ($val === 'Active') ? 1 : 0;
                        $searchQuery .= ' pc.isactive = ' . $dbVal . ' AND ';
                    } elseif ($key === 'card_type_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " pct.name LIKE $quoted AND ";
                    } elseif ($key === 'provider_name') {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " cp.name LIKE $quoted AND ";
                    } else {
                        $quoted = $db->quote('%' . $val . '%');
                        $searchQuery .= " pc.$key LIKE $quoted AND ";
                    }
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery, ' AND ');
            }
        }

        $tableHeaders = [
            'action'         => 'Action',
            'code'           => 'Card Code',
            'name'           => 'Card Product Name',
            'card_type_name' => 'Card Type',
            'provider_name'  => 'Card Provider',
            'status_text'    => 'Status'
        ];

        $tableContent = $this->getGridData($sort, $by, $pageNo, $perPage, $searchQuery);

        return [
            'sort'           => $sort,
            'by'             => $by,
            'pageNo'         => $pageNo,
            'perPage'        => $perPage,
            'tablecontent'   => $tableContent,
            'objectname'     => 'paymentcard',
            'tableheader'    => $tableHeaders,
            'extra'          => [],
            'jsGridFnName'   => 'getAjaxgridData',
            'jsFillFnName'   => '',
            'searchArray'    => $searchArray,
            'menuName'       => 'Payment Cards',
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
            'code'           => 'pc.code',
            'name'           => 'pc.name',
            'card_type_name' => 'pct.name',
            'provider_name'  => 'cp.name',
            'status_text'    => 'pc.isactive'
        ];
        $orderByCol = $allowedSortCols[$by] ?? 'pc.name';

        $select = $this->select()
            ->setIntegrityCheck(false)
            ->from(['pc' => $this->_name], [
                'id'          => 'pc.id',
                'code'        => 'pc.code',
                'name'        => 'pc.name',
                'status_text' => new Zend_Db_Expr("CASE WHEN pc.isactive = 1 THEN 'Active' ELSE 'Inactive' END")
            ])
            ->joinInner(['pct' => 'main_payment_card_type'], 'pc.payment_card_type_id = pct.id', ['card_type_name' => 'pct.name'])
            ->joinInner(['cp' => 'main_card_provider'], 'pc.card_provider_id = cp.id', ['provider_name' => 'cp.name'])
            ->where('pc.isactive != 5');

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
     * SSOT IV.6: Returns [id => name] Payment Cards filtered by Card Provider.
     *
     * @param int  $cardproviderId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByCardprovider($cardproviderId, $activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'name'])
            ->where('card_provider_id = ?', (int)$cardproviderId)
            ->where('isactive != 5')
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * SSOT IV.6: Returns [id => name] Payment Cards filtered by Payment Card Type.
     *
     * @param int  $paymentcardtypeId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByPaymentcardtype($paymentcardtypeId, $activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'name'])
            ->where('payment_card_type_id = ?', (int)$paymentcardtypeId)
            ->where('isactive != 5')
            ->order('name ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted Payment Card by ID.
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
     * Inserts or updates a Payment Card record.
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
     * Soft-deletes a Payment Card after verifying no active Employee Payment Cards depend on it.
     *
     * @param int $id
     * @return int
     * @throws Exception If referenced by active records in main_emp_payment_card
     */
    public function deleteRecord($id)
    {
        if ($this->checkInUse($id)) {
            throw new Exception('Cannot delete this Payment Card. It is currently assigned to one or more active Employee Payment Cards.');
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
     * Toggles active/inactive status for a Payment Card.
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
     * Verifies if this Payment Card is referenced by any non-deleted Employee Payment Card.
     *
     * @param int $id
     * @return bool
     */
    public function checkInUse($id)
    {
        $db = $this->getAdapter();
        try {
            $select = $db->select()
                ->from('main_emp_payment_card', 'id')
                ->where('payment_card_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);

            if ((bool)$db->fetchOne($select)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Paymentcard Dependency Check: ' . $e->getMessage());
        }

        return false;
    }
}
