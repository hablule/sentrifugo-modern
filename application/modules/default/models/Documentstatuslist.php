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
 * Document Status List Model
 *
 * Manages child status values belonging to a parent main_document_status scheme.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Models
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Model_Documentstatuslist extends Zend_Db_Table_Abstract
{
    /** @var string Table name */
    protected $_name = 'main_document_status_list';

    /** @var string Primary key */
    protected $_primary = 'id';

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Retrieves all child status list items for a given Document Status ID.
     *
     * @param int  $documentStatusId
     * @param bool $excludeDeleted
     * @return array
     */
    public function getOptionsByStatusId($documentStatusId, $excludeDeleted = true)
    {
        $select = $this->select()
            ->where('document_status_id = ?', (int)$documentStatusId)
            ->order('sort_order ASC')
            ->order('value ASC');

        if ($excludeDeleted) {
            $select->where('isactive != 5');
        }

        return $this->fetchAll($select)->toArray();
    }

    /**
     * Returns an associative array [id => value] for all active list entries.
     *
     * @param bool $activeOnly
     * @return array
     */
    public function getPairs($activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'value'])
            ->where('isactive != 5')
            ->order('sort_order ASC')
            ->order('value ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * SSOT IV.6: Returns flat [id => value] pairs filtered by parent Document Status.
     *
     * @param int  $documentStatusId
     * @param bool $activeOnly
     * @return array
     */
    public function getPairsByDocumentstatus($documentStatusId, $activeOnly = true)
    {
        $select = $this->select()
            ->from($this->_name, ['id', 'value'])
            ->where('document_status_id = ?', (int)$documentStatusId)
            ->where('isactive != 5')
            ->order('sort_order ASC')
            ->order('value ASC');

        if ($activeOnly) {
            $select->where('isactive = 1');
        }

        return $this->getAdapter()->fetchPairs($select);
    }

    /**
     * Fetches a single non-deleted status list entry by ID.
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
     * GROUP 5: INTEGRITY CHECKS & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Verifies if this status list value is referenced by any non-deleted Employee Document.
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
                ->where('document_status_list_id = ?', (int)$id)
                ->where('isactive != 5')
                ->limit(1);

            if ((bool)$db->fetchOne($select)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Documentstatuslist Dependency Check: ' . $e->getMessage());
        }

        return false;
    }
}
