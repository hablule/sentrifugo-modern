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
 * Employee Emergency Contact Controller
 *
 * Manages CRUD, DataGrid, status toggling, and Employee Profile context routing
 * for `main_emp_emergency_contact`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmpemergencycontactController extends Zend_Controller_Action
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
     * Initialize controller model and authenticated user ACL context.
     *
     * @return void
     */
    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Empemergencycontact();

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
     * Render the Employee Emergency Contacts DataGrid.
     *
     * @return void
     */
    public function indexAction()
    {
        try {
            $request    = $this->getRequest();
            $call       = (string)$request->getParam('call', '');
            $employeeId = (int)$request->getParam('employee_id', 0);
            if ($call === 'ajaxcall') {
                $this->_helper->layout->disableLayout();
            }

            $searchData    = (string)$request->getParam('searchData', '');
            $refresh       = (string)$request->getParam('refresh', '');
            $dashboardcall = $request->getParam('dashboardcall');
            $page          = (int)$request->getParam('page', 1);

            $sort    = (string)$request->getParam('sort', 'ASC');
            $by      = (string)$request->getParam('by', 'employee_name');
            $perPage = ($dashboardcall === 'Yes')
                ? (int)$request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int)$request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'ASC';
                $by         = 'employee_name';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid(
                $sort,
                $by,
                $perPage,
                $page,
                rtrim($searchData, ','),
                $call,
                $dashboardcall,
                ($employeeId > 0 ? $employeeId : null)
            );

            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->menu_id       = $this->_getMenuId();
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empemergencycontact';
        } catch (\Throwable $e) {
            error_log('Empemergencycontact Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Render read-only Employee Emergency Contact view with employee's complete contact list.
     *
     * @return void
     */
    public function viewAction()
    {
        $id   = (int)$this->getRequest()->getParam('id', 0);
        $row  = ($id > 0) ? $this->_model->getRecordById($id) : null;
        $form = $this->_prepareForm($id, true);

        if (!$row) {
            $this->view->nodata = true;
        } else {
            $this->view->history = $this->_model->getByEmployee((int)$row['employee_id'], false);
        }

        $this->view->form           = $form;
        $this->view->id             = $id;
        $this->view->controllername = 'empemergencycontact';
        $this->view->menu_id        = $this->_getMenuId();
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empemergencycontact';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    /**
     * Render Create Employee Emergency Contact form (supports /employee_id/[id] prefill).
     *
     * @return void
     */
    public function addAction()
    {
        $prefillEmpId = (int)$this->getRequest()->getParam('employee_id', 0);
        $form         = $this->_prepareForm(null, false);

        if ($prefillEmpId > 0 && $form->employee_id->getMultiOption($prefillEmpId)) {
            $form->employee_id->setValue($prefillEmpId);
        }

        $this->view->form          = $form;
        $this->view->returnEmpId   = $prefillEmpId;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empemergencycontact';
        $this->render('save');
    }

    /**
     * Render Edit Employee Emergency Contact form (locks employee identity per SSOT V.12).
     *
     * @return void
     */
    public function editAction()
    {
        $id = (int)$this->getRequest()->getParam('id', 0);
        if ($id <= 0) {
            $this->addAction();
            return;
        }

        $row = $this->_model->getRecordById($id);
        if (!$row) {
            $this->_helper->flashMessenger->addMessage(['error' => 'Emergency Contact record not found.']);
            $this->_redirect('empemergencycontact');
            return;
        }

        $this->view->form          = $this->_prepareForm($id, false);
        $this->view->id            = $id;
        $this->view->returnEmpId   = (int)$this->getRequest()->getParam('return_emp_id', 0);
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empemergencycontact';
        $this->render('save');
    }

    /**
     * Persist Employee Emergency Contact creation or update via strict JSON contract.
     *
     * @return void
     */
    public function saveAction()
    {
        $request = $this->getRequest();
        if (!$request->isPost()) {
            $this->_helper->json(['result' => 'exception', 'message' => 'Invalid request method.']);
            return;
        }

        $id       = (int)$request->getParam('id', 0);
        $existing = ($id > 0) ? $this->_model->getRecordById($id) : null;
        if ($id > 0 && !$existing) {
            $this->_helper->json(['result' => 'exception', 'message' => 'Emergency Contact record not found.']);
            return;
        }

        $form = new Default_Form_Empemergencycontact();
        $this->_populateDropdowns($form);

        if ($existing) {
            $form->getElement('employee_id')->setRequired(false)->clearValidators();
        }

        if ($form->isValid($request->getPost())) {
            $employeeId = $existing ? (int)$existing['employee_id'] : (int)$request->getParam('employee_id');

            $db = Zend_Db_Table::getDefaultAdapter();
            $startedTx = false;
            if (!$db->getConnection()->inTransaction()) {
                $db->beginTransaction();
                $startedTx = true;
            }

            try {
                $secPhone = trim((string)$request->getParam('secondary_phone', ''));
                $emailRaw = strtolower(trim((string)$request->getParam('email', '')));
                $addrRaw  = trim((string)$request->getParam('address', ''));
                $descRaw  = trim((string)$request->getParam('description', ''));

                $data = [
                    'employee_id'     => $employeeId,
                    'contact_name'    => trim((string)$request->getParam('contact_name', '')),
                    'relationship_id' => (int)$request->getParam('relationship_id'),
                    'primary_phone'   => trim((string)$request->getParam('primary_phone', '')),
                    'secondary_phone' => ($secPhone !== '') ? $secPhone : null,
                    'email'           => ($emailRaw !== '') ? $emailRaw : null,
                    'address'         => ($addrRaw !== '') ? $addrRaw : null,
                    'priority_order'  => (int)$request->getParam('priority_order', 1),
                    'is_primary'      => (int)$request->getParam('is_primary', 0),
                    'description'     => ($descRaw !== '') ? $descRaw : null,
                    'isactive'        => (int)$request->getParam('isactive', 1),
                ];

                $actionFlag = ($id > 0) ? 2 : 1;
                $savedId    = $this->_model->saveRecord($data, ($id > 0 ? $id : null));
                $recordId   = ($id > 0) ? $id : (int)$savedId;

                sapp_Global::logManager($this->_getMenuId(), $actionFlag, $this->_loginUserId, $recordId);

                if ($startedTx) {
                    $db->commit();
                }

                $msg = ($actionFlag === 1) ? 'added' : 'updated';
                $this->_helper->flashMessenger->addMessage(['success' => "Emergency Contact $msg successfully."]);
                $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
            } catch (\Throwable $e) {
                if ($startedTx && $db->getConnection()->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Empemergencycontact Save Error: ' . $e->getMessage());
                $this->_helper->json(['result' => 'exception', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json($form->getMessages());
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete an Emergency Contact record via AJAX.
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
                $this->_helper->json(['msgtype' => 'success', 'message' => 'Emergency Contact deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggle active/inactive status via AJAX.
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
            error_log('Empemergencycontact Toggle Status Error: ' . $e->getMessage());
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
        return defined('EMPEMERGENCYCONTACT_MENU_ID') ? (int)EMPEMERGENCYCONTACT_MENU_ID : 436;
    }

    /**
     * Populate Employee and Relationship dropdowns using native getPairs() (SSOT VI.12).
     *
     * @param Default_Form_Empemergencycontact $form
     * @return void
     */
    private function _populateDropdowns(Default_Form_Empemergencycontact $form)
    {
        $empPairs = (new Default_Model_Employee())->getPairs(true);
        $form->employee_id->addMultiOption('', 'Select Employee')->addMultiOptions($empPairs);

        $relPairs = (new Default_Model_Relationship())->getPairs(true);
        $form->relationship_id->addMultiOption('', 'Select Relationship')->addMultiOptions($relPairs);
    }

    /**
     * Prepare and populate Employee Emergency Contact form.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Empemergencycontact
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Empemergencycontact();
        $this->_populateDropdowns($form);

        if (!empty($id)) {
            $data = $this->_model->getRecordById((int)$id);
            if ($data) {
                $form->populate($data);
                $form->getElement('submit')->setLabel('Update');
                if (!$readonly) {
                    $form->getElement('employee_id')->setAttrib('disabled', 'disabled');
                }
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
