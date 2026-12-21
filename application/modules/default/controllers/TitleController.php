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
 * Title Controller
 *
 * Manages CRUD, DataGrid, status toggling, and on-the-fly popup workflows
 * for employee salutations, prefixes, and suffixes (`main_title`).
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_TitleController extends Zend_Controller_Action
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
     * GROUP 1: INITIALIZATION & LIFECYCLE (Alphabetical)
     * ================================================================================= */

    /**
     * Initialize controller state, model, and authenticated user ACL context.
     *
     * @return void
     */
    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Title();

        $auth = Zend_Auth::getInstance();
        if ($auth->hasIdentity()) {
            $user = $auth->getStorage()->read();
            $this->_loginUserId    = (int)$user->id;
            $this->_loginuserRole  = $user->emprole;
            $this->_loginuserGroup = $user->group_id;

            $this->view->loginuserRole  = $this->_loginuserRole;
            $this->view->loginuserGroup = $this->_loginuserGroup;
        }
    }

    /**
     * Enforce active session and configure AJAX JSON contexts.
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
        $ajaxContext->addActionContext('save', 'json')
            ->addActionContext('delete', 'json')
            ->addActionContext('makeactiveinactive', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Render the Title DataGrid and handle AJAX grid refreshes.
     *
     * @return void
     */
    public function indexAction()
    {
        try {
            $request = $this->getRequest();
            $call    = (string)$request->getParam('call', '');
            if ($call === 'ajaxcall') {
                $this->_helper->layout->disableLayout();
            }

            $searchData    = (string)$request->getParam('searchData', '');
            $refresh       = (string)$request->getParam('refresh', '');
            $dashboardcall = $request->getParam('dashboardcall');
            $page          = (int)$request->getParam('page', 1);

            $sort    = (string)$request->getParam('sort', 'ASC');
            $by      = (string)$request->getParam('by', 'name');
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
            $this->view->menu_id       = $this->_getMenuId();
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/title';
        } catch (\Throwable $e) {
            error_log('Title Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Display a read-only Title record.
     *
     * @return void
     */
    public function viewAction()
    {
        $id = (int)$this->getRequest()->getParam('id', 0);
        $this->view->form           = $this->_prepareForm($id, true);
        $this->view->id             = $id;
        $this->view->controllername = 'title';
        $this->view->menu_id        = $this->_getMenuId();
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/title';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    /**
     * Render the Create Title form.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/title';
        $this->render('save');
    }

    /**
     * Handle the "On-The-Fly" modal iframe popup creation for Titles.
     *
     * @return void
     */
    public function addpopupAction()
    {
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $form = new Default_Form_Title();
        $form->setAction(BASE_URL . 'title/addpopup');
        $form->getElement('submit')->setAttrib('onclick', null);

        $request = $this->getRequest();
        $msgarray = [];
        $this->view->popup = '';

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $isPrefix = (int)$request->getParam('is_prefix', 0);
                $isSuffix = (int)$request->getParam('is_suffix', 0);

                if ($isPrefix === 0 && $isSuffix === 0) {
                    $msgarray['is_prefix'] = 'Please select at least Prefix or Suffix.';
                } else {
                    $db = Zend_Db_Table::getDefaultAdapter();
                    $startedTx = false;
                    if (!$db->getConnection()->inTransaction()) {
                        $db->beginTransaction();
                        $startedTx = true;
                    }

                    try {
                        $data = [
                            'code'        => strtoupper(trim((string)$request->getParam('code', ''))),
                            'name'        => trim((string)$request->getParam('name', '')),
                            'is_prefix'   => $isPrefix,
                            'is_suffix'   => $isSuffix,
                            'description' => trim((string)$request->getParam('description', '')),
                            'isactive'    => (int)$request->getParam('isactive', 1),
                        ];

                        $newId = (int)$this->_model->saveRecord($data);

                        sapp_Global::logManager($this->_getMenuId(), 1, $this->_loginUserId, $newId);

                        if ($startedTx) {
                            $db->commit();
                        }

                        $activeRecords = $this->_model->getPairs(true);
                        $optionsHtml = '';
                        foreach ($activeRecords as $valId => $valName) {
                            $optionsHtml .= sapp_Global::selectOptionBuilder($valId, $valName, $newId);
                        }

                        $this->view->optionsHtml   = $optionsHtml;
                        $this->view->newInsertedId = $newId;
                        $this->view->eventact      = 'added';
                        $this->view->popup         = 'close';
                    } catch (\Throwable $dbError) {
                        if ($startedTx) {
                            $db->rollBack();
                        }
                        error_log('Title AddPopup Error: ' . $dbError->getMessage());
                        $msgarray['error'] = 'System error occurred while saving the record.';
                    }
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->controllername = 'title';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    /**
     * Render the Edit Title form.
     *
     * @return void
     */
    public function editAction()
    {
        $id = (int)$this->getRequest()->getParam('id', 0);
        $this->view->form          = $this->_prepareForm($id, false);
        $this->view->id            = $id;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/title';
        $this->render('save');
    }

    /**
     * Persist Title creation or update via strict JSON contract.
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = new Default_Form_Title();
        $request = $this->getRequest();

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $id       = (int)$request->getParam('id', 0);
                $isPrefix = (int)$request->getParam('is_prefix', 0);
                $isSuffix = (int)$request->getParam('is_suffix', 0);

                if ($isPrefix === 0 && $isSuffix === 0) {
                    $this->_helper->json(['is_prefix' => ['notSelected' => 'Please select at least Prefix or Suffix.']]);
                    return;
                }

                $db = Zend_Db_Table::getDefaultAdapter();
                $startedTx = false;
                if (!$db->getConnection()->inTransaction()) {
                    $db->beginTransaction();
                    $startedTx = true;
                }

                try {
                    $data = [
                        'code'        => strtoupper(trim((string)$request->getParam('code', ''))),
                        'name'        => trim((string)$request->getParam('name', '')),
                        'is_prefix'   => $isPrefix,
                        'is_suffix'   => $isSuffix,
                        'description' => trim((string)$request->getParam('description', '')),
                        'isactive'    => (int)$request->getParam('isactive', 1),
                    ];

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $savedId    = $this->_model->saveRecord($data, $id);
                    $recordId   = ($id > 0) ? $id : (int)$savedId;

                    sapp_Global::logManager($this->_getMenuId(), $actionFlag, $this->_loginUserId, $recordId);

                    if ($startedTx) {
                        $db->commit();
                    }

                    $msg = ($actionFlag === 1) ? 'added' : 'updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Title $msg successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTx) {
                        $db->rollBack();
                    }
                    error_log('Title Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the record.']);
                }
            } else {
                $this->_helper->json($form->getMessages());
            }
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete a Title record after verifying no employees reference it.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int)$this->getRequest()->getParam('objid', 0);
        if ($id > 0) {
            try {
                $this->_model->deleteRecord($id);
                sapp_Global::logManager($this->_getMenuId(), 3, $this->_loginUserId, $id);
                $this->_helper->json(['msgtype' => 'success', 'message' => 'Title deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggle active/inactive status of a Title record.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int)$this->getRequest()->getParam('id', 0);
            $status = (int)$this->getRequest()->getParam('status', 0);

            $this->_model->toggleStatus($id, $status);
            sapp_Global::logManager($this->_getMenuId(), 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Title Toggle Status Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: INTERNAL HELPERS (Alphabetical)
     * ================================================================================= */

    /**
     * Resolve the authoritative Menu ID constant for the Title module.
     *
     * @return int
     */
    private function _getMenuId()
    {
        if (defined('TITLE_MENU_ID')) {
            return (int)TITLE_MENU_ID;
        }
        return defined('TITLE') ? (int)TITLE : 258;
    }

    /**
     * Prepare and populate the Title form for add, edit, or view modes.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Title
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Title();

        if (!empty($id)) {
            $data = $this->_model->getRecordById((int)$id);
            if ($data) {
                $form->populate($data);
                $form->getElement('submit')->setLabel('Update');
            } else {
                $this->view->nodata = true;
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
