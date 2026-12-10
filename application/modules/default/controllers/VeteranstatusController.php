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
 * Veteran Status Controller
 *
 * Manages CRUD, Grid, and Popup operations for Veteran Statuses.
 * Enforces composite uniqueness within Country and "Retired, never deleted" policy.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_VeteranstatusController extends Zend_Controller_Action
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
        $this->_model   = new Default_Model_Veteranstatus();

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
     * Renders the Veteran Statuses DataGrid.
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
            $this->view->menu_id       = defined('VETERANSTATUS_MENU_ID') ? VETERANSTATUS_MENU_ID : 107;
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/veteranstatus';
        } catch (\Throwable $e) {
            error_log('Veteranstatus Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV == 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Renders a read-only view of a Veteran Status record.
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
        $this->view->controllername = 'veteranstatus';
        $this->view->menu_id        = defined('VETERANSTATUS_MENU_ID') ? VETERANSTATUS_MENU_ID : 107;
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/veteranstatus';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Displays the Add Veteran Status form.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/veteranstatus';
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

        $form = new Default_Form_Veteranstatus();
        $this->_populateDropdowns($form);
        $form->setAction(BASE_URL . 'veteranstatus/addpopup');
        $form->getElement('submit')->setAttrib('onclick', null);

        $request           = $this->getRequest();
        $msgarray          = [];
        $this->view->popup = '';

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $countryId = (int)$request->getParam('country_id');
                $code      = strtoupper(trim((string)$request->getParam('code')));
                $name      = trim((string)$request->getParam('name')));

                if ($this->_model->checkCompositeDuplicate('code', $code, $countryId)) {
                    $msgarray['code'] = 'This status code already exists for the selected country.';
                } elseif ($this->_model->checkCompositeDuplicate('name', $name, $countryId)) {
                    $msgarray['name'] = 'This veteran status name already exists for the selected country.';
                } else {
                    $db = Zend_Db_Table::getDefaultAdapter();
                    $startedTransaction = !$db->getConnection()->inTransaction();
                    if ($startedTransaction) {
                        $db->beginTransaction();
                    }

                    try {
                        $effFrom = trim((string)$request->getParam('effective_from', ''));
                        $effTo   = trim((string)$request->getParam('effective_to', ''));
                        $descVal = trim((string)$request->getParam('description', ''));

                        $data = [
                            'country_id'     => $countryId,
                            'code'           => $code,
                            'name'           => $name,
                            'effective_from' => ($effFrom !== '') ? $effFrom : null,
                            'effective_to'   => ($effTo !== '') ? $effTo : null,
                            'description'    => ($descVal !== '') ? $descVal : null,
                            'isactive'       => (int)$request->getParam('isactive', 1)
                        ];

                        $newId  = $this->_model->saveRecord($data);
                        $menuId = defined('VETERANSTATUS_MENU_ID') ? VETERANSTATUS_MENU_ID : 107;
                        sapp_Global::logManager($menuId, 1, $this->_loginUserId, $newId);

                        if ($startedTransaction) {
                            $db->commit();
                        }

                        $activeRecords = $this->_model->getPairs(true);
                        $optionsHtml   = sapp_Global::selectOptionBuilder('', 'Select Veteran Status');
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
                        error_log('Veteranstatus Popup Save Error: ' . $dbError->getMessage());
                        $msgarray['error'] = $dbError->getMessage();
                    }
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->controllername = 'veteranstatus';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    /**
     * Displays the Edit Veteran Status form.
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
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/veteranstatus';
        $this->render('save');
    }

    /**
     * Persists a Veteran Status via AJAX JSON submission.
     *
     * @return void
     */
    public function saveAction()
    {
        try {
            $form    = new Default_Form_Veteranstatus();
            $request = $this->getRequest();

            if (!$request->isPost()) {
                $this->_helper->json(['result' => 'exception', 'message' => 'Invalid request method.']);
                return;
            }

            $this->_populateDropdowns($form);

            if ($form->isValid($request->getPost())) {
                $id        = (int)$request->getParam('id');
                $countryId = (int)$request->getParam('country_id');
                $code      = strtoupper(trim((string)$request->getParam('code')));
                $name      = trim((string)$request->getParam('name')));

                if ($this->_model->checkCompositeDuplicate('code', $code, $countryId, ($id > 0 ? $id : null))) {
                    $this->_helper->json(['code' => 'This status code already exists for the selected country.']);
                    return;
                }
                if ($this->_model->checkCompositeDuplicate('name', $name, $countryId, ($id > 0 ? $id : null))) {
                    $this->_helper->json(['name' => 'This veteran status name already exists for the selected country.']);
                    return;
                }

                $db = Zend_Db_Table::getDefaultAdapter();
                $startedTransaction = !$db->getConnection()->inTransaction();
                if ($startedTransaction) {
                    $db->beginTransaction();
                }

                try {
                    $effFrom = trim((string)$request->getParam('effective_from', ''));
                    $effTo   = trim((string)$request->getParam('effective_to', ''));
                    $descVal = trim((string)$request->getParam('description', ''));

                    $data = [
                        'country_id'     => $countryId,
                        'code'           => $code,
                        'name'           => $name,
                        'effective_from' => ($effFrom !== '') ? $effFrom : null,
                        'effective_to'   => ($effTo !== '') ? $effTo : null,
                        'description'    => ($descVal !== '') ? $descVal : null,
                        'isactive'       => (int)$request->getParam('isactive', 1)
                    ];

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $savedId    = $this->_model->saveRecord($data, $id);
                    $recordId   = ($id > 0) ? $id : $savedId;

                    $menuId = defined('VETERANSTATUS_MENU_ID') ? VETERANSTATUS_MENU_ID : 107;
                    sapp_Global::logManager($menuId, $actionFlag, $this->_loginUserId, $recordId);

                    if ($startedTransaction) {
                        $db->commit();
                    }

                    $msg = ($actionFlag == 1) ? 'Added' : 'Updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Veteran Status $msg successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTransaction && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Veteranstatus Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => $e->getMessage()]);
                }
            } else {
                $this->_helper->json($form->getMessages());
            }
        } catch (\Throwable $fatal) {
            error_log('Veteranstatus Save Fatal: ' . $fatal->getMessage());
            $this->_helper->json(['result' => 'exception', 'message' => $fatal->getMessage()]);
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Enforces the "Retired, never deleted" policy via AJAX.
     *
     * @return void
     */
    public function deleteAction()
    {
        $this->_helper->json([
            'msgtype' => 'error',
            'message' => 'Veteran statuses cannot be deleted under compliance policy. Please retire or deactivate the status instead.'
        ]);
    }

    /**
     * Toggles active/retired state via AJAX.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int)$this->getRequest()->getParam('id');
            $status = (int)$this->getRequest()->getParam('status');

            $this->_model->toggleStatus($id, $status);

            $menuId = defined('VETERANSTATUS_MENU_ID') ? VETERANSTATUS_MENU_ID : 107;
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
     * Populates Country jurisdiction dropdown (SSOT VI.12).
     *
     * @param Default_Form_Veteranstatus $form
     * @return void
     */
    private function _populateDropdowns(Default_Form_Veteranstatus $form)
    {
        $countryModel = new Default_Model_Country();
        $form->country_id->addMultiOption('', 'Select Country')
            ->addMultiOptions($countryModel->getPairs(true));
    }

    /**
     * Populates the Veteran Status form and configures read-only mode if requested.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Veteranstatus
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Veteranstatus();
        $this->_populateDropdowns($form);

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