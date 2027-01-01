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
 * External User Management Controller
 *
 * Manages external/agency user accounts (`main_user` where `employee_id IS NULL`)
 * and their primary role mappings in `map_user_role`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_UsermanagementController extends Zend_Controller_Action
{
    private $_options;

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
        $ajaxContext->addActionContext('getmailofuser', 'json')
            ->addActionContext('saveupdate', 'json')
            ->addActionContext('delete', 'json')
            ->initContext();
    }

    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
    }

    public static function getTableName()
    {
        return (new Default_Model_Usermanagement())->getTableName();
    }

    public function indexAction()
    {
        try {
            $userModel     = new Default_Model_Usermanagement();
            $call          = (string)$this->_getParam('call', '');
            if ($call === 'ajaxcall') {
                $this->_helper->layout->disableLayout();
            }

            $refresh       = (string)$this->_getParam('refresh', '');
            $dashboardcall = $this->_getParam('dashboardcall');
            $perPage       = ($dashboardcall === 'Yes')
                ? (int)$this->_getParam('per_page', DASHBOARD_PERPAGE)
                : (int)$this->_getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'DESC';
                $by         = 'u.modifieddate';
                $pageNo     = 1;
                $searchData = '';
            } else {
                $sort       = (string)$this->_getParam('sort', 'DESC');
                $by         = (string)$this->_getParam('by', 'u.modifieddate');
                $pageNo     = (int)$this->_getParam('page', 1);
                $searchData = (string)$this->_getParam('searchData', '');
            }

            $this->view->dataArray     = $userModel->getGrid($sort, $by, $perPage, $pageNo, $searchData, $call, $dashboardcall);
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/usermanagement';
        } catch (\Throwable $th) {
            error_log('Usermanagement Index Error: ' . $th->getMessage());
        }
    }

    public function viewAction()
    {
        $userModel         = new Default_Model_Usermanagement();
        $roleModel         = new Default_Model_Roles();
        $identityCodeModel = new Default_Model_Identitycodes();
        $identityCodes     = $identityCodeModel->getIdentitycodesRecord()[0] ?? [];
        $id                = abs((int)$this->getRequest()->getParam('id', 0));

        $form = new Default_Form_Usermanagement();
        $form->removeElement('submit');
        foreach ($form->getElements() as $el) {
            $el->setAttrib('disabled', 'disabled');
        }

        if ($id > 0) {
            $data = $userModel->getUserDataById($id);
            if ($data && (int)($data['emprole'] ?? 0) !== 1) {
                $rolesArr = $roleModel->getRolesListForUsers($id);
                $form->emprole->addMultiOptions(['' => 'Select Role'] + $rolesArr);
                $form->populate($data);

                $bgPrefix  = $identityCodes['backgroundagency_code'] ?? 'BGA';
                $usrPrefix = $identityCodes['users_code'] ?? 'USR';
                $identityArr = [
                    $bgPrefix  => "Background Agency ($bgPrefix)",
                    $usrPrefix => "Users ($usrPrefix)",
                ];
                $idArr = preg_split('/(?=\d)/', (string)$data['code'], 2);
                $form->employeeId->setValue($identityArr[$idArr[0] ?? ''] ?? $data['code']);

                if (!empty($data['emprole'])) {
                    $roleName = $roleModel->getRoleDataById($data['emprole']);
                    if (!empty($roleName)) {
                        $data['emprole'] = $roleName['rolename'];
                    }
                }

                $this->view->controllername = 'usermanagement';
                $this->view->id             = $id;
                $this->view->form           = $form;
                $this->view->data           = $data;
                $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/usermanagement';
                return;
            }
        }

        $this->view->nodata = 'nodata';
    }

    public function editAction()
    {
        $popConfigPermission = [];
        $userModel           = new Default_Model_Usermanagement();
        $roleModel           = new Default_Model_Roles();
        $identityCodeModel   = new Default_Model_Identitycodes();
        $identityCodes       = $identityCodeModel->getIdentitycodesRecord()[0] ?? [];
        $id                  = (int)$this->getRequest()->getParam('id', 0);

        $auth           = Zend_Auth::getInstance();
        $loginGroupId   = $auth->hasIdentity() ? $auth->getStorage()->read()->group_id : 0;
        $loginRoleId    = $auth->hasIdentity() ? $auth->getStorage()->read()->emprole : 0;
        if (sapp_Global::_checkprivileges(IDENTITYCODES, $loginGroupId, $loginRoleId, 'edit') === 'Yes') {
            $popConfigPermission[] = 'identitycodes';
        }
        $this->view->popConfigPermission = $popConfigPermission;

        $form        = new Default_Form_Usermanagement();
        $rolesArr    = $roleModel->getRolesListForUsers('');
        $form->emprole->addMultiOptions(['' => 'Select Role'] + $rolesArr);

        $usrPrefix = $identityCodes['users_code'] ?? '';
        $bgPrefix  = $identityCodes['backgroundagency_code'] ?? '';
        $identityArr = [];
        if ($usrPrefix !== '') {
            $identityArr[$usrPrefix] = "Users ($usrPrefix)";
        }
        $form->employeeId->addMultiOptions($identityArr);

        if ($id > 0) {
            $form->submit->setLabel('Update');
            $data = $userModel->getUserDataById($id);
            if ($data) {
                if (!empty($data['employee_id'])) {
                    $this->_redirect('/employee/edit/id/' . (int)$data['employee_id']);
                    return;
                }
                $form->populate($data);
                $this->view->data = $data;
                if ($bgPrefix !== '') {
                    $identityArr[$bgPrefix] = "Background Agency ($bgPrefix)";
                }
                $idArr = preg_split('/(?=\d)/', (string)$data['code'], 2);
                $empIDSetVal = $identityArr[$idArr[0] ?? ''] ?? '';
                $form->employeeId->setValue($empIDSetVal);
            } else {
                $this->view->nodata = 'nodata';
            }
        }

        
        $this->view->messages      = $this->_helper->flashMessenger->getMessages();
        $this->view->form          = $form;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/usermanagement';
    }

    public function saveupdateAction()
    {
        $auth        = Zend_Auth::getInstance();
        $loginUserId = $auth->hasIdentity() ? (int)$auth->getStorage()->read()->id : 0;
        $request     = $this->getRequest();

        if (!$request->isPost()) {
            $this->_helper->json(['result' => 'exception', 'message' => 'Invalid request method.']);
            return;
        }

        $userForm        = new Default_Form_Usermanagement();
        $userModel       = new Default_Model_Usermanagement();
        $agencyListModel = new Default_Model_Agencylist();
        $roleModel       = new Default_Model_Userrole();

        if (!$userForm->isValid($request->getPost())) {
            $this->_helper->json($userForm->getMessages());
            return;
        }

        $id           = (int)$request->getParam('id', 0);
        $prefixCode   = trim((string)$request->getParam('employeeId', 'USR'));
        $username     = trim((string)$request->getParam('username', ''));
        $emailaddress = strtolower(trim((string)$request->getParam('emailaddress', '')));
        $emprole      = (int)$request->getParam('emprole', 0);
        $actInact     = $request->getParam('act_inact', '');
        $description  = trim((string)$request->getParam('description', ''));
        $rawPassword  = sapp_Global::generatePassword();

        $db        = Zend_Db_Table::getDefaultAdapter();
        $startedTx = !$db->getConnection()->inTransaction();
        if ($startedTx) {
            $db->beginTransaction();
        }

        try {
            $data = [
                'username'     => $username,
                'emailaddress' => $emailaddress,
                'description'  => ($description !== '') ? $description : null,
                'userstatus'   => 'old',
                'modifiedby'   => $loginUserId,
                'modifieddate' => gmdate('Y-m-d H:i:s'),
            ];

            if ($id > 0) {
                $actionFlag = 2;
                if ($actInact !== '') {
                    $newStatus          = ((int)$actInact === 1) ? 1 : 0;
                    $data['isactive']    = $newStatus;
                    $data['emptemplock'] = ($newStatus === 0) ? 1 : 0;

                    $userData     = $userModel->getUserDataById($id);
                    $agencyRoles  = $agencyListModel->getagencyrole();
                    $isAgencyUser = false;
                    foreach ($agencyRoles as $agRole) {
                        if ((int)$agRole['id'] === (int)($userData['emprole'] ?? 0)) {
                            $isAgencyUser = true;
                            break;
                        }
                    }
                    if ($isAgencyUser) {
                        $agencyData = $userModel->getAgencyData($id);
                        if (!empty($agencyData)) {
                            if ($newStatus === 1) {
                                $userModel->activateAllagencydetails($agencyData['agencyid'], $loginUserId);
                                if ((int)$agencyData['isactive'] !== $newStatus) {
                                    $this->sendEMails($agencyData, 'activated');
                                }
                            } else {
                                $userModel->deleteAllagencydetails($agencyData['agencyid'], $loginUserId);
                                if ((int)$agencyData['isactive'] !== $newStatus) {
                                    $this->sendEMails($agencyData, 'inactivated');
                                }
                            }
                        }
                    }
                }

                $userModel->SaveorUpdateUserData($data, ['id = ?' => $id]);
                $tableId = $id;

                // Sync primary role in map_user_role
                $existingRole = $db->fetchRow(
                    $db->select()->from('map_user_role')->where('user_id = ?', $id)->where('isactive != 5')->limit(1)
                );
                if ($existingRole) {
                    $roleModel->saveRecord(['role_id' => $emprole], (int)$existingRole['id']);
                } else {
                    $roleModel->saveRecord([
                        'user_id'  => $id,
                        'role_id'  => $emprole,
                        'datefrom' => gmdate('Y-m-d'),
                        'isactive' => 1,
                    ]);
                }
            } else {
                $actionFlag          = 1;
                $data['code']        = $prefixCode . str_pad((string)$userModel->getMaxEmpId($prefixCode), 4, '0', STR_PAD_LEFT);
                $data['employee_id'] = null;
                $data['emppassword'] = password_hash($rawPassword, PASSWORD_DEFAULT);
                $data['createdby']   = $loginUserId;
                $data['createddate'] = gmdate('Y-m-d H:i:s');
                $data['isactive']    = 1;

                $tableId = (int)$userModel->SaveorUpdateUserData($data, '');
                $finalCode = $prefixCode . str_pad((string)$tableId, 4, '0', STR_PAD_LEFT);
                $userModel->SaveorUpdateUserData(['code' => $finalCode], ['id = ?' => $tableId]);

                $roleModel->saveRecord([
                    'user_id'  => $tableId,
                    'role_id'  => $emprole,
                    'datefrom' => gmdate('Y-m-d'),
                    'isactive' => 1,
                ]);
            }

            $menuId = defined('MANAGEEXTERNALUSERS') ? (int)MANAGEEXTERNALUSERS : 21;
            sapp_Global::logManager($menuId, $actionFlag, $loginUserId, $tableId);

            if ($startedTx) {
                $db->commit();
            }

            if ($actionFlag === 1) {
                try {
                    $view = $this->getHelper('ViewRenderer')->view;
                    $view->emp_name = $username;
                    $view->password = $rawPassword;
                    $view->emp_id   = $finalCode ?? '';
                    $view->base_url = rtrim(DOMAIN, '/');
                    $text = $view->render('mailtemplates/newpassword.phtml');
                    sapp_Global::_sendEmail([
                        'subject' => APPLICATION_NAME . ' login credentials',
                        'header'  => 'Greetings from Sentrifugo',
                        'toEmail' => $emailaddress,
                        'toName'  => $username,
                        'message' => $text,
                    ]);
                } catch (\Throwable $mailErr) {
                    error_log('Usermanagement Mail Warning: ' . $mailErr->getMessage());
                }
            }

            $msg = ($actionFlag === 1) ? 'User added successfully.' : 'User updated successfully.';
            $this->_helper->flashMessenger->addMessage(['success' => $msg]);
            $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);

        } catch (\Throwable $e) {
            if ($startedTx && $db->getConnection()->inTransaction()) {
                $db->rollBack();
            }
            error_log('Usermanagement Save Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'exception', 'message' => $e->getMessage()]);
        }
    }

    public function deleteAction()
    {
        $auth        = Zend_Auth::getInstance();
        $loginUserId = $auth->hasIdentity() ? (int)$auth->getStorage()->read()->id : 0;
        $id          = (int)$this->_request->getParam('objid', 0);

        if ($id <= 1) {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'User cannot be deleted.']);
            return;
        }

        $userModel       = new Default_Model_Usermanagement();
        $agencyListModel = new Default_Model_Agencylist();
        $db              = Zend_Db_Table::getDefaultAdapter();

        try {
            $userData     = $userModel->getUserDataById($id);
            $agencyRoles  = $agencyListModel->getagencyrole();
            $isAgencyUser = false;
            foreach ($agencyRoles as $agRole) {
                if ((int)$agRole['id'] === (int)($userData['emprole'] ?? 0)) {
                    $isAgencyUser = true;
                    break;
                }
            }

            $userModel->SaveorUpdateUserData([
                'isactive'     => 5,
                'modifiedby'   => $loginUserId,
                'modifieddate' => gmdate('Y-m-d H:i:s'),
            ], ['id = ?' => $id]);

            $db->update('map_user_role', [
                'isactive'     => 5,
                'modifiedby'   => $loginUserId,
                'modifieddate' => gmdate('Y-m-d H:i:s'),
            ], ['user_id = ?' => $id]);

            if ($isAgencyUser) {
                $agencyData = $userModel->getAgencyData($id);
                if (!empty($agencyData)) {
                    $userModel->deleteAllagencydetails($agencyData['agencyid'], $loginUserId);
                    $this->sendEMails($agencyData, 'inactivated');
                }
            }

            $menuId = defined('MANAGEEXTERNALUSERS') ? (int)MANAGEEXTERNALUSERS : 21;
            sapp_Global::logManager($menuId, 3, $loginUserId, $id);
            $this->_helper->json(['msgtype' => 'success', 'message' => 'User deleted successfully.']);
        } catch (\Throwable $e) {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'User cannot be deleted.']);
        }
    }

    public function getemailofuserAction()
    {
        $candId    = (int)$this->_getParam('cand_id', 0);
        $candModel = new Default_Model_Candidatedetails();
        $candData  = $candModel->getCandidateById($candId);
        $this->_helper->json(['email' => $candData['emailid'] ?? '']);
    }

    public function generateBaseurl()
    {
        return rtrim(DOMAIN, '/');
    }

    public function sendEMails($agencyData, $flag)
    {
        $baseUrl         = $this->generateBaseurl();
        $agencyListModel = new Default_Model_Agencylist();
        $emailIds        = $agencyListModel->getAllHRManagementEMails();

        if ($flag === 'activated') {
            foreach ($emailIds as $email) {
                $salutation = ((int)$email['group_id'] === 4) ? 'Dear HR,' : 'Dear Management,';
                sapp_Global::_sendEmail([
                    'subject' => APPLICATION_NAME . ' : Agency activated',
                    'header'  => 'Agency activated',
                    'toEmail' => $email['groupEmail'],
                    'toName'  => ((int)$email['group_id'] === 4) ? 'HR' : 'Management',
                    'message' => '<div><div>' . $salutation . '</div><div>' . $agencyData['userfullname'] . ' agency has been activated.</div><div style="padding:20px 0 10px 0;">Please <a href="' . $baseUrl . '/index/popup" target="_blank" style="color:#b3512f;">click here</a> to login.</div></div>',
                    'cron'    => 'yes',
                ]);
            }
        } elseif ($flag === 'inactivated') {
            foreach ($emailIds as $email) {
                $salutation = ((int)$email['group_id'] === 4) ? 'Dear HR,' : 'Dear Management,';
                sapp_Global::_sendEmail([
                    'subject' => APPLICATION_NAME . ' : Agency is deleted',
                    'header'  => 'Agency deleted',
                    'toEmail' => $email['groupEmail'],
                    'toName'  => ((int)$email['group_id'] === 4) ? 'HR' : 'Management',
                    'message' => '<div><div>' . $salutation . '</div><div>' . $agencyData['userfullname'] . ' agency has been deleted.</div></div>',
                    'cron'    => 'yes',
                ]);
            }
        }
    }
}
