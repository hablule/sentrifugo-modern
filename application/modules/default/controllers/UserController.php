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
 * System User Controller
 *
 * Manages CRUD, Card/Grid directory views, popup creation, and status toggles
 * for system user accounts (`main_user`).
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_UserController extends Zend_Controller_Action
{
    protected $_loginUserId;
    protected $_loginuserGroup;
    protected $_loginuserRole;
    protected $_model;
    protected $_options;

    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE (Alphabetical)
     * ================================================================================= */

    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_User();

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

    public function indexAction()
    {
        try {
            $request = $this->getRequest();
            $session = new Zend_Session_Namespace('user_view_pref');

            $requestedView = $request->getParam('view_type');
            if ($requestedView === 'card' || $requestedView === 'grid') {
                $session->view_type = $requestedView;
            }
            $viewType = $session->view_type ?? 'card';

            $call = (string)$request->getParam('call', '');
            if ($call === 'ajaxcall') {
                $this->_helper->layout->disableLayout();
                $viewType = 'grid';
            }

            $searchData    = (string)$request->getParam('searchData', '');
            $refresh       = (string)$request->getParam('refresh', '');
            $dashboardcall = $request->getParam('dashboardcall');
            $page          = (int)$request->getParam('page', 1);

            $sort    = (string)$request->getParam('sort', 'ASC');
            $by      = (string)$request->getParam('by', 'username');
            $perPage = ($dashboardcall === 'Yes')
                ? (int)$request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int)$request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'ASC';
                $by         = 'username';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall);

            $searchVal = $request->getParam('search_val', null);
            $searchStr = $request->getParam('search_str', null);

            $isactiveParam = (string)$request->getParam('isactive', '1');
            if (!in_array($isactiveParam, ['1', '0', 'all'], true)) {
                $isactiveParam = '1';
            }
            $statusFilter = ($isactiveParam === 'all') ? null : (int)$isactiveParam;

            if ($viewType === 'card' && $call !== 'ajaxcall') {
                $limit        = defined('LIMIT') ? (int)LIMIT : 20;
                $users        = $this->_model->getAllData('ASC', 'username', $limit, 0, $searchVal, $searchStr, $statusFilter);
                $totalRecords = $this->_model->getCardCount($searchVal, $searchStr, $statusFilter);

                $this->view->users          = $users;
                $this->view->totalcount     = $totalRecords;
                $this->view->limit          = $limit;
                $this->view->offset         = $limit;
                $this->view->remainingcount = max(0, $totalRecords - count($users));
            }

            $this->view->isactiveFilter = $isactiveParam;

            $this->view->viewType      = $viewType;
            $this->view->search_val    = $searchVal;
            $this->view->search_str    = $searchStr;
            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->menu_id       = $this->_getMenuId();
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/user';
        } catch (\Throwable $e) {
            error_log('User Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    public function viewAction()
    {
        $id = (int)$this->getRequest()->getParam('id', 0);
        $this->view->form           = $this->_prepareForm($id, true);
        $this->view->id             = $id;
        $this->view->controllername = 'user';
        $this->view->menu_id        = $this->_getMenuId();
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/user';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    public function addAction()
    {
        $this->view->form          = $this->_prepareForm(null, false);
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/user';
        $this->render('save');
    }

    public function addpopupAction()
    {
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $form = $this->_prepareForm(null, false);
        $form->setAction(BASE_URL . 'user/addpopup');
        $form->getElement('submit')->setAttrib('onclick', null);

        $request = $this->getRequest();
        $msgarray = [];
        $this->view->popup = '';

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $pwd = (string)$request->getParam('password', '');
                $cnf = (string)$request->getParam('confirmpassword', '');
                if ($pwd !== $cnf) {
                    $msgarray['confirmpassword'] = 'Passwords do not match.';
                } else {
                    $db = Zend_Db_Table::getDefaultAdapter();
                    $startedTx = !$db->getConnection()->inTransaction();
                    if ($startedTx) {
                        $db->beginTransaction();
                    }

                    try {
                        $data  = $this->_buildSavePayload($request);
                        $newId = (int)$this->_model->saveRecord($data);

                        sapp_Global::logManager($this->_getMenuId(), 1, $this->_loginUserId, $newId);
                        if ($startedTx) {
                            $db->commit();
                        }

                        if (!empty($data['emailaddress']) && $pwd !== '') {
                            $this->_sendWelcomeEmail($data['username'], $data['emailaddress'], $pwd, $data['code']);
                        }

                        $activeRecords = $this->_model->getPairs(true);
                        $optionsHtml   = '';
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
                        error_log('User AddPopup Error: ' . $dbError->getMessage());
                        $msgarray['error'] = $dbError->getMessage();
                    }
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->controllername = 'user';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    public function editAction()
    {
        $id = (int)$this->getRequest()->getParam('id', 0);
        $this->view->form          = $this->_prepareForm($id, false);
        $this->view->id            = $id;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/user';
        $this->render('save');
    }

    public function saveAction()
    {
        $request = $this->getRequest();
        if (!$request->isPost()) {
            $this->_helper->json(['result' => 'exception', 'message' => 'Invalid request method.']);
            return;
        }

        $id   = (int)$request->getParam('id', 0);
        $form = $this->_prepareForm(($id > 0 ? $id : null), false);

        if ($form->isValid($request->getPost())) {
            $pwd = (string)$request->getParam('password', '');
            $cnf = (string)$request->getParam('confirmpassword', '');
            if ($pwd !== '' && $pwd !== $cnf) {
                $this->_helper->json(['confirmpassword' => ['notMatch' => 'Passwords do not match.']]);
                return;
            }

            $db        = Zend_Db_Table::getDefaultAdapter();
            $startedTx = !$db->getConnection()->inTransaction();
            if ($startedTx) {
                $db->beginTransaction();
            }

            try {
                $data       = $this->_buildSavePayload($request, $id);
                $actionFlag = ($id > 0) ? 2 : 1;
                $savedId    = $this->_model->saveRecord($data, ($id > 0 ? $id : null));
                $recordId   = ($id > 0) ? $id : (int)$savedId;

                sapp_Global::logManager($this->_getMenuId(), $actionFlag, $this->_loginUserId, $recordId);

                if ($startedTx) {
                    $db->commit();
                }

                if ($actionFlag === 1 && !empty($data['emailaddress']) && $pwd !== '') {
                    $this->_sendWelcomeEmail($data['username'], $data['emailaddress'], $pwd, $data['code']);
                }

                $msg = ($actionFlag === 1) ? 'added' : 'updated';
                $this->_helper->flashMessenger->addMessage(['success' => "User $msg successfully."]);
                $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
            } catch (\Throwable $e) {
                if ($startedTx && $db->getConnection()->inTransaction()) {
                    $db->rollBack();
                }
                error_log('User Save Error: ' . $e->getMessage());
                $this->_helper->json(['result' => 'exception', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json($form->getMessages());
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    public function deleteAction()
    {
        $id = (int)($this->getRequest()->getParam('objid') ?: $this->getRequest()->getParam('id', 0));
        if ($id > 0) {
            try {
                $this->_model->deleteRecord($id);
                sapp_Global::logManager($this->_getMenuId(), 3, $this->_loginUserId, $id);
                $this->_helper->json(['msgtype' => 'success', 'message' => 'User deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int)$this->getRequest()->getParam('id', 0);
            $status = (int)$this->getRequest()->getParam('status', 0);

            $this->_model->toggleStatus($id, $status);
            sapp_Global::logManager($this->_getMenuId(), 4, $this->_loginUserId, $id);
            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('User Toggle Status Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: AJAX & INTERNAL HELPERS (Alphabetical)
     * ================================================================================= */

    public function getmoreusersAction()
    {
        $this->_helper->layout->disableLayout();
        $this->_helper->viewRenderer->setNoRender(true);
        $request = $this->getRequest();

        $limit          = (int)$request->getParam('limit', defined('LIMIT') ? LIMIT : 20);
        $offset         = (int)$request->getParam('offset', 0);
        $countRemaining = (int)$request->getParam('count_remaining', 0);
        $searchVal      = $request->getParam('search_val', null);
        $searchStr      = $request->getParam('search_str', null);

        $isactiveParam = (string)$request->getParam('isactive', '1');
        $statusFilter  = ($isactiveParam === 'all') ? null : ((int)$isactiveParam === 0 ? 0 : 1);
        $rows = $this->_model->getAllData('ASC', 'username', $limit, $offset, $searchVal, $searchStr, $statusFilter);

        $this->view->users          = $rows;
        $this->view->remainingcount = max(0, $countRemaining - count($rows));
        $this->view->isactiveFilter = $isactiveParam;

        echo $this->view->render('user/getmoreusers.phtml');
    }

    private function _buildSavePayload(Zend_Controller_Request_Abstract $request, $id = 0)
    {
        $empRaw   = trim((string)$request->getParam('employee_id', ''));
        $emailRaw = strtolower(trim((string)$request->getParam('emailaddress', '')));
        $ldapRaw  = trim((string)$request->getParam('ldapUserName', ''));
        $descRaw  = trim((string)$request->getParam('description', ''));
        $pwd      = (string)$request->getParam('password', '');
        $empId    = ($empRaw !== '' && (int)$empRaw > 0) ? (int)$empRaw : null;

        if ($empId !== null && $emailRaw === '') {
            $empRow = (new Default_Model_Employee())->getRecordById($empId);
            if ($empRow && !empty($empRow['primary_work_email'])) {
                $emailRaw = strtolower(trim((string)$empRow['primary_work_email']));
            }
        }

        $data = [
            'code'         => trim((string)$request->getParam('code', '')),
            'username'     => trim((string)$request->getParam('username', '')),
            'emailaddress' => ($emailRaw !== '') ? $emailRaw : null,
            'employee_id'  => $empId,
            'ldapUserName' => ($ldapRaw !== '') ? $ldapRaw : null,
            'is_ldap_user' => (int)$request->getParam('is_ldap_user', 0),
            'emptemplock'  => (int)$request->getParam('emptemplock', 0),
            'themes'       => trim((string)$request->getParam('themes', 'default')) ?: 'default',
            'description'  => ($descRaw !== '') ? $descRaw : null,
            'isactive'     => (int)$request->getParam('isactive', 1),
        ];

        if ($pwd !== '') {
            $data['emppassword'] = password_hash($pwd, PASSWORD_DEFAULT);
        }
        if ((int)$id === 0) {
            $data['userstatus'] = 'old';
        }

        return $data;
    }

    private function _getMenuId()
    {
        if (defined('USER_MENU_ID')) {
            return (int)USER_MENU_ID;
        }
        return defined('USER') ? (int)USER : 305;
    }

    private function _prepareForm($id = null, $readonly = false)
    {
        $form     = new Default_Form_User();
        $empPairs = (new Default_Model_Employee())->getPairs(true);
        $form->employee_id->addMultiOption('', 'None (External / System User)')->addMultiOptions($empPairs);

        if (!empty($id)) {
            $data = $this->_model->getRecordById((int)$id);
            if ($data) {
                $form->getElement('password')->setRequired(false)->clearValidators();
                $form->getElement('confirmpassword')->setRequired(false)->clearValidators();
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
            $form->removeElement('password');
            $form->removeElement('confirmpassword');
        }

        return $form;
    }

    /**
     * Send welcome email with login credentials safely without corrupting AJAX JSON buffers.
     *
     * @param string $username
     * @param string $email
     * @param string $password
     * @param string $userCode
     * @return void
     */
    private function _sendWelcomeEmail($username, $email, $password, $userCode = '')
    {
        if (empty($email)) {
            return;
        }

        try {
            ob_start();
            $baseUrl        = DOMAIN;
            $view           = $this->getHelper('ViewRenderer')->view;
            $view->emp_name = $username;
            $view->password = $password;
            $view->emp_id   = $userCode ?: $username;
            $view->base_url = rtrim($baseUrl, '/');

            $text = $view->render('mailtemplates/newpassword.phtml');
            ob_end_clean();

            sapp_Global::_sendEmail([
                'subject' => APPLICATION_NAME . ': Login Credentials',
                'header'  => 'Greetings from Sentrifugo',
                'toEmail' => $email,
                'toName'  => $username,
                'message' => $text,
            ]);
        } catch (\Throwable $e) {
            if (ob_get_level()) {
                ob_end_clean();
            }
            error_log('User Welcome Email Notice: ' . $e->getMessage());
        }
    }
}
