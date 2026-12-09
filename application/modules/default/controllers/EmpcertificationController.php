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
 * Employee Certification Controller
 *
 * Manages CRUD, Grid, renewal chains, provider auto-resolution, and certificate
 * attachment uploads for Employee Certifications.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmpcertificationController extends Zend_Controller_Action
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
        $this->_model   = new Default_Model_Empcertification();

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
            ->addActionContext('getcertmeta', 'json')
            ->addActionContext('getemployeecerts', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Renders the Employee Certifications DataGrid (supports optional employee_id scope).
     *
     * @return void
     */
    public function indexAction()
    {
        try {
            $request    = $this->getRequest();
            $call       = $request->getParam('call');
            $employeeId = (int)$request->getParam('employee_id', 0);
            if ($call == 'ajaxcall') {
                $this->_helper->layout->disableLayout();
            }

            $searchData    = (string)$request->getParam('searchData', '');
            $refresh       = $request->getParam('refresh');
            $dashboardcall = $request->getParam('dashboradcall');
            $page          = $request->getParam('page', 1);

            $sort    = $request->getParam('sort', 'ASC');
            $by      = $request->getParam('by', 'employee_name');
            $perPage = ($dashboardcall == 'Yes')
                ? $request->getParam('per_page', DASHBOARD_PERPAGE)
                : $request->getParam('per_page', PERPAGE);

            if ($refresh == 'refresh') {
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
            $this->view->menu_id       = defined('EMPCERTIFICATION_MENU_ID') ? EMPCERTIFICATION_MENU_ID : 423;
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empcertification';
        } catch (\Throwable $e) {
            error_log('Empcertification Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV == 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Renders a read-only view of an Employee Certification and its renewal chain.
     *
     * @return void
     */
    public function viewAction()
    {
        $id   = (int)$this->getRequest()->getParam('id');
        $row  = ($id > 0) ? $this->_model->getRecordById($id) : null;
        $form = $this->_prepareForm($id, true);

        if (!$row) {
            $this->view->nodata = true;
        } else {
            $allEmpCerts = $this->_model->getByEmployee((int)$row['employee_id'], false);
            $history     = array_values(array_filter($allEmpCerts, function ($item) use ($row) {
                return (int)$item['certificate_id'] === (int)$row['certificate_id'];
            }));
            $this->view->history         = $history;
            $this->view->attestationFile = $row['attestation_file'];
            $this->view->verificationUrl = $row['verification_url'];
        }

        $this->view->form           = $form;
        $this->view->id             = $id;
        $this->view->controllername = 'empcertification';
        $this->view->menu_id        = defined('EMPCERTIFICATION_MENU_ID') ? EMPCERTIFICATION_MENU_ID : 423;
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empcertification';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Displays the Add Employee Certification form (supports optional /employee_id/[id]).
     *
     * @return void
     */
    public function addAction()
    {
        $prefillEmpId = (int)$this->getRequest()->getParam('employee_id', 0);
        $form         = $this->_prepareForm(null, false, ($prefillEmpId > 0 ? $prefillEmpId : null));

        if ($prefillEmpId > 0 && $form->employee_id->getMultiOption($prefillEmpId)) {
            $form->employee_id->setValue($prefillEmpId);
        }

        $this->view->form          = $form;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empcertification';
        $this->render('save');
    }

    /**
     * Displays the Edit Employee Certification form (locks employee identity per SSOT V.12).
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

        $row = $this->_model->getRecordById($id);
        if (!$row) {
            $this->_helper->flashMessenger->addMessage(['error' => 'Employee Certification record not found.']);
            $this->_redirect('empcertification');
            return;
        }

        $this->view->form            = $this->_prepareForm($id, false);
        $this->view->attestationFile = $row['attestation_file'];
        $this->view->activeMenuUrl   = rtrim(BASE_URL, '/') . '/empcertification';
        $this->render('save');
    }

    /**
     * Persists an Employee Certification record via AJAX JSON submission.
     *
     * @return void
     */
    public function saveAction()
    {

        try {

            $form    = new Default_Form_Empcertification();
            $request = $this->getRequest();

            if ($request->isPost()) {
                $id       = (int)$request->getParam('id');
                $existing = ($id > 0) ? $this->_model->getRecordById($id) : null;

                if ($id > 0 && !$existing) {
                    $this->_helper->json(['result' => 'exception', 'message' => 'Employee Certification record not found.']);
                    return;
                }

                $employeeId = ($existing) ? (int)$existing['employee_id'] : (int)$request->getParam('employee_id');
                $this->_populateDropdowns($form, $employeeId, ($id > 0 ? $id : null));

                if ($existing) {
                    $form->getElement('employee_id')->setRequired(false)->clearValidators();
                }

                $form->removeElement('attestation_file');

                if ($form->isValid($request->getPost())) {

                    // Handle secure file upload via native $_FILES (SSOT VI.10 & VI.11)
                    $attestationName = ($existing) ? $existing['attestation_file'] : null;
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

                        $uploadDir = defined('CERTIFICATE_PREVIEW_UPLOAD_PATH')
                            ? CERTIFICATE_PREVIEW_UPLOAD_PATH
                            : (BASE_PATH . '/uploads/certificatepreview');
                        if (!is_dir($uploadDir)) {
                            @mkdir($uploadDir, 0777, true);
                        }
                        if (!is_writable($uploadDir)) {
                            $this->_helper->json(['attestation_file' => 'Upload directory is not writable.']);
                            return;
                        }

                        $safeName = 'empcert_' . $employeeId . '_' . time() . '_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $ext;
                        if (!is_uploaded_file($fileInfo['tmp_name']) || !move_uploaded_file($fileInfo['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $safeName)) {
                            $this->_helper->json(['attestation_file' => 'Failed to store uploaded attestation file.']);
                            return;
                        }
                        $attestationName = $safeName;
                    }

                    $db = Zend_Db_Table::getDefaultAdapter();
                    $startedTransaction = !$db->getConnection()->inTransaction();
                    if ($startedTransaction) {
                        $db->beginTransaction();
                    }

                    try {
                        $provRaw    = trim((string)$request->getParam('provider_id', ''));
                        $renewRaw   = trim((string)$request->getParam('renewed_from_id', ''));
                        $credNum    = trim((string)$request->getParam('credential_number', ''));
                        $verifyUrl  = trim((string)$request->getParam('verification_url', ''));
                        $expiryDate = trim((string)$request->getParam('expiry_date', ''));
                        $summary    = trim((string)$request->getParam('course_summary', ''));
                        $descVal    = trim((string)$request->getParam('description', ''));

                        $data = [
                            'employee_id'       => $employeeId,
                            'certificate_id'    => (int)$request->getParam('certificate_id'),
                            'provider_id'       => ($provRaw !== '' && (int)$provRaw > 0) ? (int)$provRaw : null,
                            'renewed_from_id'   => ($renewRaw !== '' && (int)$renewRaw > 0) ? (int)$renewRaw : null,
                            'credential_number' => ($credNum !== '') ? $credNum : null,
                            'verification_url'  => ($verifyUrl !== '') ? $verifyUrl : null,
                            'credential_status' => trim((string)$request->getParam('credential_status', 'Active')),
                            'issued_date'       => trim((string)$request->getParam('issued_date')),
                            'expiry_date'       => ($expiryDate !== '') ? $expiryDate : null,
                            'course_summary'    => ($summary !== '') ? $summary : null,
                            'attestation_file'  => $attestationName,
                            'description'       => ($descVal !== '') ? $descVal : null,
                            'isactive'          => (int)$request->getParam('isactive', 1)
                        ];

                        $actionFlag = ($id > 0) ? 2 : 1;
                        $savedId    = $this->_model->saveRecord($data, ($id > 0 ? $id : null));
                        $recordId   = ($id > 0) ? $id : $savedId;

                        $menuId = defined('EMPCERTIFICATION_MENU_ID') ? EMPCERTIFICATION_MENU_ID : 423;
                        sapp_Global::logManager($menuId, $actionFlag, $this->_loginUserId, $recordId);

                        if ($startedTransaction) {
                            $db->commit();
                        }

                        $msg = ($actionFlag == 1) ? 'Added' : 'Updated';
                        $this->_helper->flashMessenger->addMessage(['success' => "Employee Certification $msg successfully."]);
                        $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                    } catch (\Throwable $e) {
                        if ($startedTransaction && $db->getConnection()->inTransaction()) {
                            $db->rollBack();
                        }
                        error_log('Empcertification Save Error: ' . $e->getMessage());
                        $this->_helper->json(['result' => 'exception', 'message' => $e->getMessage()]);
                    }
                } else {
                    $this->_helper->json($form->getMessages());
                }
            }
        } catch (\Throwable $fatal) {
            error_log(static::class . ' Save Fatal: ' . $fatal->getMessage());
            $this->_helper->json([
                'result'  => 'exception',
                'message' => $fatal->getMessage()
            ]);
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes an Employee Certification record via AJAX.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int)$this->getRequest()->getParam('objid');
        if ($id) {
            try {
                $this->_model->deleteRecord($id);

                $menuId = defined('EMPCERTIFICATION_MENU_ID') ? EMPCERTIFICATION_MENU_ID : 423;
                sapp_Global::logManager($menuId, 3, $this->_loginUserId, $id);

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Employee Certification deleted successfully.']);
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

            $menuId = defined('EMPCERTIFICATION_MENU_ID') ? EMPCERTIFICATION_MENU_ID : 423;
            sapp_Global::logManager($menuId, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: AJAX & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * AJAX endpoint returning a Certificate's default provider metadata.
     *
     * @return void
     */
    public function getcertmetaAction()
    {
        $certId = (int)$this->getRequest()->getParam('certificate_id');
        if ($certId <= 0) {
            $this->_helper->json(['error' => 'Invalid certificate ID.']);
            return;
        }

        $meta = $this->_model->getCertificateMeta($certId);
        if (!$meta) {
            $this->_helper->json(['error' => 'Certificate not found.']);
            return;
        }

        $this->_helper->json($meta);
    }

    /**
     * AJAX endpoint returning existing certification instances for an employee
     * to populate the Renewal dropdown.
     *
     * @return void
     */
    public function getemployeecertsAction()
    {
        $employeeId = (int)$this->getRequest()->getParam('employee_id');
        $excludeId  = (int)$this->getRequest()->getParam('exclude_id', 0);

        if ($employeeId <= 0) {
            $this->_helper->json([]);
            return;
        }

        $pairs = $this->_model->getPairsByEmployee($employeeId, false, ($excludeId > 0 ? $excludeId : null));
        $this->_helper->json($pairs);
    }

    /**
     * Populates Employee, Certificate, Provider, and Renewal dropdowns (SSOT VI.12).
     *
     * @param Default_Form_Empcertification $form
     * @param int|null                      $employeeId
     * @param int|null                      $excludeId
     * @return void
     */
    private function _populateDropdowns(Default_Form_Empcertification $form, $employeeId = null, $excludeId = null)
    {
        $db = $this->_model->getAdapter();
        $empPairs = $db->fetchPairs(
            $db->select()
                ->from('main_employee', ['id', 'userfullname'])
                ->where('isactive = 1')
                ->order('userfullname ASC')
        );
        $form->employee_id->addMultiOption('', 'Select Employee')->addMultiOptions($empPairs);

        $certModel = new Default_Model_Certificate();
        $provModel = new Default_Model_Certificateprovider();

        $form->certificate_id->addMultiOption('', 'Select Certificate')
            ->addMultiOptions($certModel->getPairs(true));

        $form->provider_id->addMultiOption('', 'Vendor-Agnostic / None')
            ->addMultiOptions($provModel->getPairs(true));

        $form->renewed_from_id->addMultiOption('', 'New Issuance (Not a Renewal)');
        if (!empty($employeeId) && (int)$employeeId > 0) {
            $form->renewed_from_id->addMultiOptions(
                $this->_model->getPairsByEmployee((int)$employeeId, false, $excludeId)
            );
        }
    }

    /**
     * Populates the Employee Certification form and configures Edit/View locking.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @param int|null $prefillEmployeeId
     * @return Default_Form_Empcertification
     */
    private function _prepareForm($id = null, $readonly = false, $prefillEmployeeId = null)
    {
        $form = new Default_Form_Empcertification();
        $data = ($id) ? $this->_model->getRecordById($id) : null;

        $empId = ($data) ? (int)$data['employee_id'] : $prefillEmployeeId;
        $this->_populateDropdowns($form, $empId, $id);

        if ($data) {
            $form->populate($data);
            $form->getElement('existing_attestation')->setValue((string)($data['attestation_file'] ?? ''));
            $form->getElement('submit')->setLabel('Update');

            if (!$readonly) {
                $form->getElement('employee_id')->setAttrib('disabled', 'disabled');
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
