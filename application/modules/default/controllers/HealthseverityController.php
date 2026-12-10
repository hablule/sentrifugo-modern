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
 * Health Severity Controller
 *
 * Manages CRUD, Grid, Popup, and Merged Master-Detail synchronization for
 * Health Severity scales and child Severity Level rows.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_HealthseverityController extends Zend_Controller_Action
{
    protected $_loginUserId;
    protected $_loginuserGroup;
    protected $_loginuserRole;
    protected $_model;
    protected $_options;

    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initializes model, auth context, and view privilege variables.
     *
     * @return void
     */
    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Healthseverity();

        $auth = Zend_Auth::getInstance();
        if ($auth->hasIdentity()) {
            $user = $auth->getStorage()->read();
            $this->_loginUserId    = (int)$user->id;
            $this->_loginuserRole  = $user->emprole;
            $this->_loginuserGroup = $user->group_id;

            $this->view->loginuserRole  = $this->_loginuserRole;
            $this->view->loginuserGroup = $this->_loginuserGroup;
        }

        require_once APPLICATION_PATH . '/modules/default/library/utilClasses/Util.php';
    }

    /**
     * Validates active session and configures AjaxContext for JSON actions.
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
     * Renders the Health Severities DataGrid.
     *
     * @return void
     */
    public function indexAction()
    {
        try {
            $request = $this->getRequest();
            $call    = $request->getParam('call');
            if ($call == 'ajaxcall') {
                $this->_helper->layout->disableLayout();
            }

            $searchData    = (string)$request->getParam('searchData', '');
            $refresh       = $request->getParam('refresh');
            $dashboardcall = $request->getParam('dashboradcall');
            $page          = $request->getParam('page', 1);

            $sort    = $request->getParam('sort', 'ASC');
            $by      = $request->getParam('by', 'name');
            $perPage = ($dashboardcall == 'Yes')
                ? $request->getParam('per_page', DASHBOARD_PERPAGE)
                : $request->getParam('per_page', PERPAGE);

            if ($refresh == 'refresh') {
                $sort       = 'ASC';
                $by         = 'name';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall);

            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->menu_id       = defined('HEALTHSEVERITY_MENU_ID')
                ? HEALTHSEVERITY_MENU_ID
                : (defined('HEALTHISSUESEVERITY') ? HEALTHISSUESEVERITY : 323);
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/healthseverity';
        } catch (\Throwable $e) {
            error_log('Healthseverity Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV == 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Renders a read-only view of a Health Severity scale and its child levels.
     *
     * @return void
     */
    public function viewAction()
    {
        $id   = (int)$this->getRequest()->getParam('id');
        $form = $this->_prepareForm($id, true);

        if ($id <= 0 || !$this->_model->getRecordById($id)) {
            $this->view->nodata = true;
        }

        $this->view->form           = $form;
        $this->view->id             = $id;
        $this->view->controllername = 'healthseverity';
        $this->view->menu_id        = defined('HEALTHSEVERITY_MENU_ID')
            ? HEALTHSEVERITY_MENU_ID
            : (defined('HEALTHISSUESEVERITY') ? HEALTHISSUESEVERITY : 323);
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/healthseverity';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Displays the Add Health Severity form.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/healthseverity';
        $this->render('save');
    }

    /**
     * Handles the On-The-Fly Popup Add workflow (SSOT VIII).
     *
     * @return void
     */
    public function addpopupAction()
    {
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $form = new Default_Form_Healthseverity();
        $form->setAction(BASE_URL . 'healthseverity/addpopup');
        $form->getElement('submit')->setAttrib('onclick', null);

        $request                = $this->getRequest();
        $msgarray               = [];
        $this->view->popup      = '';
        $decodedLevels          = json_decode((string)$request->getParam('levels_payload', '[]'), true);
        $this->view->childLevels = is_array($decodedLevels) ? $decodedLevels : [];

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $valueType     = trim((string)$request->getParam('value_type', 'LIST'));
                $levelsPayload = is_array($decodedLevels) ? $decodedLevels : [];

                if ($valueType === 'LIST' && empty($levelsPayload)) {
                    $msgarray['levels_payload'] = 'List severity scales require at least one severity level.';
                } else {
                    $db = Zend_Db_Table::getDefaultAdapter();
                    $startedTransaction = !$db->getConnection()->inTransaction();
                    if ($startedTransaction) {
                        $db->beginTransaction();
                    }

                    try {
                        $descVal = trim((string)$request->getParam('description', ''));

                        $data = [
                            'code'        => strtoupper(trim((string)$request->getParam('code'))),
                            'name'        => trim((string)$request->getParam('name')),
                            'value_type'  => $valueType,
                            'description' => ($descVal !== '') ? $descVal : null,
                            'isactive'    => (int)$request->getParam('isactive', 1)
                        ];

                        $newId = $this->_model->saveRecord($data);
                        $this->_model->syncLevels($newId, $valueType, $levelsPayload);

                        $menuId = defined('HEALTHSEVERITY_MENU_ID')
                            ? HEALTHSEVERITY_MENU_ID
                            : (defined('HEALTHISSUESEVERITY') ? HEALTHISSUESEVERITY : 323);
                        sapp_Global::logManager($menuId, 1, $this->_loginUserId, $newId);

                        if ($startedTransaction) {
                            $db->commit();
                        }

                        $activeRecords = $this->_model->getPairs(true);
                        $optionsHtml   = sapp_Global::selectOptionBuilder('', 'Select Health Severity');
                        foreach ($activeRecords as $valId => $valName) {
                            $optionsHtml .= sapp_Global::selectOptionBuilder($valId, $valName, $newId);
                        }

                        $this->view->optionsHtml   = $optionsHtml;
                        $this->view->newInsertedId = $newId;
                        $this->view->eventact      = 'added';
                        $this->view->popup         = 'close';
                    } catch (\Throwable $dbError) {
                        if ($startedTransaction && $db->getConnection()->inTransaction()) {
                            $db->rollBack();
                        }
                        error_log('Healthseverity Popup Save Error: ' . $dbError->getMessage());
                        $msgarray['error'] = $dbError->getMessage();
                    }
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->controllername = 'healthseverity';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    /**
     * Displays the Edit Health Severity form.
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
        $this->view->form          = $this->_prepareForm($id, false);
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/healthseverity';
        $this->render('save');
    }

    /**
     * Persists a Health Severity scale and synchronizes child levels via AJAX JSON.
     *
     * @return void
     */
    public function saveAction()
    {
        try {
            $form    = new Default_Form_Healthseverity();
            $request = $this->getRequest();

            if (!$request->isPost()) {
                $this->_helper->json(['result' => 'exception', 'message' => 'Invalid request method.']);
                return;
            }

            if ($form->isValid($request->getPost())) {
                $id        = (int)$request->getParam('id');
                $valueType = trim((string)$request->getParam('value_type', 'LIST'));

                $levelsPayload = json_decode((string)$request->getParam('levels_payload', '[]'), true);
                if (!is_array($levelsPayload)) {
                    $levelsPayload = [];
                }

                if ($valueType === 'LIST' && empty($levelsPayload)) {
                    $this->_helper->json(['levels_payload' => 'List severity scales require at least one severity level.']);
                    return;
                }

                $db = Zend_Db_Table::getDefaultAdapter();
                $startedTransaction = !$db->getConnection()->inTransaction();
                if ($startedTransaction) {
                    $db->beginTransaction();
                }

                try {
                    $descVal = trim((string)$request->getParam('description', ''));

                    $data = [
                        'code'        => strtoupper(trim((string)$request->getParam('code'))),
                        'name'        => trim((string)$request->getParam('name')),
                        'value_type'  => $valueType,
                        'description' => ($descVal !== '') ? $descVal : null,
                        'isactive'    => (int)$request->getParam('isactive', 1)
                    ];

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $severityId = $this->_model->saveRecord($data, $id);

                    $this->_model->syncLevels($severityId, $valueType, $levelsPayload);

                    $menuId = defined('HEALTHSEVERITY_MENU_ID')
                        ? HEALTHSEVERITY_MENU_ID
                        : (defined('HEALTHISSUESEVERITY') ? HEALTHISSUESEVERITY : 323);
                    sapp_Global::logManager($menuId, $actionFlag, $this->_loginUserId, $severityId);

                    if ($startedTransaction) {
                        $db->commit();
                    }

                    $msg = ($actionFlag == 1) ? 'Added' : 'Updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Health Severity $msg successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTransaction && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Healthseverity Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => $e->getMessage()]);
                }
            } else {
                $this->_helper->json($form->getMessages());
            }
        } catch (\Throwable $fatal) {
            error_log('Healthseverity Save Fatal: ' . $fatal->getMessage());
            $this->_helper->json(['result' => 'exception', 'message' => $fatal->getMessage()]);
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a Health Severity record via AJAX.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int)$this->getRequest()->getParam('objid');
        if ($id) {
            try {
                $this->_model->deleteRecord($id);

                $menuId = defined('HEALTHSEVERITY_MENU_ID')
                    ? HEALTHSEVERITY_MENU_ID
                    : (defined('HEALTHISSUESEVERITY') ? HEALTHISSUESEVERITY : 323);
                sapp_Global::logManager($menuId, 3, $this->_loginUserId, $id);

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Health Severity deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggles active/inactive state via AJAX.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int)$this->getRequest()->getParam('id');
            $status = (int)$this->getRequest()->getParam('status');

            $this->_model->toggleStatus($id, $status);

            $menuId = defined('HEALTHSEVERITY_MENU_ID')
                ? HEALTHSEVERITY_MENU_ID
                : (defined('HEALTHISSUESEVERITY') ? HEALTHISSUESEVERITY : 323);
            sapp_Global::logManager($menuId, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Populates the Health Severity form and loads child level records for Merged UI.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Healthseverity
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Healthseverity();
        $this->view->childLevels = [];

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
                $form->populate($data);
                $form->getElement('submit')->setLabel('Update');

                if ($data['value_type'] === 'LIST') {
                    $levelModel = new Default_Model_Healthseveritylevel();
                    $this->view->childLevels = $levelModel->getLevelsBySeverityId($id, true);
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
