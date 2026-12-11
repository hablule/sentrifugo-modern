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
 * Employee Document Controller
 *
 * Manages CRUD, DataGrid, secure attachment uploads, and dynamic document metadata
 * workflows for main_emp_document. Designed for standalone and Employee UI tab use.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmpdocumentController extends Zend_Controller_Action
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
        $this->_model   = new Default_Model_Empdocument();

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
            ->addActionContext('getdocumentmeta', 'json')
            ->addActionContext('getemployeedocuments', 'json')
            ->addActionContext('makeactiveinactive', 'json')
            ->addActionContext('save', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Renders the Employee Document DataGrid (global or employee-scoped).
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
            $this->view->menu_id       = defined('EMPDOCUMENT_MENU_ID') ? EMPDOCUMENT_MENU_ID : 425;
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empdocument';
        } catch (\Throwable $e) {
            error_log('Empdocument Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Displays a read-only Employee Document record.
     *
     * @return void
     */
    public function viewAction()
    {
        $id   = (int)$this->getRequest()->getParam('id');
        $form = $this->_prepareForm($id, true);

        $record = $id ? $this->_model->getRecordById($id) : null;
        if (!$record) {
            $this->view->nodata = true;
        }

        $this->view->form           = $form;
        $this->view->id             = $id;
        $this->view->record         = $record;
        $this->view->controllername = 'empdocument';
        $this->view->menu_id        = defined('EMPDOCUMENT_MENU_ID') ? EMPDOCUMENT_MENU_ID : 425;
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empdocument';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Displays the form for adding an Employee Document.
     *
     * @return void
     */
    public function addAction()
    {
        $empId = (int)$this->getRequest()->getParam('emp_id', 0);
        $this->view->form          = $this->_prepareForm(null, false, $empId);
        $this->view->empId         = $empId;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empdocument';
        $this->render('save');
    }

    /**
     * Displays the form for editing an existing Employee Document.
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
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empdocument';
        $this->render('save');
    }

    /**
     * Validates, handles secure file upload, and persists Employee Document records via JSON AJAX.
     *
     * @return void
     */
    public function saveAction()
    {

        try {

            $form    = new Default_Form_Empdocument();
            $request = $this->getRequest();

            if ($request->isPost()) {
                $id             = (int)$request->getParam('id');
                $existingRecord = ($id > 0) ? $this->_model->getRecordById($id) : null;
                $empIdParam     = (int)$request->getParam('emp_id_context', 0);

                $this->_populateBaseDropdowns($form);

                $employeeId = ($id > 0 && $existingRecord)
                    ? (int)$existingRecord['employee_id']
                    : (($empIdParam > 0) ? $empIdParam : (int)$request->getParam('employee_id'));

                // SSOT V.12: Bypass required validation when employee_id is locked
                if (($id > 0 && $existingRecord) || $empIdParam > 0) {
                    $form->getElement('employee_id')->setRequired(false)->clearValidators();
                }

                $documentId = (int)$request->getParam('document_id');
                if ($employeeId > 0) {
                    $form->renewed_from_id->addMultiOptions($this->_model->getPairsByEmployee($employeeId, false, $id));
                }

                $docModel = new Default_Model_Document();
                $docDef   = ($documentId > 0) ? $docModel->getDocumentDefinition($documentId) : null;
                if ($docDef && $docDef['status_value_type'] === 'LIST') {
                    $listModel = new Default_Model_Documentstatuslist();
                    $form->document_status_list_id->addMultiOptions(
                        $listModel->getPairsByDocumentstatus((int)$docDef['document_status_id'], true)
                    );
                }

                $form->removeElement('attestation_file');

                if ($form->isValid($request->getPost())) {
                    if (!$docDef) {
                        $this->_helper->json(['document_id' => ['invalid' => 'Selected document definition could not be found.']]);
                        return;
                    }

                    // Dynamic domain validations driven by main_document definition
                    $errors        = [];
                    $docNumber     = trim((string)$request->getParam('document_number'));
                    $providerId    = (int)$request->getParam('document_provider_id');
                    $statusListId  = (int)$request->getParam('document_status_list_id');
                    $statusText    = trim((string)$request->getParam('status_text'));
                    $issuedDate    = trim((string)$request->getParam('issued_date'));
                    $expiryDate    = trim((string)$request->getParam('expiry_date'));

                    if ((int)$docDef['is_numbered'] === 1 && $docNumber === '') {
                        $errors['document_number'] = 'Document / ID Number is required for this document.';
                    }
                    if ((int)$docDef['requires_provider'] === 1 && $providerId <= 0) {
                        $errors['document_provider_id'] = 'Issuing Provider is required for this document.';
                    }
                    if ((int)$docDef['has_expiry'] === 1 && $expiryDate === '') {
                        $errors['expiry_date'] = 'Expiry Date is required for this document.';
                    }
                    if ($expiryDate !== '' && $issuedDate !== '' && $expiryDate < $issuedDate) {
                        $errors['expiry_date'] = 'Expiry Date cannot precede Issued Date.';
                    }
                    if ($docDef['status_value_type'] === 'LIST' && $statusListId <= 0) {
                        $errors['document_status_list_id'] = 'Please select a status value from the list.';
                    }
                    if ($docDef['status_value_type'] === 'SPECIFIC' && $statusText === '') {
                        $errors['status_text'] = 'Please enter a custom status value.';
                    }
                    if ($docNumber !== '' && $this->_model->checkDuplicate('document_number', $docNumber, $id, $documentId)) {
                        $errors['document_number'] = 'This document number is already registered for the selected document.';
                    }

                    if (!empty($errors)) {
                        $this->_helper->json($errors);
                        return;
                    }

                    // Handle secure file upload via native $_FILES (SSOT VI.10 & VI.11)
                    $attestationName = ($existingRecord) ? $existingRecord['attestation_file'] : null;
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

                        $uploadDir = defined('EMP_DOC_UPLOAD_PATH')
                            ? EMP_DOC_UPLOAD_PATH
                            : (BASE_PATH . '/uploads/employeedocs');
                        if (!is_dir($uploadDir)) {
                            @mkdir($uploadDir, 0777, true);
                        }
                        if (!is_writable($uploadDir)) {
                            $this->_helper->json(['attestation_file' => 'Upload directory is not writable.']);
                            return;
                        }

                        $safeName = 'empdoc_' . $employeeId . '_' . time() . '_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $ext;
                        if (!is_uploaded_file($fileInfo['tmp_name']) || !move_uploaded_file($fileInfo['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $safeName)) {
                            $this->_helper->json(['attestation_file' => 'Failed to store uploaded attestation file.']);
                            return;
                        }
                        $attestationName = $safeName;
                    }

                    $db = Zend_Db_Table::getDefaultAdapter();
                    $startedTransaction = false;
                    if (!$db->getConnection()->inTransaction()) {
                        $db->beginTransaction();
                        $startedTransaction = true;
                    }

                    try {
                        $renewedFromId   = (int)$request->getParam('renewed_from_id');
                        $docTitle        = trim((string)$request->getParam('document_title'));
                        $verificationUrl = trim((string)$request->getParam('verification_url'));

                        $data = [
                            'document_id'             => $documentId,
                            'document_provider_id'    => ($providerId > 0) ? $providerId : null,
                            'document_status_list_id' => ($docDef['status_value_type'] === 'LIST') ? $statusListId : null,
                            'status_text'             => ($docDef['status_value_type'] === 'SPECIFIC') ? $statusText : null,
                            'renewed_from_id'         => ($renewedFromId > 0 && $renewedFromId !== $id) ? $renewedFromId : null,
                            'document_title'          => ($docTitle !== '') ? $docTitle : null,
                            'document_number'         => ($docNumber !== '') ? $docNumber : null,
                            'issued_date'             => $issuedDate,
                            'expiry_date'             => ($expiryDate !== '') ? $expiryDate : null,
                            'verification_url'        => ($verificationUrl !== '') ? $verificationUrl : null,
                            'attestation_file'         => $attestationName,
                            'description'             => trim((string)$request->getParam('description')),
                            'isactive'                => (int)$request->getParam('isactive', 1)
                        ];

                        if ($id === 0) {
                            $data['employee_id'] = $employeeId;
                        }

                        $actionFlag = ($id > 0) ? 2 : 1;
                        $savedId    = $this->_model->saveRecord($data, $id > 0 ? $id : null);
                        $recordId   = ($id > 0) ? $id : $savedId;

                        $menuId = defined('EMPDOCUMENT_MENU_ID') ? EMPDOCUMENT_MENU_ID : 425;
                        sapp_Global::logManager($menuId, $actionFlag, $this->_loginUserId, $recordId);

                        if ($startedTransaction) {
                            $db->commit();
                        }

                        $msg = ($actionFlag === 1) ? 'added' : 'updated';
                        $this->_helper->flashMessenger->addMessage(['success' => "Employee Document $msg successfully."]);

                        $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                    } catch (\Throwable $e) {
                        if ($startedTransaction) {
                            $db->rollBack();
                        }
                        error_log('Empdocument Save Error: ' . $e->getMessage());
                        $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the record.']);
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
     * Soft-deletes an Employee Document record via AJAX.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int)$this->getRequest()->getParam('objid');
        if ($id) {
            try {
                $this->_model->deleteRecord($id);

                $menuId = defined('EMPDOCUMENT_MENU_ID') ? EMPDOCUMENT_MENU_ID : 425;
                sapp_Global::logManager($menuId, 3, $this->_loginUserId, $id);

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Employee Document deleted successfully.']);
            } catch (\Throwable $e) {
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggles the active/inactive status of an Employee Document via AJAX.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int)$this->getRequest()->getParam('id');
            $status = (int)$this->getRequest()->getParam('status');

            $this->_model->toggleStatus($id, $status);

            $menuId = defined('EMPDOCUMENT_MENU_ID') ? EMPDOCUMENT_MENU_ID : 425;
            sapp_Global::logManager($menuId, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Empdocument Status Toggle Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: AJAX & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * AJAX endpoint returning document behavior flags and controlled status values.
     *
     * @return void
     */
    public function getdocumentmetaAction()
    {
        $documentId = (int)$this->getRequest()->getParam('document_id');
        if ($documentId <= 0) {
            $this->_helper->json(['found' => false]);
            return;
        }

        $docModel = new Default_Model_Document();
        $docDef   = $docModel->getDocumentDefinition($documentId);
        if (!$docDef) {
            $this->_helper->json(['found' => false]);
            return;
        }

        $statusOptions = [];
        if ($docDef['status_value_type'] === 'LIST') {
            $listModel     = new Default_Model_Documentstatuslist();
            $statusOptions = $listModel->getPairsByDocumentstatus((int)$docDef['document_status_id'], true);
        }

        $this->_helper->json([
            'found'               => true,
            'is_numbered'         => (int)$docDef['is_numbered'],
            'has_expiry'          => (int)$docDef['has_expiry'],
            'requires_provider'   => (int)$docDef['requires_provider'],
            'is_work_eligibility' => (int)$docDef['is_work_eligibility'],
            'status_value_type'   => $docDef['status_value_type'],
            'status_options'      => $statusOptions
        ]);
    }

    /**
     * AJAX endpoint returning prior documents for an employee (for renewal linking).
     *
     * @return void
     */
    public function getemployeedocumentsAction()
    {
        $employeeId = (int)$this->getRequest()->getParam('employee_id');
        $excludeId  = (int)$this->getRequest()->getParam('exclude_id', 0);
        $pairs      = $this->_model->getPairsByEmployee($employeeId, false, $excludeId);
        $this->_helper->json($pairs);
    }

    /**
     * Populates static lookup dropdowns on the form.
     *
     * @param Default_Form_Empdocument $form
     * @return void
     */
    private function _populateBaseDropdowns(Default_Form_Empdocument $form)
    {
        $docModel  = new Default_Model_Document();
        $provModel = new Default_Model_Documentprovider();

        $form->employee_id->addMultiOptions($this->_model->getEmployeePairs());
        $form->document_id->addMultiOptions($docModel->getPairs(true));
        $form->document_provider_id->addMultiOptions($provModel->getPairs(true));
    }

    /**
     * Prepares and populates the form for Add, Edit, or View mode.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @param int      $empId
     * @return Default_Form_Empdocument
     */
    private function _prepareForm($id = null, $readonly = false, $empId = 0)
    {
        $form = new Default_Form_Empdocument();
        $this->_populateBaseDropdowns($form);
        $this->view->existingAttachment = null;
        $this->view->isEmployeeLocked   = false;

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
                $form->renewed_from_id->addMultiOptions(
                    $this->_model->getPairsByEmployee((int)$data['employee_id'], false, $id)
                );

                $docModel = new Default_Model_Document();
                $docDef   = $docModel->getDocumentDefinition((int)$data['document_id']);
                if ($docDef && $docDef['status_value_type'] === 'LIST') {
                    $listModel = new Default_Model_Documentstatuslist();
                    $form->document_status_list_id->addMultiOptions(
                        $listModel->getPairsByDocumentstatus((int)$docDef['document_status_id'], true)
                    );
                }

                $form->populate($data);
                $form->getElement('submit')->setLabel('Update');
                $this->view->existingAttachment = $data['attestation_file'] ?? null;

                if (!$readonly) {
                    $form->getElement('employee_id')->setAttrib('disabled', 'disabled');
                    $this->view->isEmployeeLocked = true;
                }
            }
        } elseif ($empId > 0) {
            $form->employee_id->setValue($empId)->setAttrib('disabled', 'disabled');
            $form->renewed_from_id->addMultiOptions($this->_model->getPairsByEmployee($empId, false));
            $this->view->isEmployeeLocked = true;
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
