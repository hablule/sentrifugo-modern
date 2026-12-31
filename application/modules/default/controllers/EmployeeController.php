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
 * Employee Controller
 *
 * Manages Employee Directory (Card & Grid), Employee Profile CRUD (`main_employee`
 * and 1:1 `main_emp_personaldetail`), ACL-protected avatar streaming, and legacy
 * compatibility endpoints. Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmployeeController extends Zend_Controller_Action
{
    /* -----------------------------------------------------------------------------
     * ATTRIBUTES (Protected, Alphabetical)
     * ----------------------------------------------------------------------------- */
    protected $_loginEmployeeId;
    protected $_loginUserId;
    protected $_loginuserGroup;
    protected $_loginuserRole;
    protected $_model;
    protected $_options;
    protected $_personalModel;

    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE (Alphabetical)
     * ================================================================================= */

    /**
     * Initialize models, auth user/employee IDs, and view ACL variables.
     *
     * @return void
     */
    public function init()
    {
        $this->_options       = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model         = new Default_Model_Employee();
        $this->_personalModel = new Default_Model_Emppersonaldetail();

        $auth = Zend_Auth::getInstance();
        if ($auth->hasIdentity()) {
            $user = $auth->getStorage()->read();
            $this->_loginUserId    = (int)$user->id;
            $this->_loginuserRole  = $user->emprole;
            $this->_loginuserGroup = $user->group_id;

            // SSOT V.18: Differentiate User ID from Employee ID
            $usersModel = new Default_Model_Users();
            $empRow     = $usersModel->getEmpFromUser($this->_loginUserId);
            $this->_loginEmployeeId = !empty($empRow[0]['empid']) ? (int)$empRow[0]['empid'] : 0;

            $this->view->loginuserRole     = $this->_loginuserRole;
            $this->view->loginuserGroup    = $this->_loginuserGroup;
            $this->view->loginEmployeeId   = $this->_loginEmployeeId;
        }
    }

    /**
     * Enforce active session and configure AjaxContext endpoints.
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
            ->addActionContext('unlinkaddress', 'json')
            ->addActionContext('unlinkphone', 'json')
            ->addActionContext('getemprequi', 'json')
            ->addActionContext('getempreportingmanagers', 'html')
            ->addActionContext('getindividualempdetails', 'html')
            ->addActionContext('myprofilesave', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL (Alphabetical)
     * ================================================================================= */

    /**
     * Stream an employee's profile avatar securely via ACL verification (ADR-08).
     *
     * @return void
     */
    public function avatarAction()
    {
        $this->_helper->layout->disableLayout();
        $this->_helper->viewRenderer->setNoRender(true);

        $id = (int)$this->getRequest()->getParam('id', 0);
        $canView = ($id > 0 && $id === $this->_loginEmployeeId)
            || (sapp_Global::_checkprivileges($this->_getMenuId(), $this->_loginuserGroup, $this->_loginuserRole, 'view') === 'Yes');

        if (!$canView) {
            $this->getResponse()->setHttpResponseCode(403);
            return;
        }

        $filePath = null;
        if ($id > 0) {
            $emp = $this->_model->getRecordById($id);
            if (!empty($emp['profileimg'])) {
                $safeFile = basename((string)$emp['profileimg']);
                if (defined('SECURE_AVATAR_PATH') && is_file(SECURE_AVATAR_PATH . DIRECTORY_SEPARATOR . $safeFile)) {
                    $filePath = SECURE_AVATAR_PATH . DIRECTORY_SEPARATOR . $safeFile;
                } elseif (defined('USER_UPLOAD_PATH') && is_file(USER_UPLOAD_PATH . DIRECTORY_SEPARATOR . $safeFile)) {
                    $filePath = USER_UPLOAD_PATH . DIRECTORY_SEPARATOR . $safeFile;
                }
            }
        }

        if ($filePath === null || !is_readable($filePath)) {
            $filePath = BASE_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'media' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'profile_pic.png';
        }

        if (!is_readable($filePath)) {
            $this->getResponse()->setHttpResponseCode(404);
            return;
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mimeMap = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'gif'  => 'image/gif',
        ];
        $mime = $mimeMap[$ext] ?? 'application/octet-stream';

        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        header('Content-Length: ' . filesize($filePath));
        readfile($filePath);
    }

    /**
     * Render the Employee Directory (supports Card View and Grid View toggle).
     *
     * @return void
     */
    public function indexAction()
    {
        try {
            $request = $this->getRequest();
            $session = new Zend_Session_Namespace('employee_view_pref');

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

            $currentOrgHead = $this->_model->getCurrentOrgHead();
            if (empty($currentOrgHead) && $call !== 'ajaxcall') {
                $this->addorganisationhead($this->_loginUserId);
                return;
            }

            $popConfigPermission = [];
            if (sapp_Global::_checkprivileges($this->_getMenuId(), $this->_loginuserGroup, $this->_loginuserRole, 'add') === 'Yes') {
                $popConfigPermission[] = 'employee';
            }

            $searchData    = (string)$request->getParam('searchData', '');
            $refresh       = (string)$request->getParam('refresh', '');
            $dashboardcall = $request->getParam('dashboardcall');
            $page          = (int)$request->getParam('page', 1);
            $sort          = (string)$request->getParam('sort', 'ASC');
            $by            = (string)$request->getParam('by', 'userfullname');
            $perPage       = ($dashboardcall === 'Yes')
                ? (int)$request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int)$request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'ASC';
                $by         = 'userfullname';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall);

            $access = Zend_Session::namespaceGet('access_control');
            $empids = !empty($access['empids']) ? array_filter(array_map('intval', explode(',', (string)$access['empids']))) : null;
            $perm   = $access['perm'] ?? [];

            $searchVal = $request->getParam('search_val', null);
            $searchStr = $request->getParam('search_str', null);
            $roleId    = $request->getParam('role_id', null);

            if ($viewType === 'card' && $call !== 'ajaxcall') {
                $limit = defined('LIMIT') ? (int)LIMIT : 20;

                $isactiveParam = (string)$request->getParam('isactive', '1');
                if (!in_array($isactiveParam, ['1', '0', 'all'], true)) {
                    $isactiveParam = '1';
                }
                $statusFilter = ($isactiveParam === 'all') ? null : (int)$isactiveParam;

                $cardRes = $this->_model->getCardDirectory($limit, 0, $searchVal, $searchStr, $roleId, $empids, null, $statusFilter);

                $this->view->employees      = $cardRes['rows'];
                $this->view->totalcount     = $cardRes['total'];
                $this->view->empcount       = count($cardRes['rows']);
                $this->view->limit          = $limit;
                $this->view->offset         = $limit;
                $this->view->remainingcount = max(0, $cardRes['total'] - count($cardRes['rows']));
                $this->view->isactiveFilter = $isactiveParam;
            }

            $roleModel = new Default_Model_Roles();
            $this->view->roles_arr           = $roleModel->getRolesList('', false, false);
            $this->view->popConfigPermission = $popConfigPermission;
            $this->view->perm                = $perm;
            $this->view->viewType            = $viewType;
            $this->view->search_val          = $searchVal;
            $this->view->search_str          = $searchStr;
            $this->view->role_id             = $roleId;
            $this->view->dataArray           = [$dataTmp];
            $this->view->call                = $call;
            $this->view->messages            = $this->_helper->flashMessenger->getMessages();
            $this->view->menu_id             = $this->_getMenuId();
            $this->view->activeMenuUrl       = rtrim(BASE_URL, '/') . '/employee';
        } catch (\Throwable $e) {
            error_log('Employee Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Legacy listview route preserved for backward compatibility.
     *
     * @deprecated Use /employee/index/view_type/grid instead.
     * @return void
     */
    public function listviewAction()
    {
        $session = new Zend_Session_Namespace('employee_view_pref');
        $session->view_type = 'grid';

        if ($this->getRequest()->getParam('call') === 'ajaxcall') {
            $this->getRequest()->setParam('view_type', 'grid');
            $this->indexAction();
            $this->render('index');
            return;
        }

        $this->_redirect('employee/index/view_type/grid');
    }

    /**
     * Render the read-only Employee Profile workspace.
     *
     * @return void
     */
    public function viewAction()
    {
        $id    = (int)$this->getRequest()->getParam('id', 0);

        $context = trim((string)$this->getRequest()->getParam('context', ''));
        if ($context === 'myteam') {
            $downwardMap = $this->_model->getDownwardReportIds($this->_loginEmployeeId, true);
            if ($id <= 0 || !array_key_exists($id, $downwardMap)) {
                $this->_helper->flashMessenger->addMessage(['error' => 'You are not authorized to view employees outside your reporting hierarchy.']);
                $this->_redirect('employee/myteam');
                return;
            }
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/employee/myteam';
            $this->view->backUrl       = BASE_URL . 'employee/myteam';
            $this->view->teamDepth     = (int)$downwardMap[$id];
            $this->view->empflag       = 'myemployees';
        } else {
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/employee';
            $this->view->backUrl       = BASE_URL . 'employee';
        }

        $forms = $this->_prepareForms($id, true);


        $this->view->form                 = $forms['empForm'];
        $this->view->personalForm         = $forms['personalForm'];
        $this->view->headerData           = $forms['headerData'];
        $this->view->hasPrimaryAssign     = $forms['hasPrimaryAssign'];


        $this->view->tabPermissions       = $forms['perms'];
        $this->view->empEmails            = $forms['empEmails'];
        $this->view->empEmergencyContacts = $forms['empEmergencyContacts'];
        $this->view->empAddresses         = $forms['empAddresses'];
        $this->view->empPhones            = $forms['empPhones'];
        $this->view->empDigital           = $forms['empDigital'];
        $this->view->empLanguages         = $forms['empLanguages'];
        $this->view->empNationalities     = $forms['empNationalities'];
        $this->view->empCollections       = $forms['empCollections'];

        $this->view->id             = $id;
        $this->view->controllername = 'employee';
        $this->view->menu_id        = $this->_getMenuId();
        $this->view->menu_id        = ($context === 'myteam' && defined('MYEMPLOYEES')) ? MYEMPLOYEES : $this->_getMenuId();
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/employee';
    }

    /**
     * Render the logged-in user's own Employee Profile (read-only or self-edit per ACL).
     *
     * @return void
     */
    public function myprofileAction()
    {
        $empId       = (int)$this->_loginEmployeeId;
        $myMenuId    = defined('MYDETAILS') ? (int)MYDETAILS : 32;
        $mode        = trim((string)$this->getRequest()->getParam('mode', 'view'));
        $canSelfEdit = (sapp_Global::_checkprivileges($myMenuId, $this->_loginuserGroup, $this->_loginuserRole, 'edit') === 'Yes');

        $this->view->activeMenuUrl   = rtrim(BASE_URL, '/') . '/employee/myprofile';
        $this->view->selfServiceMode = true;
        $this->view->canSelfEdit     = $canSelfEdit;
        $this->view->backUrl         = BASE_URL . 'employee/myprofile';
        $this->view->menu_id         = $myMenuId;

        if ($empId <= 0) {
            $this->view->noLinkedEmployee = true;
            $this->view->nodata           = true;
            $this->render('view');
            return;
        }

        $isEdit = ($mode === 'edit' && $canSelfEdit);
        $forms  = $this->_prepareForms($empId, !$isEdit);

        if ($isEdit) {
            // Lock HR/system-controlled core fields during self-service edit
            foreach (['code', 'primary_work_email', 'date_of_joining', 'employment_type_id', 'isactive'] as $locked) {
                $el = $forms['empForm']->getElement($locked);
                if ($el) {
                    $el->setAttrib('disabled', 'disabled');
                }
            }
            $this->_assignPopupPermissions();
            $this->view->saveUrl          = 'employee/myprofilesave/format/json';
            $this->view->hasPrimaryAssign = true;
        }

        $this->view->form         = $forms['empForm'];
        $this->view->personalForm = $forms['personalForm'];
        $this->view->headerData   = $forms['headerData'];

        $this->view->hasPrimaryAssign     = $forms['hasPrimaryAssign'];
        $this->view->tabPermissions       = $forms['perms'];
        $this->view->empEmails            = $forms['empEmails'];
        $this->view->empEmergencyContacts = $forms['empEmergencyContacts'];
        $this->view->empAddresses         = $forms['empAddresses'];
        $this->view->empPhones            = $forms['empPhones'];
        $this->view->empDigital           = $forms['empDigital'];
        $this->view->empLanguages         = $forms['empLanguages'];
        $this->view->empNationalities     = $forms['empNationalities'];
        $this->view->empCollections       = $forms['empCollections'];

        $this->view->id           = $empId;
        $this->view->messages     = $this->_helper->flashMessenger->getMessages();

        $this->render($isEdit ? 'save' : 'view');
    }

    /**
     * Render downward reporting hierarchy ("My Team") supporting L1 Direct / L1+ All toggle.
     *
     * @return void
     */
    public function myteamAction()
    {
        $request = $this->getRequest();
        $session = new Zend_Session_Namespace('myteam_view_pref');

        $requestedView = $request->getParam('view_type');
        if ($requestedView === 'card' || $requestedView === 'grid') {
            $session->view_type = $requestedView;
        }
        $viewType = $session->view_type ?? 'card';

        $scope = ($request->getParam('scope') === 'direct') ? 'direct' : 'all';
        $call  = (string)$request->getParam('call', '');
        if ($call === 'ajaxcall') {
            $this->_helper->layout->disableLayout();
            $viewType = 'grid';
        }

        $downwardMap = $this->_model->getDownwardReportIds($this->_loginEmployeeId, ($scope === 'all'));
        $allowedIds  = array_keys($downwardMap);

        $searchData    = (string)$request->getParam('searchData', '');
        $refresh       = (string)$request->getParam('refresh', '');
        $dashboardcall = $request->getParam('dashboardcall');
        $page          = (int)$request->getParam('page', 1);
        $sort          = (string)$request->getParam('sort', 'ASC');
        $by            = (string)$request->getParam('by', 'userfullname');
        $perPage       = ($dashboardcall === 'Yes')
            ? (int)$request->getParam('per_page', DASHBOARD_PERPAGE)
            : (int)$request->getParam('per_page', PERPAGE);

        if ($refresh === 'refresh') {
            $sort = 'ASC';
            $by   = 'userfullname';
            $page = 1;
            $searchData = '';
        }

        $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall, null, $allowedIds);

        $searchVal = $request->getParam('search_val', null);
        $searchStr = $request->getParam('search_str', null);
        $roleId    = $request->getParam('role_id', null);

        if ($viewType === 'card' && $call !== 'ajaxcall') {
            $limit = defined('LIMIT') ? (int)LIMIT : 20;

            $isactiveParam = (string)$request->getParam('isactive', '1');
            if (!in_array($isactiveParam, ['1', '0', 'all'], true)) {
                $isactiveParam = '1';
            }
            $statusFilter = ($isactiveParam === 'all') ? null : (int)$isactiveParam;

            if (!empty($allowedIds)) {
                $cardRes = $this->_model->getCardDirectory($limit, 0, $searchVal, $searchStr, $roleId, $allowedIds, null, $statusFilter);
            } else {
                $cardRes = ['rows' => [], 'total' => 0];
            }
            $this->view->employees      = $cardRes['rows'];
            $this->view->totalcount     = $cardRes['total'];
            $this->view->empcount       = count($cardRes['rows']);
            $this->view->limit          = $limit;
            $this->view->offset         = $limit;
            $this->view->remainingcount = max(0, $cardRes['total'] - count($cardRes['rows']));
            $this->view->isactiveFilter = $isactiveParam;
        }

        $this->view->roles_arr           = (new Default_Model_Roles())->getRolesList('', false, false);
        $this->view->popConfigPermission = [];
        $this->view->viewType            = $viewType;
        $this->view->empflag             = 'myemployees';
        $this->view->teamScope           = $scope;
        $this->view->teamDepthMap        = $downwardMap;
        $this->view->search_val          = $searchVal;
        $this->view->search_str          = $searchStr;
        $this->view->role_id             = $roleId;
        $this->view->dataArray           = [$dataTmp];
        $this->view->call                = $call;
        $this->view->messages            = $this->_helper->flashMessenger->getMessages();
        $this->view->menu_id             = defined('MYEMPLOYEES') ? (int)MYEMPLOYEES : 34;
        $this->view->activeMenuUrl       = rtrim(BASE_URL, '/') . '/employee/myteam';

        $this->render('index');
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    /**
     * Render the Add Employee profile form.
     *
     * @return void
     */
    public function addAction()
    {
        $currentOrgHead = $this->_model->getCurrentOrgHead();
        if (empty($currentOrgHead)) {
            $this->addorganisationhead($this->_loginUserId);
            return;
        }

        $forms = $this->_prepareForms(null, false);
        $this->_assignPopupPermissions();

        $this->view->form                 = $forms['empForm'];
        $this->view->personalForm         = $forms['personalForm'];
        $this->view->headerData           = $forms['headerData'];
        $this->view->hasPrimaryAssign     = $forms['hasPrimaryAssign'];

        $this->view->tabPermissions       = $forms['perms'];
        $this->view->empEmails            = $forms['empEmails'];
        $this->view->empEmergencyContacts = $forms['empEmergencyContacts'];
        $this->view->empAddresses         = $forms['empAddresses'];
        $this->view->empPhones            = $forms['empPhones'];
        $this->view->empDigital           = $forms['empDigital'];
        $this->view->empLanguages         = $forms['empLanguages'];
        $this->view->empNationalities     = $forms['empNationalities'];
        $this->view->empCollections       = $forms['empCollections'];

        $this->view->id            = 0;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/employee';
        $this->render('save');
    }

    /**
     * Render the Edit Employee profile form.
     *
     * @return void
     */
    public function editAction()
    {
        $id    = (int)$this->getRequest()->getParam('id', 0);
        $forms = $this->_prepareForms($id, false);
        $this->_assignPopupPermissions();

        $this->view->form                 = $forms['empForm'];
        $this->view->personalForm         = $forms['personalForm'];
        $this->view->headerData           = $forms['headerData'];
        $this->view->hasPrimaryAssign     = $forms['hasPrimaryAssign'];

        $this->view->tabPermissions       = $forms['perms'];
        $this->view->empEmails            = $forms['empEmails'];
        $this->view->empEmergencyContacts = $forms['empEmergencyContacts'];
        $this->view->empAddresses         = $forms['empAddresses'];
        $this->view->empPhones            = $forms['empPhones'];
        $this->view->empDigital           = $forms['empDigital'];
        $this->view->empLanguages         = $forms['empLanguages'];
        $this->view->empNationalities     = $forms['empNationalities'];
        $this->view->empCollections       = $forms['empCollections'];

        $this->view->id              = $id;
        $this->view->messages        = $this->_helper->flashMessenger->getMessages();
        $this->view->activeMenuUrl   = rtrim(BASE_URL, '/') . '/employee';
        $this->render('save');
    }

    /**
     * Persist Employee Core Identity & 1:1 Personal Details transactionally via strict JSON contract.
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

        $id           = (int)$request->getParam('id', 0);
        $existing     = ($id > 0) ? $this->_model->getRecordById($id) : null;
        $empForm      = new Default_Form_Employee();
        $personalForm = new Default_Form_Emppersonaldetail();

        $this->_populateDropdowns($empForm, $personalForm, ($id > 0 ? $id : null));

        // Bypass ZF1 Zend_Validate_File_Upload PHP 8.3 count(null) TypeError
        $empForm->removeElement('profileimg');

        // SSOT V.12: Disabled read-only cached/system fields must bypass required validators on edit
        $hasPrimaryAssign = ($id > 0) ? $this->_model->hasActivePrimaryAssignment($id) : false;
        if ($existing) {
            $lockedFields = [
                'current_position_id',
                'reporting_manager_id',
                'backgroundchk_status',
                'date_of_leaving',
                'modeofentry',
                'candidatereferredby',
                'years_exp',
                'primary_language_id',
                'primary_nationality_id',
                'primary_personal_email'
            ];
            if ($hasPrimaryAssign) {
                $lockedFields[] = 'employment_type_id';
            }
            foreach ($lockedFields as $fieldName) {
                $el = $empForm->getElement($fieldName);
                if ($el) {
                    $el->setRequired(false)->clearValidators();
                }
            }
        }

        $postData       = $request->getPost();
        $empValid       = $empForm->isValid($postData);
        $personalValid  = $personalForm->isValid($postData);

        if (!$empValid || !$personalValid) {
            $errors = array_merge($empForm->getMessages(), $personalForm->getMessages());
            $this->_helper->json($errors);
            return;
        }

        // Cross-field business validations
        $joiningDate = trim((string)$request->getParam('date_of_joining', ''));
        $leavingDate = trim((string)$request->getParam('date_of_leaving', ''));
        if ($leavingDate !== '' && $leavingDate < $joiningDate) {
            $this->_helper->json(['date_of_leaving' => ['invalidRange' => 'Date of leaving cannot be earlier than date of joining.']]);
            return;
        }

        $empDb = Zend_Db_Table::getDefaultAdapter();
        $orgStartDate = $empDb->fetchOne(
            $empDb->select()->from('main_company', ['org_start_date'])->where('isactive = 1')->limit(1)
        );
        if (!empty($orgStartDate) && $joiningDate < $orgStartDate) {
            $this->_helper->json(['date_of_joining' => ['beforeOrgStart' => 'Joining date cannot precede company start date (' . $orgStartDate . ').']]);
            return;
        }

        // Validate & store avatar outside web root (ADR-08)
        $profileImgName = $existing ? ($existing['profileimg'] ?? null) : null;
        if (isset($_FILES['profileimg']) && $_FILES['profileimg']['error'] !== UPLOAD_ERR_NO_FILE) {
            $fileInfo = $_FILES['profileimg'];
            if ($fileInfo['error'] !== UPLOAD_ERR_OK) {
                $this->_helper->json(['profileimg' => ['uploadError' => 'Photo upload failed (code ' . (int)$fileInfo['error'] . ').']]);
                return;
            }
            if ((int)$fileInfo['size'] > 2097152) {
                $this->_helper->json(['profileimg' => ['fileSize' => 'Profile photo must not exceed 2MB.']]);
                return;
            }
            $ext        = strtolower(pathinfo((string)$fileInfo['name'], PATHINFO_EXTENSION));
            $allowedExt = ['jpg', 'jpeg', 'png', 'gif'];
            $bannedExt  = ['php', 'sh', 'exe', 'phtml'];
            if (in_array($ext, $bannedExt, true) || !in_array($ext, $allowedExt, true)) {
                $this->_helper->json(['profileimg' => ['fileExt' => 'Invalid photo format. Allowed: jpg, jpeg, png, gif.']]);
                return;
            }

            $uploadDir = defined('SECURE_AVATAR_PATH') ? SECURE_AVATAR_PATH : (DATA_PATH . '/uploads/profile');
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0777, true);
            }
            if (!is_writable($uploadDir)) {
                $this->_helper->json(['profileimg' => ['notWritable' => 'Secure avatar directory is not writable.']]);
                return;
            }

            $safeName = 'emp_' . ($id > 0 ? $id : 'new') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            if (!is_uploaded_file($fileInfo['tmp_name']) || !move_uploaded_file($fileInfo['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $safeName)) {
                $this->_helper->json(['profileimg' => ['moveError' => 'Failed to save profile photo securely.']]);
                return;
            }
            $profileImgName = $safeName;
        }

        $startedTx = false;
        if (!$empDb->getConnection()->inTransaction()) {
            $empDb->beginTransaction();
            $startedTx = true;
        }

        try {
            $titleRaw   = trim((string)$request->getParam('title_id', ''));
            $middleRaw  = trim((string)$request->getParam('middlename', ''));
            $descRaw    = trim((string)$request->getParam('description', ''));

            $empData = [
                'code'               => trim((string)$request->getParam('code', '')),
                'title_id'           => ($titleRaw !== '' && (int)$titleRaw > 0) ? (int)$titleRaw : null,
                'firstname'          => trim((string)$request->getParam('firstname', '')),
                'middlename'         => ($middleRaw !== '') ? $middleRaw : null,
                'lastname'           => trim((string)$request->getParam('lastname', '')),
                'primary_work_email' => trim((string)$request->getParam('primary_work_email', '')),
                'profileimg'         => $profileImgName,
                'date_of_joining'    => $joiningDate,
                'description'        => ($descRaw !== '') ? $descRaw : null,
                'isactive'           => (int)$request->getParam('isactive', 1),
            ];

            if (!$existing) {
                $empData['employment_type_id']   = (int)$request->getParam('employment_type_id');
                $empData['current_position_id']  = $this->_nullableInt($request->getParam('current_position_id'));
                $empData['reporting_manager_id'] = $this->_nullableInt($request->getParam('reporting_manager_id'));
                $empData['backgroundchk_status'] = trim((string)$request->getParam('backgroundchk_status', 'Yet to start')) ?: 'Yet to start';
                $empData['date_of_leaving']      = ($leavingDate !== '') ? $leavingDate : null;
                $modeRaw                         = trim((string)$request->getParam('modeofentry', ''));
                $empData['modeofentry']          = ($modeRaw !== '') ? $modeRaw : null;
                $empData['candidatereferredby']  = $this->_nullableInt($request->getParam('candidatereferredby'));
                $yearsRaw                        = trim((string)$request->getParam('years_exp', ''));
                $empData['years_exp']            = ($yearsRaw !== '') ? $yearsRaw : null;
            } elseif (!$hasPrimaryAssign) {
                $empData['employment_type_id'] = (int)$request->getParam('employment_type_id');
            }

            $actionFlag = ($id > 0) ? 2 : 1;
            $savedId    = $this->_model->saveRecord($empData, ($id > 0 ? $id : null));
            $recordId   = ($id > 0) ? $id : (int)$savedId;

            $dobRaw  = trim((string)$request->getParam('dob', ''));
            $cdobRaw = trim((string)$request->getParam('celebrated_dob', ''));

            $personalData = [
                'dob'              => ($dobRaw !== '') ? $dobRaw : null,
                'celebrated_dob'   => ($cdobRaw !== '') ? $cdobRaw : null,
                'gender_id'        => $this->_nullableInt($request->getParam('gender_id')),
                'maritalstatus_id' => $this->_nullableInt($request->getParam('maritalstatus_id')),
                'bloodgroup_id'    => $this->_nullableInt($request->getParam('bloodgroup_id')),
                'ethniccode_id'    => $this->_nullableInt($request->getParam('ethniccode_id')),
                'racecode_id'      => $this->_nullableInt($request->getParam('racecode_id')),
                'religion_id'      => $this->_nullableInt($request->getParam('religion_id')),
                'isactive'         => 1,
            ];
            $this->_personalModel->saveByEmployeeId($recordId, $personalData);

            sapp_Global::logManager($this->_getMenuId(), $actionFlag, $this->_loginUserId, $recordId);

            if ($startedTx) {
                $empDb->commit();
            }

            $msg = ($actionFlag === 1) ? 'added' : 'updated';
            $this->_helper->flashMessenger->addMessage(['success' => "Employee profile $msg successfully."]);
            $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes', 'id' => $recordId]);
        } catch (\Throwable $e) {
            if ($startedTx && $empDb->getConnection()->inTransaction()) {
                $empDb->rollBack();
            }
            error_log('Employee Save Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the employee record.']);
        }
    }

    /**
     * Handle bulk employee Excel import upload.
     *
     * @return void
     */
    public function uploadexcelAction()
    {
        $savefolder = EMP_EXCEL_UPLOAD_PATH;
        $max_size   = 1048576;
        $allowtype  = ['xls', 'xlsx'];

        $rezultat      = '';
        $result_status = 'error';
        $result_msg    = 'Invalid upload request.';

        if (isset($_FILES['emp_excel'])) {
            $type = explode('.', strtolower((string)$_FILES['emp_excel']['name']));
            $ext  = end($type);
            if (in_array($ext, $allowtype, true)) {
                if ((int)$_FILES['emp_excel']['size'] <= $max_size * 1024) {
                    if ((int)$_FILES['emp_excel']['error'] === 0) {
                        $newname     = 'ex_pre_' . date('His') . '.' . $ext;
                        $newfilename = $savefolder . '/' . $newname;
                        if (move_uploaded_file($_FILES['emp_excel']['tmp_name'], $newfilename)) {
                            $rezultat      = $newname;
                            $stat          = sapp_Helper::process_emp_excel($newfilename);
                            $result_msg    = $stat['msg'];
                            $result_status = $stat['status'];
                        } else {
                            $result_msg = 'The file cannot be uploaded, try again.';
                        }
                    }
                } else {
                    $result_msg = 'The file exceeds the maximum permitted size ' . $max_size . ' KB.';
                }
            } else {
                $result_msg = 'Please upload only .xls, .xlsx files.';
            }
        }

        $this->_helper->json([
            'result' => $result_status,
            'img'    => $rezultat,
            'msg'    => $result_msg,
        ]);
    }

    /**
     * IDOR-proof self-service save endpoint for the logged-in user's own profile.
     *
     * @return void
     */
    public function myprofilesaveAction()
    {
        $request  = $this->getRequest();
        $myMenuId = defined('MYDETAILS') ? (int)MYDETAILS : 32;

        if (!$request->isPost()) {
            $this->_helper->json(['result' => 'exception', 'message' => 'Invalid request method.']);
            return;
        }

        if (sapp_Global::_checkprivileges($myMenuId, $this->_loginuserGroup, $this->_loginuserRole, 'edit') !== 'Yes') {
            $this->_helper->json(['result' => 'exception', 'message' => 'You do not have permission to edit your profile.']);
            return;
        }

        // Always enforce server-side session employee ID (never trust client POST id)
        $empId    = (int)$this->_loginEmployeeId;
        $existing = ($empId > 0) ? $this->_model->getRecordById($empId) : null;
        if (!$existing) {
            $this->_helper->json(['result' => 'exception', 'message' => 'No employee profile is linked to your account.']);
            return;
        }

        $empForm      = new Default_Form_Employee();
        $personalForm = new Default_Form_Emppersonaldetail();
        $this->_populateDropdowns($empForm, $personalForm, $empId);
        $empForm->removeElement('profileimg');

        $lockedEmpFields = [
            'code',
            'primary_work_email',
            'date_of_joining',
            'employment_type_id',
            'current_position_id',
            'reporting_manager_id',
            'backgroundchk_status',
            'date_of_leaving',
            'modeofentry',
            'candidatereferredby',
            'years_exp',
            'isactive',
        ];
        foreach ($lockedEmpFields as $field) {
            $el = $empForm->getElement($field);
            if ($el) {
                $el->setRequired(false)->clearValidators();
            }
        }
        foreach (['primary_language_id', 'primary_nationality_id', 'primary_personal_email'] as $roField) {
            $el = $personalForm->getElement($roField);
            if ($el) {
                $el->setRequired(false)->clearValidators();
            }
        }

        $postData = $request->getPost();
        if (!$empForm->isValid($postData) || !$personalForm->isValid($postData)) {
            $this->_helper->json(array_merge($empForm->getMessages(), $personalForm->getMessages()));
            return;
        }

        // Optional secure photo upload (outside web root)
        $profileImgName = $existing['profileimg'] ?? null;
        if (isset($_FILES['profileimg']) && $_FILES['profileimg']['error'] !== UPLOAD_ERR_NO_FILE) {
            $fileInfo = $_FILES['profileimg'];
            $ext      = strtolower(pathinfo((string)$fileInfo['name'], PATHINFO_EXTENSION));
            if ($fileInfo['error'] !== UPLOAD_ERR_OK || (int)$fileInfo['size'] > 2097152 || !in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true)) {
                $this->_helper->json(['profileimg' => ['invalidFile' => 'Invalid profile photo (max 2MB; jpg, jpeg, png, gif only).']]);
                return;
            }
            $uploadDir = defined('SECURE_AVATAR_PATH') ? SECURE_AVATAR_PATH : (DATA_PATH . '/uploads/profile');
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0777, true);
            }
            $safeName = 'emp_' . $empId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            if (is_writable($uploadDir) && is_uploaded_file($fileInfo['tmp_name']) && move_uploaded_file($fileInfo['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $safeName)) {
                $profileImgName = $safeName;
            }
        }

        $db        = Zend_Db_Table::getDefaultAdapter();
        $startedTx = !$db->getConnection()->inTransaction();
        if ($startedTx) {
            $db->beginTransaction();
        }

        try {
            $titleRaw  = trim((string)$request->getParam('title_id', ''));
            $middleRaw = trim((string)$request->getParam('middlename', ''));
            $descRaw   = trim((string)$request->getParam('description', ''));

            $empData = [
                'title_id'   => ($titleRaw !== '' && (int)$titleRaw > 0) ? (int)$titleRaw : null,
                'firstname'  => trim((string)$request->getParam('firstname', '')),
                'middlename' => ($middleRaw !== '') ? $middleRaw : null,
                'lastname'   => trim((string)$request->getParam('lastname', '')),
                'profileimg' => $profileImgName,
                'description' => ($descRaw !== '') ? $descRaw : null,
            ];
            $this->_model->saveRecord($empData, $empId);

            $dobRaw  = trim((string)$request->getParam('dob', ''));
            $cdobRaw = trim((string)$request->getParam('celebrated_dob', ''));
            $this->_personalModel->saveByEmployeeId($empId, [
                'dob'              => ($dobRaw !== '') ? $dobRaw : null,
                'celebrated_dob'   => ($cdobRaw !== '') ? $cdobRaw : null,
                'gender_id'        => $this->_nullableInt($request->getParam('gender_id')),
                'maritalstatus_id' => $this->_nullableInt($request->getParam('maritalstatus_id')),
                'bloodgroup_id'    => $this->_nullableInt($request->getParam('bloodgroup_id')),
                'ethniccode_id'    => $this->_nullableInt($request->getParam('ethniccode_id')),
                'racecode_id'      => $this->_nullableInt($request->getParam('racecode_id')),
                'religion_id'      => $this->_nullableInt($request->getParam('religion_id')),
                'isactive'         => 1,
            ]);

            sapp_Global::logManager($myMenuId, 2, $this->_loginUserId, $empId);
            if ($startedTx) {
                $db->commit();
            }

            $this->_helper->flashMessenger->addMessage(['success' => 'Your profile has been updated successfully.']);
            $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes', 'redirect' => BASE_URL . 'employee/myprofile']);
        } catch (\Throwable $e) {
            if ($startedTx && $db->getConnection()->inTransaction()) {
                $db->rollBack();
            }
            error_log('MyProfile Save Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while updating your profile.']);
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS (Alphabetical)
     * ================================================================================= */

    /**
     * Soft delete an employee after dependency integrity verification.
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
                $this->_helper->json(['msgtype' => 'success', 'message' => 'Employee deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggle active/inactive status (supports both DataGrid standard toggle & legacy RM transfer popup).
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        $hasteam = trim((string)$this->getRequest()->getParam('hasteam', ''));
        if ($hasteam === 'true') {
            Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');
            $empId   = (int)$this->getRequest()->getParam('emp_id', 0);
            $status  = trim((string)$this->getRequest()->getParam('status', ''));
            $empData = $this->_model->getRecordById($empId);

            $this->view->emp_id                = $empId;
            $this->view->status                = $status;
            $this->view->ishead                = ($empData && empty($empData['reporting_manager_id'])) ? 1 : 0;
            $this->view->empName               = $empData ? $empData['userfullname'] : '';
            $this->view->employessunderEmpId   = $this->_model->getEmployeesUnderRM($empId);
            $this->view->reportingmanagersList = $this->_model->getEmployeesForOrgHead($empId);
            return;
        }

        try {
            $id     = (int)($this->getRequest()->getParam('id') ?: $this->getRequest()->getParam('emp_id', 0));
            $rawSt  = $this->getRequest()->getParam('status', 0);
            $status = ($rawSt === 'active' || (int)$rawSt === 1) ? 1 : 0;

            $this->_model->toggleStatus($id, $status);
            sapp_Global::logManager($this->_getMenuId(), 4, $this->_loginUserId, $id);
            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Employee Toggle Status Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /**
     * Unlink a polymorphic address mapping (`map_address_owner`) from an employee without deleting shared address content.
     *
     * @return void
     */
    public function unlinkaddressAction()
    {
        $mapId = (int)$this->getRequest()->getParam('objid', 0);
        if ($mapId <= 0) {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid address mapping ID.']);
            return;
        }

        if (sapp_Global::_checkprivileges($this->_getMenuId(), $this->_loginuserGroup, $this->_loginuserRole, 'edit') !== 'Yes') {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Permission denied.']);
            return;
        }

        $addrMenuId = defined('ADDRESS') ? ADDRESS : 296;
        if (sapp_Global::_checkprivileges($addrMenuId, $this->_loginuserGroup, $this->_loginuserRole, 'edit') !== 'Yes') {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Permission denied.']);
            return;
        }

        try {
            $db = $this->_model->getAdapter();
            $db->delete('map_address_owner', [
                'id = ?'         => $mapId,
                'owner_type = ?' => 'Employee',
            ]);
            $this->_helper->json(['msgtype' => 'success', 'message' => 'Address unlinked from employee profile.']);
        } catch (\Throwable $e) {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Unable to unlink address.']);
        }
    }

    /**
     * Unlink a polymorphic phone mapping (`map_phone_owner`) from an employee without deleting shared phone records.
     *
     * @return void
     */
    public function unlinkphoneAction()
    {
        $mapId = (int)$this->getRequest()->getParam('objid', 0);
        if ($mapId <= 0) {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid phone mapping ID.']);
            return;
        }

        if (sapp_Global::_checkprivileges($this->_getMenuId(), $this->_loginuserGroup, $this->_loginuserRole, 'edit') !== 'Yes') {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Permission denied.']);
            return;
        }

        $phoneMenuId = defined('PHONENUMBER') ? PHONENUMBER : 287;
        if (sapp_Global::_checkprivileges($phoneMenuId, $this->_loginuserGroup, $this->_loginuserRole, 'edit') !== 'Yes') {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Permission denied.']);
            return;
        }

        try {
            $db = $this->_model->getAdapter();
            $db->delete('map_phone_owner', [
                'id = ?'         => $mapId,
                'owner_type = ?' => 'Employee',
            ]);
            $this->_helper->json(['msgtype' => 'success', 'message' => 'Phone number unlinked from employee profile.']);
        } catch (\Throwable $e) {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Unable to unlink phone number.']);
        }
    }

    /* =================================================================================
     * GROUP 5: AJAX, LEGACY ADAPTERS & INTERNAL HELPERS (Alphabetical)
     * ================================================================================= */

    /**
     * @deprecated Legacy organization head bootstrap adapter.
     */
    public function addorganisationhead($loginUserId)
    {
        $this->view->messages = [['info' => 'No active root organization head found. Please create the top employee record (leave Reporting Manager blank).']];
        $forms = $this->_prepareForms(null, false);
        $this->_assignPopupPermissions();

        $this->view->form                 = $forms['empForm'];
        $this->view->personalForm         = $forms['personalForm'];
        $this->view->headerData           = $forms['headerData'];
        $this->view->hasPrimaryAssign     = $forms['hasPrimaryAssign'];

        $this->view->tabPermissions       = $forms['perms'];
        $this->view->empEmails            = $forms['empEmails'];
        $this->view->empEmergencyContacts = $forms['empEmergencyContacts'];
        $this->view->empAddresses         = $forms['empAddresses'];
        $this->view->empPhones            = $forms['empPhones'];
        $this->view->empDigital           = $forms['empDigital'];
        $this->view->empLanguages         = $forms['empLanguages'];
        $this->view->empNationalities     = $forms['empNationalities'];
        $this->view->empCollections       = $forms['empCollections'];

        $this->view->id            = 0;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/employee';
        $this->render('save');
    }

    /**
     * @deprecated Legacy reporting manager reassignment endpoint.
     */
    public function changereportingmanagerAction()
    {
        $oldRM  = (int)$this->_getParam('empid', 0);
        $newRM  = (int)$this->_getParam('newrmanager', 0);
        $status = trim((string)$this->_getParam('status', ''));
        $ishead = trim((string)$this->_getParam('ishead', ''));

        $updateTable = $this->_model->changeRM($oldRM, $newRM, $status, $ishead);
        $this->_helper->json(['result' => $updateTable]);
    }

    /**
     * @deprecated Legacy AJAX endpoint for department cascading.
     */
    public function getdepartmentsAction()
    {
        $this->_helper->layout->disableLayout();
        $this->_helper->viewRenderer->setNoRender(true);
        $businessunitId = (int)$this->_request->getParam('business_id', 0);
        $deptModel      = new Default_Model_Departments();
        $list           = $deptModel->getDepartmentList($businessunitId);
        $this->_helper->json($list ?: []);
    }

    /**
     * @deprecated Legacy AJAX endpoint for reporting managers.
     */
    public function getempreportingmanagersAction()
    {
        $empId = (int)$this->_getParam('empId', 0);
        $this->view->RMdata = $this->_model->getEmployeesForOrgHead($empId);
        $this->view->flag   = empty($this->view->RMdata) ? 'true' : 'false';
    }

    /**
     * @deprecated Legacy AJAX endpoint for candidate requisition code.
     */
    public function getemprequiAction()
    {
        $candId     = (int)$this->_getParam('cand_id', 0);
        $candModel  = new Default_Model_Candidatedetails();
        $candData   = $candModel->getCandidateById($candId);
        $this->_helper->json(['requi_code' => $candData['requisition_code'] ?? '']);
    }

    /**
     * @deprecated Legacy AJAX endpoint for employee summary card.
     */
    public function getindividualempdetailsAction()
    {
        $userid = (int)$this->_request->getParam('userid', 0);
        $this->view->userdetails = $this->_model->getEmp_from_summary($userid);
    }

    /**
     * AJAX pagination endpoint for Employee Directory Card View.
     *
     * @return void
     */
    public function getmoreemployeesAction()
    {
        $this->_helper->layout->disableLayout();
        $this->_helper->viewRenderer->setNoRender(true);
        $request = $this->getRequest();

        $limit          = (int)$request->getParam('limit', defined('LIMIT') ? LIMIT : 20);
        $offset         = (int)$request->getParam('offset', 0);
        $countRemaining = (int)$request->getParam('count_remaining', 0);
        $searchVal      = $request->getParam('search_val', null);
        $searchStr      = $request->getParam('search_str', null);
        $roleId         = $request->getParam('role_id', null);
        $empflag        = $request->getParam('empflag', null);
        $scope          = ($request->getParam('scope') === 'direct') ? 'direct' : 'all';

        $access = Zend_Session::namespaceGet('access_control');
        $empids = !empty($access['empids']) ? array_filter(array_map('intval', explode(',', (string)$access['empids']))) : null;

        $isactiveParam = (string)$request->getParam('isactive', '1');
        if (!in_array($isactiveParam, ['1', '0', 'all'], true)) {
            $isactiveParam = '1';
        }
        $statusFilter = ($isactiveParam === 'all') ? null : (int)$isactiveParam;

        $downwardMap     = [];

        if ($empflag === 'myemployees') {
            $downwardMap     = $this->_model->getDownwardReportIds($this->_loginEmployeeId, ($scope === 'all'));
            $allowedIds      = array_keys($downwardMap);
            $cardRes         = !empty($allowedIds)
                ? $this->_model->getCardDirectory($limit, $offset, $searchVal, $searchStr, $roleId, $allowedIds, null, $statusFilter)
                : ['rows' => [], 'total' => 0];
        } else {
            $cardRes = $this->_model->getCardDirectory($limit, $offset, $searchVal, $searchStr, $roleId, $empids, null, $statusFilter);
        }

        $this->view->employees      = $cardRes['rows'];
        $this->view->dataArray      = [$cardRes['rows']];
        $this->view->empcount       = count($cardRes['rows']);
        $this->view->totalcount     = $cardRes['total'];
        $this->view->limit          = $limit;
        $this->view->inc_offset     = $offset + $limit;
        $this->view->remainingcount = max(0, $countRemaining - count($cardRes['rows']));
        $this->view->empflag        = $empflag;
        $this->view->teamDepthMap   = $downwardMap;

        echo $this->view->render('employee/getmoreemployees.ajax.phtml');
    }

    /**
     * @deprecated Legacy AJAX endpoint for position cascading.
     */
    public function getpositionsAction()
    {
        $this->_helper->layout->disableLayout();
        $this->_helper->viewRenderer->setNoRender(true);
        $posModel = new Default_Model_Position();
        $this->_helper->json($posModel->getPairs(true));
    }


    /**
     * Assign on-the-fly popup creation permissions to the view.
     *
     * @return void
     */
    private function _assignPopupPermissions()
    {
        $perms = [];
        $checks = [
            'title'          => defined('TITLE_MENU_ID') ? TITLE_MENU_ID : 258,
            'employmenttype' => defined('EMPLOYMENTTYPE') ? EMPLOYMENTTYPE : 114,
            'bloodgroup'     => defined('BLOODGROUP_MENU_ID') ? BLOODGROUP_MENU_ID : 411,
            'gender'         => defined('GENDER') ? GENDER : 86,
            'maritalstatus'  => defined('MARITALSTATUS') ? MARITALSTATUS : 87,
            'ethniccode'     => defined('ETHNICCODE_MENU_ID') ? ETHNICCODE_MENU_ID : 85,
            'racecode'       => defined('RACECODE') ? RACECODE : 89,
            'religion'       => defined('RELIGION') ? RELIGION : 88,
        ];
        foreach ($checks as $key => $menuId) {
            if (sapp_Global::_checkprivileges($menuId, $this->_loginuserGroup, $this->_loginuserRole, 'add') === 'Yes') {
                $perms[] = $key;
            }
        }
        $this->view->popConfigPermission = $perms;
    }

    /**
     * Resolve authoritative Menu ID constant for Employee Directory.
     *
     * @return int
     */
    private function _getMenuId()
    {
        if (defined('EMPLOYEE_MENU_ID')) {
            return (int)EMPLOYEE_MENU_ID;
        }
        return defined('EMPLOYEE') ? (int)EMPLOYEE : 14;
    }

    /**
     * Convert empty string/zero input to nullable int.
     *
     * @param mixed $val
     * @return int|null
     */
    private function _nullableInt($val)
    {
        $val = trim((string)$val);
        return ($val !== '' && (int)$val > 0) ? (int)$val : null;
    }

    /**
     * Populate dropdown options using native SSOT VI.12 getPairs() pattern.
     *
     * @param Default_Form_Employee          $empForm
     * @param Default_Form_Emppersonaldetail $personalForm
     * @param int|null                       $excludeEmpId
     * @return void
     */
    private function _populateDropdowns(Default_Form_Employee $empForm, Default_Form_Emppersonaldetail $personalForm, $excludeEmpId = null)
    {
        $titleModel = new Default_Model_Title();
        $empForm->title_id->addMultiOption('', 'Select Title')->addMultiOptions($titleModel->getPairs(true));

        $empTypeModel = new Default_Model_Employmenttype();
        $empForm->employment_type_id->addMultiOption('', 'Select Employment Type')->addMultiOptions($empTypeModel->getPairs(true));

        $posModel = new Default_Model_Position();
        $empForm->current_position_id->addMultiOption('', 'Unassigned (Managed via Assignments)')->addMultiOptions($posModel->getPairs(true));

        $empPairs = $this->_model->getPairs(true);
        if ($excludeEmpId !== null && isset($empPairs[(int)$excludeEmpId])) {
            unset($empPairs[(int)$excludeEmpId]);
        }
        $empForm->reporting_manager_id->addMultiOption('', 'None (Top Level)')->addMultiOptions($empPairs);
        $empForm->candidatereferredby->addMultiOption('', 'None')->addMultiOptions($empPairs);

        $db = $this->_model->getAdapter();
        $entryModes = $db->fetchPairs($db->select()->from('main_entry_mode', ['name', 'name'])->where('isactive = 1')->order('name ASC'));
        $empForm->modeofentry->addMultiOption('', 'Select Entry Mode')->addMultiOptions($entryModes);

        $personalForm->bloodgroup_id->addMultiOption('', 'Select Blood Group')->addMultiOptions((new Default_Model_Bloodgroup())->getPairs(true));
        $personalForm->gender_id->addMultiOption('', 'Select Gender')->addMultiOptions((new Default_Model_Gender())->getPairs(true));
        $personalForm->maritalstatus_id->addMultiOption('', 'Select Marital Status')->addMultiOptions((new Default_Model_Maritalstatus())->getPairs(true));
        $personalForm->ethniccode_id->addMultiOption('', 'Select Ethnic Group')->addMultiOptions((new Default_Model_Ethniccode())->getPairs(true));
        $personalForm->racecode_id->addMultiOption('', 'Select Race')->addMultiOptions((new Default_Model_Racecode())->getPairs(true));
        $personalForm->religion_id->addMultiOption('', 'Select Religion')->addMultiOptions((new Default_Model_Religion())->getPairs(true));
        $personalForm->primary_language_id->addMultiOption('', 'Not Set')->addMultiOptions((new Default_Model_Language())->getPairs(false));
        $personalForm->primary_nationality_id->addMultiOption('', 'Not Set')->addMultiOptions((new Default_Model_Nationality())->getPairs(false));
    }

    /**
     * Prepare Employee and Personal Detail forms, populating values and enforcing read-only caches.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return array
     */
    private function _prepareForms($id = null, $readonly = false)
    {
        $empForm      = new Default_Form_Employee();
        $personalForm = new Default_Form_Emppersonaldetail();
        $this->_populateDropdowns($empForm, $personalForm, $id);

        $headerData       = null;
        $hasPrimaryAssign = false;

        $perms                = null;
        $empEmails            = null;
        $empEmergencyContacts = null;
        $empAddresses         = null;
        $empPhones            = null;
        $empDigital           = null;
        $empLanguages         = null;
        $empNationalities     = null;
        $empCollections       = null;

        if (!empty($id)) {
            $empRow = $this->_model->getRecordById((int)$id);
            if ($empRow) {
                $empForm->populate($empRow);
                $empForm->getElement('submit')->setLabel('Update Profile');


                $perms = $this->_resolveTabPermissions();
                $empEmails            = !empty($perms['empemail']['view']) ? (new Default_Model_Empemail())->getByEmployee((int)$id, false) : [];
                $empEmergencyContacts = !empty($perms['empemergencycontact']['view']) ? (new Default_Model_Empemergencycontact())->getByEmployee((int)$id, false) : [];
                $empAddresses         = !empty($perms['address']['view']) ? $this->_model->getAddressesByEmployee((int)$id) : [];
                $empPhones            = !empty($perms['phonenumber']['view']) ? $this->_model->getPhonesByEmployee((int)$id) : [];
                $empDigital           = !empty($perms['digitalpresence']['view']) ? $this->_model->getDigitalPresenceByEmployee((int)$id) : [];
                $empLanguages         = !empty($perms['emplanguage']['view']) ? (new Default_Model_Emplanguage())->getByEmployee((int)$id, false) : [];
                $empNationalities     = !empty($perms['empnationality']['view']) ? (new Default_Model_Empnationality())->getByEmployee((int)$id, false) : [];
                $empCollections       = $this->_model->getProfileSubCollections((int)$id, $perms);

                $headerData       = $this->_model->getProfileHeaderData((int)$id);
                $hasPrimaryAssign = $this->_model->hasActivePrimaryAssignment((int)$id);

                $personalRow = $this->_personalModel->getByEmployeeId((int)$id);
                if ($personalRow) {
                    $personalForm->populate($personalRow);
                    $personalForm->getElement('personal_id')->setValue((int)$personalRow['id']);
                }
                $personalForm->getElement('employee_id')->setValue((int)$id);

                if (!$readonly) {
                    // Enforce Read-Only Current-State Caches & Bi-products (ADR-03)
                    $cachedFields = [
                        'current_position_id',
                        'reporting_manager_id',
                        'backgroundchk_status',
                        'date_of_leaving',
                        'modeofentry',
                        'candidatereferredby',
                        'years_exp',
                    ];
                    if ($hasPrimaryAssign) {
                        $cachedFields[] = 'employment_type_id';
                    }
                    foreach ($cachedFields as $fieldName) {
                        $el = $empForm->getElement($fieldName);
                        if ($el) {
                            $el->setAttrib('disabled', 'disabled');
                        }
                    }
                }
            } else {
                $this->view->nodata = true;
            }
        }

        if ($readonly) {
            foreach ($empForm->getElements() as $el) {
                $el->setAttrib('disabled', 'disabled');
            }
            foreach ($personalForm->getElements() as $el) {
                $el->setAttrib('disabled', 'disabled');
            }
            $empForm->removeElement('submit');
        }

        return [
            'empForm'              => $empForm,
            'personalForm'         => $personalForm,
            'headerData'           => $headerData,
            'hasPrimaryAssign'     => $hasPrimaryAssign,
            'perms'                => $perms,
            'empEmails'            => $empEmails,
            'empEmergencyContacts' => $empEmergencyContacts,
            'empAddresses'         => $empAddresses,
            'empPhones'            => $empPhones,
            'empDigital'           => $empDigital,
            'empLanguages'         => $empLanguages,
            'empNationalities'     => $empNationalities,
            'empCollections'       => $empCollections,
        ];
    }

    /**
     * Resolve per-module CRUD ACL matrix for Employee Profile tabs (SSOT X.1).
     *
     * @return array
     */
    private function _resolveTabPermissions()
    {
        $menuMap = [
            'empemail'            => defined('EMPEMAIL_MENU_ID') ? EMPEMAIL_MENU_ID : 435,
            'phonenumber'         => defined('PHONENUMBER') ? PHONENUMBER : 287,
            'address'             => defined('ADDRESS') ? ADDRESS : 296,
            'empemergencycontact' => defined('EMPEMERGENCYCONTACT_MENU_ID') ? EMPEMERGENCYCONTACT_MENU_ID : 436,
            'digitalpresence'     => defined('DIGITALPRESENCES') ? DIGITALPRESENCES : 295,
            'empassignment'       => defined('EMP_ASSIGNMENT_MENU_ID') ? EMP_ASSIGNMENT_MENU_ID : 414,
            'emplanguage'         => defined('EMPLANGUAGE_MENU_ID') ? EMPLANGUAGE_MENU_ID : 433,
            'empeducation'        => defined('EMPEDUCATION_MENU_ID') ? EMPEDUCATION_MENU_ID : 424,
            'empexperience'       => defined('EMPEXPERIENCE_MENU_ID') ? EMPEXPERIENCE_MENU_ID : 437,
            'empskill'            => defined('EMPSKILL_MENU_ID') ? EMPSKILL_MENU_ID : 422,
            'empcertification'    => defined('EMPCERTIFICATION_MENU_ID') ? EMPCERTIFICATION_MENU_ID : 423,
            'empcompensation'     => defined('EMP_COMPENSATION_MENU_ID') ? EMP_COMPENSATION_MENU_ID : 418,
            'empbankaccount'      => defined('EMPBANKACCOUNT_MENU_ID') ? EMPBANKACCOUNT_MENU_ID : 430,
            'emppaymentcard'      => defined('EMPPAYMENTCARD_MENU_ID') ? EMPPAYMENTCARD_MENU_ID : 431,
            'empnationality'      => defined('EMPNATIONALITY_MENU_ID') ? EMPNATIONALITY_MENU_ID : 434,
            'empdocument'         => defined('EMPDOCUMENT_MENU_ID') ? EMPDOCUMENT_MENU_ID : 425,
            'emprelationship'     => defined('EMPRELATIONSHIP_MENU_ID') ? EMPRELATIONSHIP_MENU_ID : 438,
            'emphealthissue'      => defined('EMPHEALTHISSUE_MENU_ID') ? EMPHEALTHISSUE_MENU_ID : 426,
            'empdisability'       => defined('EMPDISABILITY_MENU_ID') ? EMPDISABILITY_MENU_ID : 427,
            'empmilitaryservice'  => defined('EMPMILITARYSERVICE_MENU_ID') ? EMPMILITARYSERVICE_MENU_ID : 428,
            'empveteranstatus'    => defined('EMPVETERANSTATUS_MENU_ID') ? EMPVETERANSTATUS_MENU_ID : 429,
        ];

        $perms = [];
        foreach ($menuMap as $key => $menuId) {
            $perms[$key] = [
                'view'   => (sapp_Global::_checkprivileges($menuId, $this->_loginuserGroup, $this->_loginuserRole, 'view') === 'Yes'),
                'add'    => (sapp_Global::_checkprivileges($menuId, $this->_loginuserGroup, $this->_loginuserRole, 'add') === 'Yes'),
                'edit'   => (sapp_Global::_checkprivileges($menuId, $this->_loginuserGroup, $this->_loginuserRole, 'edit') === 'Yes'),
                'delete' => (sapp_Global::_checkprivileges($menuId, $this->_loginuserGroup, $this->_loginuserRole, 'delete') === 'Yes'),
            ];
        }

        return $perms;
    }
}
