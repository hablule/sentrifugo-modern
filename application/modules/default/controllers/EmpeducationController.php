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
 * Employee Education Controller
 *
 * Manages CRUD, Grid, academic credential validation, and transcript/diploma
 * attachment uploads for Employee Education records.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmpeducationController extends Zend_Controller_Action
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
        $this->_model   = new Default_Model_Empeducation();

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
     * Renders the Employee Education DataGrid (supports optional employee_id scope).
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
            $this->view->menu_id       = defined('EMPEDUCATION_MENU_ID') ? EMPEDUCATION_MENU_ID : 424;
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empeducation';
        } catch (\Throwable $e) {
            error_log('Empeducation Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV == 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Renders a read-only view of an Employee Education record and full academic history.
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
            $this->view->history         = $this->_model->getByEmployee((int)$row['employee_id'], false);
            $this->view->attestationFile = $row['attestation_file'];
        }

        $this->view->form           = $form;
        $this->view->id             = $id;
        $this->view->controllername = 'empeducation';
        $this->view->menu_id        = defined('EMPEDUCATION_MENU_ID') ? EMPEDUCATION_MENU_ID : 424;
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empeducation';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Displays the Add Employee Education form (supports optional /employee_id/[id]).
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
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empeducation';
        $this->render('save');
    }

    /**
     * Displays the Edit Employee Education form (locks employee identity per SSOT V.12).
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
            $this->_helper->flashMessenger->addMessage(['error' => 'Employee Education record not found.']);
            $this->_redirect('empeducation');
            return;
        }

        $this->view->form            = $this->_prepareForm($id, false);
        $this->view->attestationFile = $row['attestation_file'];
        $this->view->activeMenuUrl   = rtrim(BASE_URL, '/') . '/empeducation';
        $this->render('save');
    }

    /**
     * Persists an Employee Education record via AJAX JSON submission.
     *
     * @return void
     */
    public function saveAction()
    {

        try {

            $form    = new Default_Form_Empeducation();
            $request = $this->getRequest();

            if ($request->isPost()) {
                $id       = (int)$request->getParam('id');
                $existing = ($id > 0) ? $this->_model->getRecordById($id) : null;

                if ($id > 0 && !$existing) {
                    $this->_helper->json(['result' => 'exception', 'message' => 'Employee Education record not found.']);
                    return;
                }

                $this->_populateDropdowns($form);

                if ($existing) {
                    $form->getElement('employee_id')->setRequired(false)->clearValidators();
                }

                $form->removeElement('attestation_file');

                if ($form->isValid($request->getPost())) {
                    $employeeId = ($existing) ? (int)$existing['employee_id'] : (int)$request->getParam('employee_id');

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

                        $uploadDir = defined('EDUCATION_PREVIEW_UPLOAD_PATH')
                            ? EDUCATION_PREVIEW_UPLOAD_PATH
                            : (BASE_PATH . '/uploads/educationpreview');
                        if (!is_dir($uploadDir)) {
                            @mkdir($uploadDir, 0777, true);
                        }
                        if (!is_writable($uploadDir)) {
                            $this->_helper->json(['attestation_file' => 'Upload directory is not writable.']);
                            return;
                        }

                        $safeName = 'empedu_' . $employeeId . '_' . time() . '_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $ext;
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
                        $startDate     = trim((string)$request->getParam('start_date', ''));
                        $endDate       = trim((string)$request->getParam('end_date', ''));
                        $scoreAchieved = trim((string)$request->getParam('score_achieved', ''));
                        $scoreMax      = trim((string)$request->getParam('score_max', ''));
                        $summary       = trim((string)$request->getParam('course_summary', ''));
                        $descVal       = trim((string)$request->getParam('description', ''));

                        $data = [
                            'employee_id'      => $employeeId,
                            'institution_id'   => (int)$request->getParam('institution_id'),
                            'study_level_id'   => (int)$request->getParam('study_level_id'),
                            'study_field_id'   => (int)$request->getParam('study_field_id'),
                            'status'           => trim((string)$request->getParam('status', 'Graduated')),
                            'start_date'       => ($startDate !== '') ? $startDate : null,
                            'end_date'         => ($endDate !== '') ? $endDate : null,
                            'score_achieved'   => ($scoreAchieved !== '') ? $scoreAchieved : null,
                            'score_max'        => ($scoreMax !== '') ? $scoreMax : null,
                            'course_summary'   => ($summary !== '') ? $summary : null,
                            'attestation_file' => $attestationName,
                            'description'      => ($descVal !== '') ? $descVal : null,
                            'isactive'         => (int)$request->getParam('isactive', 1)
                        ];

                        $actionFlag = ($id > 0) ? 2 : 1;
                        $savedId    = $this->_model->saveRecord($data, ($id > 0 ? $id : null));
                        $recordId   = ($id > 0) ? $id : $savedId;

                        $menuId = defined('EMPEDUCATION_MENU_ID') ? EMPEDUCATION_MENU_ID : 424;
                        sapp_Global::logManager($menuId, $actionFlag, $this->_loginUserId, $recordId);

                        if ($startedTransaction) {
                            $db->commit();
                        }

                        $msg = ($actionFlag == 1) ? 'Added' : 'Updated';
                        $this->_helper->flashMessenger->addMessage(['success' => "Employee Education $msg successfully."]);
                        $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                    } catch (\Throwable $e) {
                        if ($startedTransaction && $db->getConnection()->inTransaction()) {
                            $db->rollBack();
                        }
                        error_log('Empeducation Save Error: ' . $e->getMessage());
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
     * Soft-deletes an Employee Education record via AJAX.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int)$this->getRequest()->getParam('objid');
        if ($id) {
            try {
                $this->_model->deleteRecord($id);

                $menuId = defined('EMPEDUCATION_MENU_ID') ? EMPEDUCATION_MENU_ID : 424;
                sapp_Global::logManager($menuId, 3, $this->_loginUserId, $id);

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Employee Education deleted successfully.']);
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

            $menuId = defined('EMPEDUCATION_MENU_ID') ? EMPEDUCATION_MENU_ID : 424;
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
     * Populates Employee, Institution, Study Level, and Study Field dropdowns (SSOT VI.12).
     *
     * @param Default_Form_Empeducation $form
     * @return void
     */
    private function _populateDropdowns(Default_Form_Empeducation $form)
    {
        $db = $this->_model->getAdapter();
        $empPairs = $db->fetchPairs(
            $db->select()
                ->from('main_employee', ['id', 'userfullname'])
                ->where('isactive = 1')
                ->order('userfullname ASC')
        );
        $form->employee_id->addMultiOption('', 'Select Employee')->addMultiOptions($empPairs);

        $instModel  = new Default_Model_Institution();
        $levelModel = new Default_Model_Studylevel();
        $fieldModel = new Default_Model_Studyfield();

        $form->institution_id->addMultiOption('', 'Select Institution')
            ->addMultiOptions($instModel->getPairs(true));

        $form->study_level_id->addMultiOption('', 'Select Study Level')
            ->addMultiOptions($levelModel->getPairs(true));

        $form->study_field_id->addMultiOption('', 'Select Study Field')
            ->addMultiOptions($fieldModel->getPairs(true));
    }

    /**
     * Populates the Employee Education form and configures Edit/View locking.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Empeducation
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Empeducation();
        $this->_populateDropdowns($form);

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
                $form->populate($data);
                $form->getElement('existing_attestation')->setValue((string)($data['attestation_file'] ?? ''));
                $form->getElement('submit')->setLabel('Update');

                if (!$readonly) {
                    $form->getElement('employee_id')->setAttrib('disabled', 'disabled');
                }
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
