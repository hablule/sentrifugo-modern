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
 * Employee Bank Account Controller
 *
 * Manages CRUD and DataGrid workflows for main_emp_bank_account.
 * Designed for both standalone ledger and Employee UI tab integration.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmpbankaccountController extends Zend_Controller_Action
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
        $this->_model   = new Default_Model_Empbankaccount();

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
     * Renders the Employee Bank Account DataGrid (global or employee-scoped).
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

            $empId         = (int)$request->getParam('emp_id', 0);
            $searchData    = (string)$request->getParam('searchData', '');
            $refresh       = $request->getParam('refresh');
            $dashboardcall = $request->getParam('dashboradcall');
            $page          = (int)$request->getParam('page', 1);

            $sort    = $request->getParam('sort', 'ASC');
            $by      = $request->getParam('by', 'employee_name');
            $perPage = ($dashboardcall === 'Yes')
                ? (int)$request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int)$request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'ASC';
                $by         = 'employee_name';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall, $empId);

            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->empId         = $empId;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->menu_id       = defined('EMPBANKACCOUNT_MENU_ID') ? EMPBANKACCOUNT_MENU_ID : 430;
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empbankaccount';
        } catch (\Throwable $e) {
            error_log('Empbankaccount Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Displays a read-only Employee Bank Account record.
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
        $this->view->controllername = 'empbankaccount';
        $this->view->menu_id        = defined('EMPBANKACCOUNT_MENU_ID') ? EMPBANKACCOUNT_MENU_ID : 430;
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empbankaccount';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Displays the form for adding a new Employee Bank Account.
     *
     * @return void
     */
    public function addAction()
    {
        $empId = (int)$this->getRequest()->getParam('emp_id', 0);
        $this->view->form          = $this->_prepareForm(null, false, $empId);
        $this->view->empId         = $empId;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empbankaccount';
        $this->render('save');
    }

    /**
     * Displays the form for editing an existing Employee Bank Account.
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
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empbankaccount';
        $this->render('save');
    }

    /**
     * Validates and persists Employee Bank Account records via JSON AJAX.
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = new Default_Form_Empbankaccount();
        $request = $this->getRequest();

        if ($request->isPost()) {
            $id             = (int)$request->getParam('id');
            $existingRecord = ($id > 0) ? $this->_model->getRecordById($id) : null;
            $empIdParam     = (int)$request->getParam('emp_id_context', 0);

            $this->_populateDropdowns($form);

            $employeeId = ($id > 0 && $existingRecord)
                ? (int)$existingRecord['employee_id']
                : (($empIdParam > 0) ? $empIdParam : (int)$request->getParam('employee_id'));

            // SSOT V.12: Bypass required validation when employee_id is locked
            if (($id > 0 && $existingRecord) || $empIdParam > 0) {
                $form->getElement('employee_id')->setRequired(false)->clearValidators();
            }

            if ($form->isValid($request->getPost())) {
                $bankId        = (int)$request->getParam('bank_id');
                $accountNumber = trim((string)$request->getParam('account_number'));

                if ($this->_model->checkDuplicate('account_number', $accountNumber, $id, $employeeId, $bankId)) {
                    $form->getElement('account_number')->addError('This account number is already registered for the selected employee and bank.');
                    $this->_helper->json($form->getMessages());
                    return;
                }

                $db = Zend_Db_Table::getDefaultAdapter();
                $startedTransaction = false;
                if (!$db->getConnection()->inTransaction()) {
                    $db->beginTransaction();
                    $startedTransaction = true;
                }

                try {
                    $holderName = trim((string)$request->getParam('account_holder_name'));
                    $bban       = strtoupper(trim((string)$request->getParam('bban')));
                    $iban       = strtoupper(preg_replace('/\s+/', '', trim((string)$request->getParam('iban'))));

                    $data = [
                        'bank_id'              => $bankId,
                        'bank_account_type_id' => (int)$request->getParam('bank_account_type_id'),
                        'account_holder_name'  => ($holderName !== '') ? $holderName : null,
                        'account_number'       => $accountNumber,
                        'bban'                 => ($bban !== '') ? $bban : null,
                        'iban'                 => ($iban !== '') ? $iban : null,
                        'is_default'           => (int)$request->getParam('is_default', 0),
                        'description'          => trim((string)$request->getParam('description')),
                        'isactive'             => (int)$request->getParam('isactive', 1)
                    ];

                    if ($id === 0) {
                        $data['employee_id'] = $employeeId;
                    }

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $savedId    = $this->_model->saveRecord($data, $id > 0 ? $id : null);
                    $recordId   = ($id > 0) ? $id : $savedId;

                    $menuId = defined('EMPBANKACCOUNT_MENU_ID') ? EMPBANKACCOUNT_MENU_ID : 430;
                    sapp_Global::logManager($menuId, $actionFlag, $this->_loginUserId, $recordId);

                    if ($startedTransaction) {
                        $db->commit();
                    }

                    $msg = ($actionFlag === 1) ? 'added' : 'updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Employee Bank Account $msg successfully."]);

                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTransaction) {
                        $db->rollBack();
                    }
                    error_log('Empbankaccount Save Error: ' . $e->getMessage());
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
     * Soft-deletes an Employee Bank Account record via AJAX.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int)$this->getRequest()->getParam('objid');
        if ($id) {
            try {
                $this->_model->deleteRecord($id);

                $menuId = defined('EMPBANKACCOUNT_MENU_ID') ? EMPBANKACCOUNT_MENU_ID : 430;
                sapp_Global::logManager($menuId, 3, $this->_loginUserId, $id);

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Employee Bank Account deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggles the active/inactive status of an Employee Bank Account via AJAX.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int)$this->getRequest()->getParam('id');
            $status = (int)$this->getRequest()->getParam('status');

            $this->_model->toggleStatus($id, $status);

            $menuId = defined('EMPBANKACCOUNT_MENU_ID') ? EMPBANKACCOUNT_MENU_ID : 430;
            sapp_Global::logManager($menuId, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Empbankaccount Status Toggle Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Populates lookup dropdowns from parent models.
     *
     * @param Default_Form_Empbankaccount $form
     * @return void
     */
    private function _populateDropdowns(Default_Form_Empbankaccount $form)
    {
        $bankModel = new Default_Model_Bank();
        $typeModel = new Default_Model_Bankaccounttype();

        $form->employee_id->addMultiOptions($this->_model->getEmployeePairs());
        $form->bank_id->addMultiOptions($bankModel->getPairs(true));
        $form->bank_account_type_id->addMultiOptions($typeModel->getPairs(true));
    }

    /**
     * Prepares and populates the form for Add, Edit, or View mode.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @param int      $empId
     * @return Default_Form_Empbankaccount
     */
    private function _prepareForm($id = null, $readonly = false, $empId = 0)
    {
        $form = new Default_Form_Empbankaccount();
        $this->_populateDropdowns($form);

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
                $form->populate($data);
                $form->getElement('submit')->setLabel('Update');
                if (!$readonly) {
                    $form->getElement('employee_id')->setAttrib('disabled', 'disabled');
                }
            }
        } elseif ($empId > 0) {
            $form->employee_id->setValue($empId)->setAttrib('disabled', 'disabled');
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
