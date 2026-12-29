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
 * Employee Experience Controller
 *
 * Manages CRUD, DataGrid, secure relieving-letter uploads, and Employee Profile
 * integration for `main_emp_experience`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmpexperienceController extends Zend_Controller_Action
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

    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Empexperience();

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
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empexperience';
        } catch (\Throwable $e) {
            error_log('Empexperience Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    public function viewAction()
    {
        $id   = (int)$this->getRequest()->getParam('id', 0);
        $row  = ($id > 0) ? $this->_model->getRecordById($id) : null;
        $form = $this->_prepareForm($id, true);

        if (!$row) {
            $this->view->nodata = true;
        } else {
            $this->view->history         = $this->_model->getByEmployee((int)$row['employee_id'], false);
            $this->view->attestationFile = $row['attestation_file'];
        }

        $this->view->form           = $form;
        $this->view->id             = $id;
        $this->view->controllername = 'empexperience';
        $this->view->menu_id        = $this->_getMenuId();
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empexperience';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE (Alphabetical)
     * ================================================================================= */

    public function addAction()
    {
        $prefillEmpId = (int)$this->getRequest()->getParam('employee_id', 0);
        $form         = $this->_prepareForm(null, false);

        if ($prefillEmpId > 0 && $form->employee_id->getMultiOption($prefillEmpId)) {
            $form->employee_id->setValue($prefillEmpId);
        }

        $this->view->form          = $form;
        $this->view->returnEmpId   = $prefillEmpId;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empexperience';
        $this->render('save');
    }

    public function editAction()
    {
        $id = (int)$this->getRequest()->getParam('id', 0);
        if ($id <= 0) {
            $this->addAction();
            return;
        }

        $row = $this->_model->getRecordById($id);
        if (!$row) {
            $this->_helper->flashMessenger->addMessage(['error' => 'Employee Experience record not found.']);
            $this->_redirect('empexperience');
            return;
        }

        $this->view->form            = $this->_prepareForm($id, false);
        $this->view->id              = $id;
        $this->view->attestationFile = $row['attestation_file'];
        $this->view->returnEmpId     = (int)$this->getRequest()->getParam('return_emp_id', 0);
        $this->view->activeMenuUrl   = rtrim(BASE_URL, '/') . '/empexperience';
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
            $this->_helper->json(['result' => 'exception', 'message' => 'Employee Experience record not found.']);
            return;
        }

        $form = new Default_Form_Empexperience();
        $this->_populateDropdowns($form);

        if ($existing) {
            $form->getElement('employee_id')->setRequired(false)->clearValidators();
        }

        // Bypass ZF1 Zend_Validate_File_Upload PHP 8.3 TypeError
        $form->removeElement('attestation_file');

        if ($form->isValid($request->getPost())) {
            $employeeId = $existing ? (int)$existing['employee_id'] : (int)$request->getParam('employee_id');

            $attestationName = $existing ? $existing['attestation_file'] : null;
            if (isset($_FILES['attestation_file']) && $_FILES['attestation_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                $fileInfo = $_FILES['attestation_file'];
                if ($fileInfo['error'] !== UPLOAD_ERR_OK) {
                    $this->_helper->json(['attestation_file' => 'File upload failed (error code ' . (int)$fileInfo['error'] . ').']);
                    return;
                }
                if ((int)$fileInfo['size'] > 2097152) {
                    $this->_helper->json(['attestation_file' => 'File size must not exceed 2MB.']);
                    return;
                }
                $ext        = strtolower(pathinfo((string)$fileInfo['name'], PATHINFO_EXTENSION));
                $allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
                $bannedExt  = ['php', 'sh', 'exe', 'phtml'];
                if (in_array($ext, $bannedExt, true) || !in_array($ext, $allowedExt, true)) {
                    $this->_helper->json(['attestation_file' => 'Invalid file type. Allowed: pdf, jpg, jpeg, png, doc, docx.']);
                    return;
                }

                $uploadDir = defined('EXPERIENCE_PREVIEW_UPLOAD_PATH')
                    ? EXPERIENCE_PREVIEW_UPLOAD_PATH
                    : (BASE_PATH . '/uploads/experiencepreview');
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0777, true);
                }
                if (!is_writable($uploadDir)) {
                    $this->_helper->json(['attestation_file' => 'Upload directory is not writable.']);
                    return;
                }

                $safeName = 'empexp_' . $employeeId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (!is_uploaded_file($fileInfo['tmp_name']) || !move_uploaded_file($fileInfo['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $safeName)) {
                    $this->_helper->json(['attestation_file' => 'Failed to save uploaded document.']);
                    return;
                }
                $attestationName = $safeName;
            }

            $db = Zend_Db_Table::getDefaultAdapter();
            $startedTx = false;
            if (!$db->getConnection()->inTransaction()) {
                $db->beginTransaction();
                $startedTx = true;
            }

            try {
                $toDateRaw = trim((string)$request->getParam('to_date', ''));
                $webRaw    = trim((string)$request->getParam('company_website', ''));
                $respRaw   = trim((string)$request->getParam('responsibilities', ''));
                $reasonRaw = trim((string)$request->getParam('reason_for_leaving', ''));
                $refName   = trim((string)$request->getParam('reference_name', ''));
                $refPhone  = trim((string)$request->getParam('reference_contact', ''));
                $refEmail  = strtolower(trim((string)$request->getParam('reference_email', '')));
                $descRaw   = trim((string)$request->getParam('description', ''));

                $data = [
                    'employee_id'        => $employeeId,
                    'company_name'       => trim((string)$request->getParam('company_name', '')),
                    'company_website'    => ($webRaw !== '') ? $webRaw : null,
                    'designation'        => trim((string)$request->getParam('designation', '')),
                    'from_date'          => trim((string)$request->getParam('from_date', '')),
                    'to_date'            => ($toDateRaw !== '') ? $toDateRaw : null,
                    'responsibilities'   => ($respRaw !== '') ? $respRaw : null,
                    'reason_for_leaving' => ($reasonRaw !== '') ? $reasonRaw : null,
                    'reference_name'     => ($refName !== '') ? $refName : null,
                    'reference_contact'  => ($refPhone !== '') ? $refPhone : null,
                    'reference_email'    => ($refEmail !== '') ? $refEmail : null,
                    'attestation_file'   => $attestationName,
                    'description'        => ($descRaw !== '') ? $descRaw : null,
                    'isactive'           => (int)$request->getParam('isactive', 1),
                ];

                $actionFlag = ($id > 0) ? 2 : 1;
                $savedId    = $this->_model->saveRecord($data, ($id > 0 ? $id : null));
                $recordId   = ($id > 0) ? $id : (int)$savedId;

                sapp_Global::logManager($this->_getMenuId(), $actionFlag, $this->_loginUserId, $recordId);

                if ($startedTx) {
                    $db->commit();
                }

                $msg = ($actionFlag === 1) ? 'added' : 'updated';
                $this->_helper->flashMessenger->addMessage(['success' => "Employee Experience $msg successfully."]);
                $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
            } catch (\Throwable $e) {
                if ($startedTx && $db->getConnection()->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Empexperience Save Error: ' . $e->getMessage());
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
        $id = (int)$this->getRequest()->getParam('objid', 0);
        if ($id > 0) {
            try {
                $this->_model->deleteRecord($id);
                sapp_Global::logManager($this->_getMenuId(), 3, $this->_loginUserId, $id);
                $this->_helper->json(['msgtype' => 'success', 'message' => 'Employee Experience deleted successfully.']);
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
            error_log('Empexperience Toggle Status Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: INTERNAL HELPERS (Alphabetical)
     * ================================================================================= */

    private function _getMenuId()
    {
        return defined('EMPEXPERIENCE_MENU_ID') ? (int)EMPEXPERIENCE_MENU_ID : 437;
    }

    private function _populateDropdowns(Default_Form_Empexperience $form)
    {
        $empPairs = (new Default_Model_Employee())->getPairs(true);
        $form->employee_id->addMultiOption('', 'Select Employee')->addMultiOptions($empPairs);
    }

    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Empexperience();
        $this->_populateDropdowns($form);

        if (!empty($id)) {
            $data = $this->_model->getRecordById((int)$id);
            if ($data) {
                $form->populate($data);
                $form->getElement('existing_attestation')->setValue((string)($data['attestation_file'] ?? ''));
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
