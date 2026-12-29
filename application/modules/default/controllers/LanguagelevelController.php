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
 * Language Level Controller
 *
 * Manages CRUD, DataGrid, status toggling, and popup creation for CEFR
 * language proficiency levels (`main_language_level`).
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_LanguagelevelController extends Zend_Controller_Action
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
     * Initialize controller model, options, and authenticated user ACL context.
     *
     * @return void
     */
    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Languagelevel();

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
     * Enforce active session and configure AjaxContext JSON endpoints.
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
     * Render the Language Levels DataGrid.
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
            $by      = (string)$request->getParam('by', 'sort_order');
            $perPage = ($dashboardcall === 'Yes')
                ? (int)$request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int)$request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'ASC';
                $by         = 'sort_order';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall);

            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->menu_id       = $this->_getMenuId();
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/languagelevel';
        } catch (\Throwable $e) {
            error_log('Languagelevel Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Render read-only Language Level view.
     *
     * @return void
     */
    public function viewAction()
    {
        $id = (int)$this->getRequest()->getParam('id', 0);
        $this->view->form           = $this->_prepareForm($id, true);
        $this->view->id             = $id;
        $this->view->controllername = 'languagelevel';
        $this->view->menu_id        = $this->_getMenuId();
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/languagelevel';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    /**
     * Render Create Language Level form.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/languagelevel';
        $this->render('save');
    }

    /**
     * Handle modal iframe popup creation for Language Levels.
     *
     * @return void
     */
    public function addpopupAction()
    {
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $request    = $this->getRequest();
        $targetElem = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$request->getParam('target', 'reading_level_id'));
        if ($targetElem === '') {
            $targetElem = 'reading_level_id';
        }

        $form = new Default_Form_Languagelevel();
        $form->setAction(BASE_URL . 'languagelevel/addpopup/target/' . $targetElem);
        $form->getElement('submit')->setAttrib('onclick', null);

        $msgarray = [];
        $this->view->popup = '';

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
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
                        'cefr_level'  => trim((string)$request->getParam('cefr_level', 'B1')),
                        'sort_order'  => (int)$request->getParam('sort_order', 1),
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
                    if ($startedTx && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Languagelevel AddPopup Error: ' . $dbError->getMessage());
                    $msgarray['error'] = 'System error occurred while saving the record.';
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->targetElement  = $targetElem;
        $this->view->controllername = 'languagelevel';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    /**
     * Render Edit Language Level form.
     *
     * @return void
     */
    public function editAction()
    {
        $id = (int)$this->getRequest()->getParam('id', 0);
        $this->view->form          = $this->_prepareForm($id, false);
        $this->view->id            = $id;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/languagelevel';
        $this->render('save');
    }

    /**
     * Persist Language Level creation or update via strict JSON contract.
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = new Default_Form_Languagelevel();
        $request = $this->getRequest();

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $id = (int)$request->getParam('id', 0);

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
                        'cefr_level'  => trim((string)$request->getParam('cefr_level', 'B1')),
                        'sort_order'  => (int)$request->getParam('sort_order', 1),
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
                    $this->_helper->flashMessenger->addMessage(['success' => "Language Level $msg successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTx && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Languagelevel Save Error: ' . $e->getMessage());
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
     * Soft delete a Language Level after dependency check.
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
                $this->_helper->json(['msgtype' => 'success', 'message' => 'Language Level deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggle active/inactive status.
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
            error_log('Languagelevel Toggle Status Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: INTERNAL HELPERS (Alphabetical)
     * ================================================================================= */

    /**
     * Resolve authoritative Menu ID constant.
     *
     * @return int
     */
    private function _getMenuId()
    {
        return defined('LANGUAGELEVEL_MENU_ID') ? (int)LANGUAGELEVEL_MENU_ID : 432;
    }

    /**
     * Prepare and populate Language Level form.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Languagelevel
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Languagelevel();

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
