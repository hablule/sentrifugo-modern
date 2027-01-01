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
 * Timecategory Controller
 *
 * Handles CRUD, DataGrid listing, status toggling, and popup creation for
 * Time Categories (`main_time_category`).
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_TimecategoryController extends Zend_Controller_Action
{
    /** @var int|null */
    protected $_loginUserId;

    /** @var int|null */
    protected $_loginuserGroup;

    /** @var int|null */
    protected $_loginuserRole;

    /** @var Default_Model_Timecategory */
    protected $_model;

    /** @var array */
    protected $_options;

    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initializes controller dependencies and assigns view ACL variables.
     *
     * @return void
     */
    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Timecategory();

        $auth = Zend_Auth::getInstance();
        if ($auth->hasIdentity()) {
            $user = $auth->getStorage()->read();
            $this->_loginUserId    = (int) $user->id;
            $this->_loginuserRole  = (int) $user->emprole;
            $this->_loginuserGroup = (int) $user->group_id;

            // SSOT V.2: Required for view-level ACL checks
            $this->view->loginuserRole  = $this->_loginuserRole;
            $this->view->loginuserGroup = $this->_loginuserGroup;
        }

        require_once APPLICATION_PATH . '/modules/default/library/utilClasses/Util.php';
    }

    /**
     * Enforces active session and registers JSON AjaxContext actions.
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
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Displays the Time Categories DataGrid.
     *
     * @return void
     */
    public function indexAction()
    {
        try {
            $request = $this->getRequest();
            $call    = (string) $request->getParam('call', '');
            if ($call === 'ajaxcall') {
                $this->_helper->layout->disableLayout();
            }

            // SSOT IX.1: Strict string casting
            $searchData    = (string) $request->getParam('searchData', '');
            $refresh       = (string) $request->getParam('refresh', '');
            $dashboardcall = (string) $request->getParam('dashboradcall', '');
            $page          = (int) $request->getParam('page', 1);

            // SSOT V.3: Default sort ASC by human-readable name
            $sort    = (string) $request->getParam('sort', 'ASC');
            $by      = (string) $request->getParam('by', 'name');
            $perPage = ($dashboardcall === 'Yes')
                ? (int) $request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int) $request->getParam('per_page', PERPAGE);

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
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/timecategory';
            $this->view->menu_id       = TIMECATEGORY_MENU_ID;
        } catch (\Throwable $e) {
            error_log('Timecategory Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Displays a read-only Time Category record.
     *
     * @return void
     */
    public function viewAction()
    {
        $id   = (int) $this->getRequest()->getParam('id', 0);
        $data = $id > 0 ? $this->_model->getRecordById($id) : null;

        if (!$data) {
            $this->view->nodata = true;
        } else {
            $this->view->form = $this->_prepareForm($id, true);
        }

        $this->view->id             = $id;
        $this->view->controllername = 'timecategory';
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/timecategory';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Renders the Add Time Category form.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/timecategory';
        $this->render('save');
    }

    /**
     * Renders the on-the-fly modal popup for creating a Time Category from Shift forms.
     *
     * @return void
     */
    public function addpopupAction()
    {
        // SSOT VIII.2: Switch to popup shell
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $form = new Default_Form_Timecategory();
        $form->setAction(BASE_URL . 'timecategory/addpopup');
        $form->getElement('submit')->setAttrib('onclick', null);

        $request          = $this->getRequest();
        $msgarray         = [];
        $this->view->popup = '';

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $db               = Zend_Db_Table::getDefaultAdapter();
                $startedTx        = !$db->getConnection()->inTransaction();
                if ($startedTx) {
                    $db->beginTransaction();
                }

                try {
                    $data = [
                        'code'        => strtoupper(trim((string) $request->getParam('code', ''))),
                        'name'        => trim((string) $request->getParam('name', '')),
                        'color_hex'   => strtoupper(trim((string) $request->getParam('color_hex', '#26A69A'))),
                        'description' => trim((string) $request->getParam('description', '')),
                        'isactive'    => (int) $request->getParam('isactive', 1),
                    ];

                    $newId = (int) $this->_model->saveRecord($data);
                    sapp_Global::logManager(TIMECATEGORY_MENU_ID, 1, $this->_loginUserId, $newId);

                    if ($startedTx) {
                        $db->commit();
                    }

                    // SSOT VIII.6: Auto-select newly added record via 3rd argument
                    $activeRecords = $this->_model->getPairs(true);
                    $optionsHtml   = sapp_Global::selectOptionBuilder('', 'Select Time Category');
                    foreach ($activeRecords as $valId => $valName) {
                        $optionsHtml .= sapp_Global::selectOptionBuilder($valId, $valName, $newId);
                    }

                    $this->view->optionsHtml = $optionsHtml;
                    $this->view->eventact    = 'added';
                    $this->view->popup       = 'close';
                } catch (\Throwable $e) {
                    if ($startedTx && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Timecategory AddPopup Error: ' . $e->getMessage());
                    $msgarray['error'] = 'System error occurred while saving the time category.';
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->controllername = 'timecategory';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    /**
     * Renders the Edit (or Add when id = 0 from Grid "+ Add" button) Time Category form.
     *
     * @return void
     */
    public function editAction()
    {
        $id = (int) $this->getRequest()->getParam('id', 0);
        if ($id > 0) {
            $data = $this->_model->getRecordById($id);
            if (!$data) {
                $this->_helper->flashMessenger->addMessage(['error' => 'Time Category record not found.']);
                $this->_redirect('timecategory');
                return;
            }
        }

        $this->view->form          = $this->_prepareForm($id > 0 ? $id : null, false);
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/timecategory';
        $this->render('save');
    }

    /**
     * Persists Add/Edit submissions via AJAX JSON contract (SSOT V.6).
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = new Default_Form_Timecategory();
        $request = $this->getRequest();

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $id        = (int) $request->getParam('id', 0);
                $db        = Zend_Db_Table::getDefaultAdapter();
                $startedTx = !$db->getConnection()->inTransaction();

                if ($startedTx) {
                    $db->beginTransaction();
                }

                try {
                    $data = [
                        'code'        => strtoupper(trim((string) $request->getParam('code', ''))),
                        'name'        => trim((string) $request->getParam('name', '')),
                        'color_hex'   => strtoupper(trim((string) $request->getParam('color_hex', '#26A69A'))),
                        'description' => trim((string) $request->getParam('description', '')),
                        'isactive'    => (int) $request->getParam('isactive', 1),
                    ];

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $savedId    = $this->_model->saveRecord($data, $id > 0 ? $id : null);
                    $recordId   = ($id > 0) ? $id : (int) $savedId;

                    sapp_Global::logManager(TIMECATEGORY_MENU_ID, $actionFlag, $this->_loginUserId, $recordId);

                    if ($startedTx) {
                        $db->commit();
                    }

                    $verb = ($actionFlag === 1) ? 'added' : 'updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Time Category {$verb} successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTx && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Timecategory Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the record.']);
                }
            } else {
                // SSOT V.6: Return raw Zend Form error map directly
                $this->_helper->json($form->getMessages());
            }
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a Time Category after dependency verification.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int) $this->getRequest()->getParam('objid', 0);
        if ($id > 0) {
            $db        = Zend_Db_Table::getDefaultAdapter();
            $startedTx = !$db->getConnection()->inTransaction();
            if ($startedTx) {
                $db->beginTransaction();
            }

            try {
                $this->_model->deleteRecord($id);
                sapp_Global::logManager(TIMECATEGORY_MENU_ID, 3, $this->_loginUserId, $id);

                if ($startedTx) {
                    $db->commit();
                }

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Time Category deleted successfully.']);
            } catch (\Throwable $e) {
                if ($startedTx && $db->getConnection()->inTransaction()) {
                    $db->rollBack();
                }
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggles active/inactive status of a Time Category.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int) $this->getRequest()->getParam('id', 0);
            $status = (int) $this->getRequest()->getParam('status', 0);

            $this->_model->toggleStatus($id, $status);
            sapp_Global::logManager(TIMECATEGORY_MENU_ID, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Timecategory Toggle Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Instantiates and prepares the Timecategory form for add/edit/view modes.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Timecategory
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Timecategory();

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
                $form->populate($data);
                $form->getElement('submit')->setLabel('Update');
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
