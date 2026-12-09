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
 * Employee Skill Controller
 *
 * Manages CRUD, Grid, effective-dated progression, attestation uploads, and
 * dynamic skill measurement metadata for Employee Skills.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmpskillController extends Zend_Controller_Action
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
        $this->_model   = new Default_Model_Empskill();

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
            ->addActionContext('getmeasurementmeta', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Renders the Employee Skills DataGrid (supports optional employee_id scope).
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
            $this->view->menu_id       = defined('EMPSKILL_MENU_ID') ? EMPSKILL_MENU_ID : 422;
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empskill';
        } catch (\Throwable $e) {
            error_log('Empskill Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV == 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Renders a read-only view of an Employee Skill slice and its full progression timeline.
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
            $allEmpSkills = $this->_model->getByEmployee((int)$row['employee_id'], false);
            $timeline     = array_values(array_filter($allEmpSkills, function ($item) use ($row) {
                return (int)$item['skill_id'] === (int)$row['skill_id'];
            }));
            $this->view->timeline          = $timeline;
            $this->view->attestationFile   = $row['attestation_file'];
            $this->view->measurementCtx    = $this->_model->getSkillMeasurementContext((int)$row['skill_id']);
        }

        $this->view->form           = $form;
        $this->view->id             = $id;
        $this->view->controllername = 'empskill';
        $this->view->menu_id        = defined('EMPSKILL_MENU_ID') ? EMPSKILL_MENU_ID : 422;
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empskill';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Displays the Add Employee Skill form (supports optional /employee_id/[id] pre-fill).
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

        $this->view->form           = $form;
        $this->view->isEditCurrent  = false;
        $this->view->measurementCtx = null;
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empskill';
        $this->render('save');
    }

    /**
     * Displays the Edit Employee Skill form (locks employee and skill identities per SSOT V.12).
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
            $this->_helper->flashMessenger->addMessage(['error' => 'Employee Skill record not found.']);
            $this->_redirect('empskill');
            return;
        }

        $this->view->form            = $this->_prepareForm($id, false);
        $this->view->isEditCurrent   = ($row['effective_to'] === null);
        $this->view->attestationFile = $row['attestation_file'];
        $this->view->measurementCtx  = $this->_model->getSkillMeasurementContext((int)$row['skill_id']);
        $this->view->activeMenuUrl   = rtrim(BASE_URL, '/') . '/empskill';
        $this->render('save');
    }

    /**
     * Persists an Employee Skill record (correction or effective-dated progression) via AJAX JSON.
     *
     * @return void
     */
    public function saveAction()
    {
        try {

            $form    = new Default_Form_Empskill();
            $request = $this->getRequest();

            if ($request->isPost()) {
                $id       = (int)$request->getParam('id');
                $existing = ($id > 0) ? $this->_model->getRecordById($id) : null;

                if ($id > 0 && !$existing) {
                    $this->_helper->json(['result' => 'exception', 'message' => 'Employee Skill record not found.']);
                    return;
                }

                $skillId = ($existing) ? (int)$existing['skill_id'] : (int)$request->getParam('skill_id');
                $this->_populateDropdowns($form, $skillId);

                // SSOT V.12: Bypass required validators for locked fields during Edit
                if ($existing) {
                    $form->getElement('employee_id')->setRequired(false)->clearValidators();
                    $form->getElement('skill_id')->setRequired(false)->clearValidators();
                }

                $form->removeElement('attestation_file'); 

                if ($form->isValid($request->getPost())) {
                    $employeeId = ($existing) ? (int)$existing['employee_id'] : (int)$request->getParam('employee_id');
                    $saveMode   = ($existing && $existing['effective_to'] === null)
                        ? trim((string)$request->getParam('save_mode', 'correction'))
                        : 'correction';

                    // Validate skill leaf-node + LIST/SPECIFIC measurement payload
                    try {
                        $measClean = $this->_model->validateSkillMeasurementPayload(
                            $skillId,
                            $request->getParam('measurement_index_id'),
                            $request->getParam('measurement_value')
                        );
                    } catch (\Throwable $valEx) {
                        $ctx = $this->_model->getSkillMeasurementContext($skillId);
                        $errKey = ($ctx && $ctx['value_type'] === 'SPECIFIC') ? 'measurement_value' : 'measurement_index_id';
                        if ($ctx && (int)$ctx['is_summary'] === 1) {
                            $errKey = 'skill_id';
                        }
                        $this->_helper->json([$errKey => $valEx->getMessage()]);
                        return;
                    }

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

                        $uploadDir = defined('SKILL_PREVIEW_UPLOAD_PATH')
                            ? SKILL_PREVIEW_UPLOAD_PATH
                            : (BASE_PATH . '/uploads/skillpreview');
                        if (!is_dir($uploadDir)) {
                            @mkdir($uploadDir, 0777, true);
                        }
                        if (!is_writable($uploadDir)) {
                            $this->_helper->json(['attestation_file' => 'Upload directory is not writable.']);
                            return;
                        }

                        $safeName = 'empskill_' . $employeeId . '_' . time() . '_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $ext;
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
                        $compRaw = trim((string)$request->getParam('competency_level_id', ''));
                        $effTo   = trim((string)$request->getParam('effective_to', ''));
                        $descVal = trim((string)$request->getParam('description', ''));

                        $data = [
                            'employee_id'          => $employeeId,
                            'skill_id'             => $skillId,
                            'skill_source_id'      => (int)$request->getParam('skill_source_id'),
                            'measurement_index_id' => $measClean['measurement_index_id'],
                            'measurement_value'    => $measClean['measurement_value'],
                            'competency_level_id'  => ($compRaw !== '' && (int)$compRaw > 0) ? (int)$compRaw : null,
                            'acquired_since'       => trim((string)$request->getParam('acquired_since')),
                            'effective_from'       => trim((string)$request->getParam('effective_from')),
                            'effective_to'         => ($saveMode === 'progression' || $effTo === '') ? null : $effTo,
                            'attestation_file'     => $attestationName,
                            'description'          => ($descVal !== '') ? $descVal : null,
                            'isactive'             => (int)$request->getParam('isactive', 1)
                        ];

                        $savedResult = $this->_model->saveRecord($data, ($id > 0 ? $id : null), $saveMode);
                        $actionFlag  = ($id > 0 && $saveMode !== 'progression') ? 2 : 1;
                        $recordId    = ($savedResult === 'update') ? $id : (int)$savedResult;

                        $menuId = defined('EMPSKILL_MENU_ID') ? EMPSKILL_MENU_ID : 422;
                        sapp_Global::logManager($menuId, $actionFlag, $this->_loginUserId, $recordId);

                        if ($startedTransaction) {
                            $db->commit();
                        }

                        $msg = ($saveMode === 'progression')
                            ? 'Proficiency progression logged'
                            : (($actionFlag == 1) ? 'Added' : 'Updated');
                        $this->_helper->flashMessenger->addMessage(['success' => "Employee Skill $msg successfully."]);
                        $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                    } catch (\Throwable $e) {
                        if ($startedTransaction && $db->getConnection()->inTransaction()) {
                            $db->rollBack();
                        }
                        error_log('Empskill Save Error: ' . $e->getMessage());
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
     * Soft-deletes an Employee Skill record via AJAX.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int)$this->getRequest()->getParam('objid');
        if ($id) {
            try {
                $this->_model->deleteRecord($id);

                $menuId = defined('EMPSKILL_MENU_ID') ? EMPSKILL_MENU_ID : 422;
                sapp_Global::logManager($menuId, 3, $this->_loginUserId, $id);

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Employee Skill deleted successfully.']);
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

            $menuId = defined('EMPSKILL_MENU_ID') ? EMPSKILL_MENU_ID : 422;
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
     * AJAX endpoint returning a Skill's measurement mode (LIST vs SPECIFIC) and options.
     *
     * @return void
     */
    public function getmeasurementmetaAction()
    {
        $skillId = (int)$this->getRequest()->getParam('skill_id');
        if ($skillId <= 0) {
            $this->_helper->json(['error' => 'Invalid skill ID.']);
            return;
        }

        $ctx = $this->_model->getSkillMeasurementContext($skillId);
        if (!$ctx) {
            $this->_helper->json(['error' => 'Skill not found.']);
            return;
        }

        $this->_helper->json($ctx);
    }

    /**
     * Populates Employee, Leaf Skill, Skill Source, Competency Level, and Measurement Index
     * dropdowns using SSOT VI.12.
     *
     * @param Default_Form_Empskill $form
     * @param int|null              $selectedSkillId
     * @return void
     */
    private function _populateDropdowns(Default_Form_Empskill $form, $selectedSkillId = null)
    {
        $db = $this->_model->getAdapter();
        $empPairs = $db->fetchPairs(
            $db->select()
                ->from('main_employee', ['id', 'userfullname'])
                ->where('isactive = 1')
                ->order('userfullname ASC')
        );
        $form->employee_id->addMultiOption('', 'Select Employee')->addMultiOptions($empPairs);

        $skillModel  = new Default_Model_Skill();
        $sourceModel = new Default_Model_Skillsource();
        $compModel   = new Default_Model_Competencylevel();

        $form->skill_id->addMultiOption('', 'Select Skill')
            ->addMultiOptions($skillModel->getLeafBreadcrumbPairs(true));

        $form->skill_source_id->addMultiOption('', 'Select Skill Source')
            ->addMultiOptions($sourceModel->getPairs(true));

        $form->competency_level_id->addMultiOption('', 'Select Competency Tier (Optional)')
            ->addMultiOptions($compModel->getPairs(true));

        $form->measurement_index_id->addMultiOption('', 'Select Proficiency');
        if (!empty($selectedSkillId)) {
            $ctx = $this->_model->getSkillMeasurementContext((int)$selectedSkillId);
            if ($ctx && $ctx['value_type'] === 'LIST' && !empty($ctx['index_options'])) {
                $form->measurement_index_id->addMultiOptions($ctx['index_options']);
            }
        }
    }

    /**
     * Populates the Employee Skill form and handles Edit locking or View read-only mode.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Empskill
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form = new Default_Form_Empskill();
        $data = ($id) ? $this->_model->getRecordById($id) : null;

        $this->_populateDropdowns($form, ($data ? (int)$data['skill_id'] : null));

        if ($data) {
            $form->populate($data);
            $form->getElement('existing_attestation')->setValue((string)($data['attestation_file'] ?? ''));
            $form->getElement('submit')->setLabel('Update');

            if (!$readonly) {
                $form->getElement('employee_id')->setAttrib('disabled', 'disabled');
                $form->getElement('skill_id')->setAttrib('disabled', 'disabled');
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
