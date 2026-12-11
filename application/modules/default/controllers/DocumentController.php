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
 * Document Controller
 *
 * Manages CRUD, DataGrid, and popup workflows for the Master Document Catalog.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_DocumentController extends Zend_Controller_Action
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */
    protected $_loginUserId;
    protected $_loginuserGroup;
    protected $_loginuserRole;
    protected $_model;
    protected $_options;

    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initializes controller dependencies and session auth context.
     *
     * @return void
     */
    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Document();

        $auth = Zend_Auth::getInstance();
        if ($auth->hasIdentity()) {
            $user = $auth->getStorage()->read();
            $this->_loginUserId    = $user->id;
            $this->_loginuserRole  = $user->emprole;
            $this->_loginuserGroup = $user->group_id;

            $this->view->loginuserRole  = $this->_loginuserRole;
            $this->view->loginuserGroup = $this->_loginuserGroup;
        }

        require_once APPLICATION_PATH . '/modules/default/library/utilClasses/Util.php';
    }

    /**
     * Enforces session validity and registers AJAX JSON contexts.
     *
     * @return void
     */
    public function preDispatch()
    {
        $session = sapp_Global::_readSession();
        if (!isset($session)) {
            if ($this->getRequest()->isXmlHttpRequest()) {
                die(Zend_Json::encode(['login' => 'failed']));
            }
            $this->_redirect('');
        }

        $ajaxContext = $this->_helper->getHelper('AjaxContext');
        $ajaxContext->addActionContext('delete', 'json')
            ->addActionContext('makeactiveinactive', 'json')
            ->addActionContext('save', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Renders the Document DataGrid and handles AJAX grid updates.
     *
     * @return void
     */
    public function indexAction()
    {
        try {
            $request = $this->getRequest();
            $call    = $request->getParam('call');
            if ($call === 'ajaxcall') {
                $this->_helper->layout->disableLayout();
            }

            $searchData    = (string)$request->getParam('searchData', '');
            $refresh       = $request->getParam('refresh');
            $dashboardcall = $request->getParam('dashboradcall');
            $page          = (int)$request->getParam('page', 1);

            $sort    = $request->getParam('sort', 'ASC');
            $by      = $request->getParam('by', 'name');
            $perPage = ($dashboardcall === 'Yes')
                ? (int)$request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int)$request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'ASC';
                $by         = 'name';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall);

            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->menu_id       = defined('DOCUMENT_MENU_ID') ? DOCUMENT_MENU_ID : 351;
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/document';
        } catch (\Throwable $e) {
            error_log('Document Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Displays a read-only Document record.
     *
     * @return void
     */
    public function viewAction()
    {
        $id   = (int)$this->getRequest()->getParam('id');
        $form = $this->_prepareForm($id, true);

        if (!$id || !$this->_model->getRecordById($id)) {
            $this->view->nodata = true;
        }

        $this->view->form           = $form;
        $this->view->id             = $id;
        $this->view->controllername = 'document';
        $this->view->menu_id        = defined('DOCUMENT_MENU_ID') ? DOCUMENT_MENU_ID : 351;
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/document';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Displays the form for adding a new Document definition.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->isStatusLocked = false;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/document';
        $this->render('save');
    }

    /**
     * Handles on-the-fly modal popup creation of a Document definition.
     *
     * @return void
     */
    public function addpopupAction()
    {
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $form = $this->_prepareForm();
        $form->setAction(BASE_URL . 'document/addpopup');
        $form->getElement('submit')->setAttrib('onclick', null);

        $request           = $this->getRequest();
        $msgarray          = [];
        $this->view->popup = '';

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $db = Zend_Db_Table::getDefaultAdapter();
                $startedTransaction = false;
                if (!$db->getConnection()->inTransaction()) {
                    $db->beginTransaction();
                    $startedTransaction = true;
                }

                try {
                    $hasExpiry = (int)$request->getParam('has_expiry', 0);
                    $leadDays  = trim((string)$request->getParam('expiry_alert_days'));

                    $data = [
                        'code'                    => strtoupper(trim((string)$request->getParam('code'))),
                        'name'                    => trim((string)$request->getParam('name')),
                        'document_category_id'    => (int)$request->getParam('document_category_id'),
                        'document_purpose_id'     => (int)$request->getParam('document_purpose_id'),
                        'document_type_id'        => (int)$request->getParam('document_type_id'),
                        'document_status_id'      => (int)$request->getParam('document_status_id'),
                        'issuing_authority_level' => trim((string)$request->getParam('issuing_authority_level', 'ANY')),
                        'is_numbered'             => (int)$request->getParam('is_numbered', 0),
                        'is_photo_id'             => (int)$request->getParam('is_photo_id', 0),
                        'is_mandatory'            => (int)$request->getParam('is_mandatory', 0),
                        'has_expiry'              => $hasExpiry,
                        'is_work_eligibility'     => (int)$request->getParam('is_work_eligibility', 0),
                        'requires_provider'       => (int)$request->getParam('requires_provider', 0),
                        'expiry_alert_days'       => ($hasExpiry === 1 && $leadDays !== '') ? (int)$leadDays : null,
                        'description'             => trim((string)$request->getParam('description')),
                        'isactive'                => (int)$request->getParam('isactive', 1)
                    ];

                    $newId  = $this->_model->saveRecord($data);
                    $menuId = defined('DOCUMENT_MENU_ID') ? DOCUMENT_MENU_ID : 351;
                    sapp_Global::logManager($menuId, 1, $this->_loginUserId, $newId);

                    if ($startedTransaction) {
                        $db->commit();
                    }

                    $activeRecords = $this->_model->getPairs(true);
                    $optionsHtml   = sapp_Global::selectOptionBuilder('', 'Select Document');
                    foreach ($activeRecords as $valId => $valName) {
                        $optionsHtml .= sapp_Global::selectOptionBuilder($valId, $valName, $newId);
                    }

                    $this->view->optionsHtml   = $optionsHtml;
                    $this->view->newInsertedId = $newId;
                    $this->view->eventact      = 'added';
                    $this->view->popup         = 'close';
                } catch (\Throwable $dbError) {
                    if ($startedTransaction) {
                        $db->rollBack();
                    }
                    error_log('Document Popup Save Error: ' . $dbError->getMessage());
                    $msgarray['error'] = 'System error occurred while saving the record.';
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->controllername = 'document';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    /**
     * Displays the form for editing an existing Document definition.
     *
     * @return void
     */
    public function editAction()
    {
        $id = (int)$this->getRequest()->getParam('id');
        if ($id <= 0) {
            $this->addAction();
            return;
        }
        if (!$id || !$this->_model->getRecordById($id)) {
            $this->view->nodata = true;
        }

        $this->view->form          = $this->_prepareForm($id, false);
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/document';
        $this->render('save');
    }

    /**
     * Validates and persists Document records via JSON AJAX.
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = new Default_Form_Document();
        $request = $this->getRequest();

        if ($request->isPost()) {
            $this->_populateDropdowns($form);

            $id    = (int)$request->getParam('id');
            $inUse = ($id > 0) ? $this->_model->checkInUse($id) : false;

            // SSOT V.12: Bypass validation on locked structural fields when referenced downstream
            if ($inUse) {
                foreach (['document_status_id', 'is_numbered', 'has_expiry', 'requires_provider'] as $lockedField) {
                    if ($form->getElement($lockedField)) {
                        $form->getElement($lockedField)->setRequired(false)->clearValidators();
                    }
                }
            }

            if ($form->isValid($request->getPost())) {
                $db = Zend_Db_Table::getDefaultAdapter();
                $startedTransaction = false;
                if (!$db->getConnection()->inTransaction()) {
                    $db->beginTransaction();
                    $startedTransaction = true;
                }

                try {
                    $existingRecord = ($id > 0) ? $this->_model->getRecordById($id) : null;
                    $hasExpiry = ($inUse && $existingRecord)
                        ? (int)$existingRecord['has_expiry']
                        : (int)$request->getParam('has_expiry', 0);
                    $leadDays  = trim((string)$request->getParam('expiry_alert_days'));

                    $data = [
                        'code'                    => strtoupper(trim((string)$request->getParam('code'))),
                        'name'                    => trim((string)$request->getParam('name')),
                        'document_category_id'    => (int)$request->getParam('document_category_id'),
                        'document_purpose_id'     => (int)$request->getParam('document_purpose_id'),
                        'document_type_id'        => (int)$request->getParam('document_type_id'),
                        'issuing_authority_level' => trim((string)$request->getParam('issuing_authority_level', 'ANY')),
                        'is_photo_id'             => (int)$request->getParam('is_photo_id', 0),
                        'is_mandatory'            => (int)$request->getParam('is_mandatory', 0),
                        'is_work_eligibility'     => (int)$request->getParam('is_work_eligibility', 0),
                        'expiry_alert_days'       => ($hasExpiry === 1 && $leadDays !== '') ? (int)$leadDays : null,
                        'description'             => trim((string)$request->getParam('description')),
                        'isactive'                => (int)$request->getParam('isactive', 1)
                    ];

                    if (!$inUse) {
                        $data['document_status_id'] = (int)$request->getParam('document_status_id');
                        $data['is_numbered']        = (int)$request->getParam('is_numbered', 0);
                        $data['has_expiry']         = $hasExpiry;
                        $data['requires_provider']  = (int)$request->getParam('requires_provider', 0);
                    }

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $savedId    = $this->_model->saveRecord($data, $id > 0 ? $id : null);
                    $recordId   = ($id > 0) ? $id : $savedId;

                    $menuId = defined('DOCUMENT_MENU_ID') ? DOCUMENT_MENU_ID : 351;
                    sapp_Global::logManager($menuId, $actionFlag, $this->_loginUserId, $recordId);

                    if ($startedTransaction) {
                        $db->commit();
                    }

                    $msg = ($actionFlag === 1) ? 'added' : 'updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Document $msg successfully."]);

                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTransaction) {
                        $db->rollBack();
                    }
                    error_log('Document Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the record.']);
                }
            } else {
                $this->_helper->json($form->getMessages());
            }
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a Document record via AJAX.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int)$this->getRequest()->getParam('objid');
        if ($id) {
            try {
                $this->_model->deleteRecord($id);

                $menuId = defined('DOCUMENT_MENU_ID') ? DOCUMENT_MENU_ID : 351;
                sapp_Global::logManager($menuId, 3, $this->_loginUserId, $id);

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Document deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggles the active/inactive status of a Document via AJAX.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int)$this->getRequest()->getParam('id');
            $status = (int)$this->getRequest()->getParam('status');

            $this->_model->toggleStatus($id, $status);

            $menuId = defined('DOCUMENT_MENU_ID') ? DOCUMENT_MENU_ID : 351;
            sapp_Global::logManager($menuId, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Document Status Toggle Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Populates lookup dropdowns from parent models.
     *
     * @param Default_Form_Document $form
     * @return void
     */
    private function _populateDropdowns(Default_Form_Document $form)
    {
        $catModel    = new Default_Model_Documentcategory();
        $purpModel   = new Default_Model_Documentpurpose();
        $typeModel   = new Default_Model_Documenttype();
        $statusModel = new Default_Model_Documentstatus();

        $form->document_category_id->addMultiOptions($catModel->getPairs(true));
        $form->document_purpose_id->addMultiOptions($purpModel->getPairs(true));
        $form->document_type_id->addMultiOptions($typeModel->getPairs(true));
        $form->document_status_id->addMultiOptions($statusModel->getPairs(true));
    }

    /**
     * Prepares and populates the form for Add, Edit, or View mode.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Document
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Document();
        $this->_populateDropdowns($form);
        $this->view->isStatusLocked = false;

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
                $form->populate($data);
                $form->getElement('submit')->setLabel('Update');

                if (!$readonly && $this->_model->checkInUse($id)) {
                    foreach (['document_status_id', 'is_numbered', 'has_expiry', 'requires_provider'] as $lockedField) {
                        if ($form->getElement($lockedField)) {
                            $form->getElement($lockedField)->setAttrib('disabled', 'disabled');
                        }
                    }
                    $this->view->isStatusLocked = true;
                }
            }
        }

        if ($readonly) {
            foreach ($form->getElements() as $el) {
                $el->setAttrib('disabled', 'disabled');
            }
            $form->removeElement('submit');
        }

        return $form;
    }
}
