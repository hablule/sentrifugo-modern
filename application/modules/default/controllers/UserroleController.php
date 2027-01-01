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
 * User Role Controller
 *
 * Manages CRUD, Card/Grid views, popup assignment, and status toggles
 * for `map_user_role`. Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_UserroleController extends Zend_Controller_Action
{
    protected $_loginUserId;
    protected $_loginuserGroup;
    protected $_loginuserRole;
    protected $_model;
    protected $_options;

    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Userrole();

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
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    public function indexAction()
    {
        try {
            $request = $this->getRequest();
            $session = new Zend_Session_Namespace('userrole_view_pref');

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
            $by      = (string)$request->getParam('by', 'userfullname');
            $perPage = ($dashboardcall === 'Yes')
                ? (int)$request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int)$request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'ASC';
                $by         = 'userfullname';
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
                $rows         = $this->_model->getAllUserRoles($limit, 0, $searchVal, $searchStr, $statusFilter);
                $totalRecords = $this->_model->getCardCount($searchVal, $searchStr, $statusFilter);

                $this->view->userroles      = $rows;
                $this->view->totalcount     = $totalRecords;
                $this->view->limit          = $limit;
                $this->view->offset         = $limit;
                $this->view->remainingcount = max(0, $totalRecords - count($rows));
            }

            $this->view->isactiveFilter = $isactiveParam;

            $this->view->viewType      = $viewType;
            $this->view->search_val    = $searchVal;
            $this->view->search_str    = $searchStr;
            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->menu_id       = $this->_getMenuId();
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/userrole';
        } catch (\Throwable $e) {
            error_log('Userrole Index Error: ' . $e->getMessage());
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
        $this->view->controllername = 'userrole';
        $this->view->menu_id        = $this->_getMenuId();
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/userrole';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    public function addAction()
    {
        $this->view->form          = $this->_prepareForm(null, false);
        $this->view->id            = 0;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/userrole';
        $this->render('save');
    }

    public function editAction()
    {
        $id = (int)$this->getRequest()->getParam('id', 0);
        $this->view->form          = $this->_prepareForm($id, false);
        $this->view->id            = $id;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/userrole';
        $this->render('save');
    }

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
            $this->_helper->json(['result' => 'exception', 'message' => 'Role assignment record not found.']);
            return;
        }

        $form = $this->_prepareForm(($id > 0 ? $id : null), false);
        if ($existing) {
            $form->getElement('user_id')->setRequired(false)->clearValidators();
        }

        if ($form->isValid($request->getPost())) {
            $userId = $existing ? (int)$existing['user_id'] : (int)$request->getParam('user_id');
            $roleId = (int)$request->getParam('role_id');

            if ($this->_model->checkUserRoleCombination($userId, $roleId, ($id > 0 ? $id : null))) {
                $this->_helper->json([
                    'role_id' => ['duplicate' => 'This user is already assigned to the selected role.'],
                ]);
                return;
            }

            $db        = Zend_Db_Table::getDefaultAdapter();
            $startedTx = !$db->getConnection()->inTransaction();
            if ($startedTx) {
                $db->beginTransaction();
            }

            try {
                $dateToRaw = trim((string)$request->getParam('dateto', ''));
                $descRaw   = trim((string)$request->getParam('description', ''));

                $data = [
                    'user_id'     => $userId,
                    'role_id'     => $roleId,
                    'datefrom'    => trim((string)$request->getParam('datefrom', '')),
                    'dateto'      => ($dateToRaw !== '') ? $dateToRaw : null,
                    'description' => ($descRaw !== '') ? $descRaw : null,
                    'isactive'    => (int)$request->getParam('isactive', 1),
                ];

                $actionFlag = ($id > 0) ? 2 : 1;
                $savedId    = $this->_model->saveRecord($data, ($id > 0 ? $id : null));
                $recordId   = ($id > 0) ? $id : (int)$savedId;

                sapp_Global::logManager($this->_getMenuId(), $actionFlag, $this->_loginUserId, $recordId);

                if ($startedTx) {
                    $db->commit();
                }

                $msg = ($actionFlag === 1) ? 'added' : 'updated';
                $this->_helper->flashMessenger->addMessage(['success' => "Role assignment $msg successfully."]);
                $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
            } catch (\Throwable $e) {
                if ($startedTx && $db->getConnection()->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Userrole Save Error: ' . $e->getMessage());
                $this->_helper->json(['result' => 'exception', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json($form->getMessages());
        }
    }

    public function adduserrolepopupAction()
    {
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $uid      = (int)$this->getRequest()->getParam('uid', 0);
        $form     = $this->_prepareForm(null, false);
        $msgarray = [];

        $form->setAction(BASE_URL . 'userrole/adduserrolepopup/uid/' . $uid);
        $form->getElement('submit')->setAttrib('onclick', null);
        if ($uid > 0) {
            $form->user_id->setValue($uid)->setAttrib('disabled', 'disabled');
        }

        if ($this->getRequest()->isPost()) {
            $post = $this->getRequest()->getPost();
            if ($uid > 0) {
                $post['user_id'] = $uid;
                $form->user_id->setRequired(false)->clearValidators();
            }

            if ($form->isValid($post)) {
                $targetUserId = ($uid > 0) ? $uid : (int)$post['user_id'];
                $targetRoleId = (int)$post['role_id'];

                if ($this->_model->checkUserRoleCombination($targetUserId, $targetRoleId)) {
                    $msgarray['role_id'] = 'This role is already assigned to this user.';
                } else {
                    $db        = Zend_Db_Table::getDefaultAdapter();
                    $startedTx = !$db->getConnection()->inTransaction();
                    if ($startedTx) {
                        $db->beginTransaction();
                    }
                    try {
                        $dateToRaw = trim((string)($post['dateto'] ?? ''));
                        $newId = (int)$this->_model->saveRecord([
                            'user_id'     => $targetUserId,
                            'role_id'     => $targetRoleId,
                            'datefrom'    => trim((string)$post['datefrom']),
                            'dateto'      => ($dateToRaw !== '') ? $dateToRaw : null,
                            'description' => trim((string)($post['description'] ?? '')) ?: null,
                            'isactive'    => (int)($post['isactive'] ?? 1),
                        ]);
                        sapp_Global::logManager($this->_getMenuId(), 1, $this->_loginUserId, $newId);
                        if ($startedTx) {
                            $db->commit();
                        }
                        $this->view->eventact = 'added';
                        $this->view->popup    = 'close';
                    } catch (\Throwable $e) {
                        if ($startedTx && $db->getConnection()->inTransaction()) {
                            $db->rollBack();
                        }
                        $msgarray['error'] = $e->getMessage();
                    }
                }
            } else {
                foreach ($form->getMessages() as $k => $v) {
                    $msgarray[$k] = current($v);
                }
            }
        }

        $this->view->msgarray      = $msgarray;
        $this->view->userrole_form = $form;
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    public function deleteAction()
    {
        $id = (int)$this->getRequest()->getParam('objid', 0);
        if ($id > 0) {
            try {
                $this->_model->deleteRecord($id);
                sapp_Global::logManager($this->_getMenuId(), 3, $this->_loginUserId, $id);
                $this->_helper->json(['msgtype' => 'success', 'message' => 'Assignment deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid request.']);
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
            error_log('Userrole Toggle Status Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: AJAX & INTERNAL HELPERS
     * ================================================================================= */

    public function getmoreuserrolesAction()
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
        $rows = $this->_model->getAllUserRoles($limit, $offset, $searchVal, $searchStr, $statusFilter);

        $this->view->userroles      = $rows;
        $this->view->remainingcount = max(0, $countRemaining - count($rows));
        $this->view->isactiveFilter = $isactiveParam;

        echo $this->view->render('userrole/getmoreuserroles.phtml');
    }

    private function _getMenuId()
    {
        if (defined('USERROLE_MENU_ID')) {
            return (int)USERROLE_MENU_ID;
        }
        return defined('USERROLE') ? (int)USERROLE : 368;
    }

    private function _prepareForm($id = null, $readonly = false)
    {
        $form      = new Default_Form_Userrole();
        $userPairs = (new Default_Model_User())->getPairs(true);
        $form->user_id->addMultiOption('', 'Select System User')->addMultiOptions($userPairs);

        $rolesList = (new Default_Model_Roles())->getRolesList('', false, false);
        $rolePairs = [];
        foreach ($rolesList as $r) {
            $rolePairs[(int)$r['id']] = $r['name'];
        }
        $form->role_id->addMultiOption('', 'Select Role')->addMultiOptions($rolePairs);

        if (!empty($id)) {
            $record = $this->_model->getRecordById((int)$id);
            if ($record) {
                $form->populate($record);
                $form->getElement('submit')->setLabel('Update');
                if (!$readonly) {
                    $form->user_id->setAttrib('disabled', 'disabled');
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
