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
 * Shift Controller
 *
 * Manages CRUD, DataGrid listing, cross-field time validation, and modal popup
 * creation for Work Shifts (`main_shift`).
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_ShiftController extends Zend_Controller_Action
{
    /** @var int|null */
    protected $_loginUserId;

    /** @var int|null */
    protected $_loginuserGroup;

    /** @var int|null */
    protected $_loginuserRole;

    /** @var Default_Model_Shift */
    protected $_model;

    /** @var array */
    protected $_options;

    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initializes controller dependencies and assigns view ACL variables.
     *
     * @return void
     */
    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Shift();

        $auth = Zend_Auth::getInstance();
        if ($auth->hasIdentity()) {
            $user = $auth->getStorage()->read();
            $this->_loginUserId    = (int) $user->id;
            $this->_loginuserRole  = (int) $user->emprole;
            $this->_loginuserGroup = (int) $user->group_id;

            $this->view->loginuserRole  = $this->_loginuserRole;
            $this->view->loginuserGroup = $this->_loginuserGroup;
        }

        require_once APPLICATION_PATH . '/modules/default/library/utilClasses/Util.php';
    }

    /**
     * Enforces active session and registers JSON AjaxContext actions.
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
     * Displays the Work Shifts DataGrid.
     *
     * @return void
     */
    public function indexAction()
    {
        try {
            $request = $this->getRequest();
            $call    = (string) $request->getParam('call', '');
            if ($call === 'ajaxcall') {
                $this->_helper->layout->disableLayout();
            }

            $searchData    = (string) $request->getParam('searchData', '');
            $refresh       = (string) $request->getParam('refresh', '');
            $dashboardcall = (string) $request->getParam('dashboradcall', '');
            $page          = (int) $request->getParam('page', 1);

            $sort    = (string) $request->getParam('sort', 'ASC');
            $by      = (string) $request->getParam('by', 'name');
            $perPage = ($dashboardcall === 'Yes')
                ? (int) $request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int) $request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'ASC';
                $by         = 'name';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall);

            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/shift';
            $this->view->menu_id       = SHIFT_MENU_ID;
        } catch (\Throwable $e) {
            error_log('Shift Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Displays a read-only Work Shift with its visual 24h/48h timeline preview.
     *
     * @return void
     */
    public function viewAction()
    {
        $id   = (int) $this->getRequest()->getParam('id', 0);
        $data = $id > 0 ? $this->_model->getRecordById($id) : null;

        if (!$data) {
            $this->view->nodata = true;
        } else {
            $this->view->form = $this->_prepareForm($id, true);
        }

        $this->view->id             = $id;
        $this->view->controllername = 'shift';
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/shift';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Renders the Add Work Shift form.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/shift';
        $this->render('save');
    }

    /**
     * Renders the modal popup for creating a Work Shift on-the-fly from Work Schedules.
     *
     * @return void
     */
    public function addpopupAction()
    {
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $form = $this->_prepareForm();
        $form->setAction(BASE_URL . 'shift/addpopup');
        $form->getElement('submit')->setAttrib('onclick', null);

        $request           = $this->getRequest();
        $msgarray          = [];
        $this->view->popup = '';

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $logicErrors = $this->_validateShiftSemantics($request->getPost());
                if (!empty($logicErrors)) {
                    $msgarray = $logicErrors;
                } else {
                    $db        = Zend_Db_Table::getDefaultAdapter();
                    $startedTx = !$db->getConnection()->inTransaction();
                    if ($startedTx) {
                        $db->beginTransaction();
                    }

                    try {
                        $data  = $this->_buildSavePayload($request);
                        $newId = (int) $this->_model->saveRecord($data);

                        sapp_Global::logManager(SHIFT_MENU_ID, 1, $this->_loginUserId, $newId);

                        if ($startedTx) {
                            $db->commit();
                        }

                        $activeRecords = $this->_model->getPairs(true);
                        $optionsHtml   = sapp_Global::selectOptionBuilder('', 'Select Shift');
                        foreach ($activeRecords as $valId => $valName) {
                            $optionsHtml .= sapp_Global::selectOptionBuilder($valId, $valName, $newId);
                        }

                        $this->view->optionsHtml = $optionsHtml;
                        $this->view->eventact    = 'added';
                        $this->view->popup       = 'close';
                    } catch (\Throwable $e) {
                        if ($startedTx && $db->getConnection()->inTransaction()) {
                            $db->rollBack();
                        }
                        error_log('Shift AddPopup Error: ' . $e->getMessage());
                        $msgarray['error'] = 'System error occurred while saving the work shift.';
                    }
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->controllername = 'shift';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    /**
     * Renders the Edit (or Add when id = 0 from Grid "+ Add" button) Work Shift form.
     *
     * @return void
     */
    public function editAction()
    {
        $id = (int) $this->getRequest()->getParam('id', 0);
        if ($id > 0) {
            $data = $this->_model->getRecordById($id);
            if (!$data) {
                $this->_helper->flashMessenger->addMessage(['error' => 'Work Shift record not found.']);
                $this->_redirect('shift');
                return;
            }
        }

        $this->view->form          = $this->_prepareForm($id > 0 ? $id : null, false);
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/shift';
        $this->render('save');
    }

    /**
     * Persists Add/Edit Work Shift submissions via AJAX JSON contract.
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = $this->_prepareForm();
        $request = $this->getRequest();

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $logicErrors = $this->_validateShiftSemantics($request->getPost());
                if (!empty($logicErrors)) {
                    $wrapped = [];
                    foreach ($logicErrors as $field => $msg) {
                        $wrapped[$field] = ['logic' => $msg];
                    }
                    $this->_helper->json($wrapped);
                    return;
                }

                $id        = (int) $request->getParam('id', 0);
                $db        = Zend_Db_Table::getDefaultAdapter();
                $startedTx = !$db->getConnection()->inTransaction();

                if ($startedTx) {
                    $db->beginTransaction();
                }

                try {
                    $data       = $this->_buildSavePayload($request);
                    $actionFlag = ($id > 0) ? 2 : 1;
                    $savedId    = $this->_model->saveRecord($data, $id > 0 ? $id : null);
                    $recordId   = ($id > 0) ? $id : (int) $savedId;

                    sapp_Global::logManager(SHIFT_MENU_ID, $actionFlag, $this->_loginUserId, $recordId);

                    if ($startedTx) {
                        $db->commit();
                    }

                    $verb = ($actionFlag === 1) ? 'added' : 'updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Work Shift {$verb} successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTx && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Shift Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the record.']);
                }
            } else {
                $this->_helper->json($form->getMessages());
            }
        }
    }

    /* =================================================================================
     * GROUP 4: REMOVAL & STATUS
     * ================================================================================= */

    /**
     * Soft-deletes a Work Shift after verifying no schedules reference it.
     *
     * @return void
     */
    public function deleteAction()
    {
        $id = (int) $this->getRequest()->getParam('objid', 0);
        if ($id > 0) {
            $db        = Zend_Db_Table::getDefaultAdapter();
            $startedTx = !$db->getConnection()->inTransaction();
            if ($startedTx) {
                $db->beginTransaction();
            }

            try {
                $this->_model->deleteRecord($id);
                sapp_Global::logManager(SHIFT_MENU_ID, 3, $this->_loginUserId, $id);

                if ($startedTx) {
                    $db->commit();
                }

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Work Shift deleted successfully.']);
            } catch (\Throwable $e) {
                if ($startedTx && $db->getConnection()->inTransaction()) {
                    $db->rollBack();
                }
                $this->_helper->json(['msgtype' => 'error', 'message' => $e->getMessage()]);
            }
        } else {
            $this->_helper->json(['msgtype' => 'error', 'message' => 'Invalid Request.']);
        }
    }

    /**
     * Toggles active/inactive status of a Work Shift.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int) $this->getRequest()->getParam('id', 0);
            $status = (int) $this->getRequest()->getParam('status', 0);

            $this->_model->toggleStatus($id, $status);
            sapp_Global::logManager(SHIFT_MENU_ID, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Shift Toggle Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Builds a sanitized database payload from request parameters.
     *
     * @param Zend_Controller_Request_Abstract $request
     * @return array
     */
    private function _buildSavePayload($request)
    {
        $isFlexible = (int) $request->getParam('is_flexible', 0);
        $coreStart  = $this->_normalizeTime((string) $request->getParam('core_start_time', ''));
        $coreEnd    = $this->_normalizeTime((string) $request->getParam('core_end_time', ''));

        if ($isFlexible !== 1) {
            $coreStart = null;
            $coreEnd   = null;
        }

        return [
            'time_category_id'       => (int) $request->getParam('time_category_id', 0),
            'code'                   => strtoupper(trim((string) $request->getParam('code', ''))),
            'name'                   => trim((string) $request->getParam('name', '')),
            'start_time'             => $this->_normalizeTime((string) $request->getParam('start_time', '09:00')),
            'end_time'               => $this->_normalizeTime((string) $request->getParam('end_time', '17:30')),
            'is_overnight'           => (int) $request->getParam('is_overnight', 0),
            'is_flexible'            => $isFlexible,
            'core_start_time'        => $coreStart,
            'core_end_time'          => $coreEnd,
            'expected_work_minutes'  => (int) $request->getParam('expected_work_minutes', 480),
            'minimum_work_minutes'   => (int) $request->getParam('minimum_work_minutes', 0),
            'break_minutes'          => (int) $request->getParam('break_minutes', 0),
            'is_paid_break'          => (int) $request->getParam('is_paid_break', 0),
            'grace_in_minutes'       => (int) $request->getParam('grace_in_minutes', 0),
            'grace_out_minutes'      => (int) $request->getParam('grace_out_minutes', 0),
            'early_in_limit_minutes' => (int) $request->getParam('early_in_limit_minutes', 0),
            'late_out_limit_minutes' => (int) $request->getParam('late_out_limit_minutes', 0),
            'allow_auto_checkin'     => (int) $request->getParam('allow_auto_checkin', 0),
            'allow_auto_checkout'    => (int) $request->getParam('allow_auto_checkout', 0),
            'description'            => trim((string) $request->getParam('description', '')),
            'isactive'               => (int) $request->getParam('isactive', 1),
        ];
    }

    /**
     * Normalizes HH:MM or HH:MM:SS into SQL TIME string or null.
     *
     * @param string $timeStr
     * @return string|null
     */
    private function _normalizeTime(string $timeStr)
    {
        $clean = trim($timeStr);
        if ($clean === '') {
            return null;
        }
        return (strlen($clean) === 5) ? ($clean . ':00') : $clean;
    }

    /**
     * Prepares the Shift form with Time Category dropdowns and category color metadata.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Shift
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form     = new Default_Form_Shift();
        $catModel = new Default_Model_Timecategory();

        // SSOT VI.12: Native addMultiOption / addMultiOptions
        $form->time_category_id->addMultiOption('', 'Select Time Category')
            ->addMultiOptions($catModel->getPairs(true));

        $this->view->categoryMeta = $catModel->getPairsWithColors(true);

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
                foreach (['start_time', 'end_time', 'core_start_time', 'core_end_time'] as $tCol) {
                    if (!empty($data[$tCol])) {
                        $data[$tCol] = substr((string) $data[$tCol], 0, 5);
                    }
                }
                $form->populate($data);
                $form->getElement('submit')->setLabel('Update');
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

    /**
     * Converts HH:MM[:SS] to minutes since midnight.
     *
     * @param string $timeStr
     * @return int
     */
    private function _timeToMinutes(string $timeStr): int
    {
        $parts = explode(':', $timeStr);
        return ((int) ($parts[0] ?? 0) * 60) + (int) ($parts[1] ?? 0);
    }

    /**
     * Enforces cross-field shift consistency (overnight, core hours, duration bounds).
     *
     * @param array $post
     * @return array
     */
    private function _validateShiftSemantics(array $post): array
    {
        $errors      = [];
        $startMins   = $this->_timeToMinutes((string) ($post['start_time'] ?? '00:00'));
        $endMins     = $this->_timeToMinutes((string) ($post['end_time'] ?? '00:00'));
        $isOvernight = (int) ($post['is_overnight'] ?? 0);
        $isFlexible  = (int) ($post['is_flexible'] ?? 0);
        $expected    = (int) ($post['expected_work_minutes'] ?? 0);
        $minimum     = (int) ($post['minimum_work_minutes'] ?? 0);
        $breakMins   = (int) ($post['break_minutes'] ?? 0);
        $isPaidBreak = (int) ($post['is_paid_break'] ?? 0);

        if ($isOvernight === 0 && $endMins <= $startMins) {
            $errors['end_time'] = 'End time must be after start time unless Overnight (Cross-Midnight) is enabled.';
        }

        if ($isOvernight === 1 && $endMins > $startMins) {
            $errors['is_overnight'] = 'Overnight shifts must have an end time earlier than or equal to the start time.';
        }

        $grossSpan = ($isOvernight === 1) ? ((1440 - $startMins) + $endMins) : ($endMins - $startMins);
        $netMax    = ($isPaidBreak === 1) ? $grossSpan : max(0, $grossSpan - $breakMins);

        if ($grossSpan > 0 && $breakMins >= $grossSpan) {
            $errors['break_minutes'] = 'Break duration cannot equal or exceed the total shift window.';
        } elseif ($grossSpan > 0 && $expected > $netMax) {
            $errors['expected_work_minutes'] = "Expected work minutes ({$expected}m) cannot exceed available shift capacity ({$netMax}m).";
        }

        if ($minimum > $expected) {
            $errors['minimum_work_minutes'] = 'Minimum work minutes cannot exceed expected work minutes.';
        }

        if ($isFlexible === 1) {
            $coreStartStr = trim((string) ($post['core_start_time'] ?? ''));
            $coreEndStr   = trim((string) ($post['core_end_time'] ?? ''));
            if ($coreStartStr !== '' || $coreEndStr !== '') {
                if ($coreStartStr === '' || $coreEndStr === '') {
                    $errors['core_end_time'] = 'Provide both Core Hours Start and Core Hours End, or leave both empty.';
                } else {
                    $cStart = $this->_timeToMinutes($coreStartStr);
                    $cEnd   = $this->_timeToMinutes($coreEndStr);
                    if ($isOvernight === 0) {
                        if ($cEnd <= $cStart) {
                            $errors['core_end_time'] = 'Core Hours End must be after Core Hours Start.';
                        } elseif ($cStart < $startMins || $cEnd > $endMins) {
                            $errors['core_start_time'] = 'Core hours must fall inside the overall shift start/end envelope.';
                        }
                    }
                }
            }
        }

        return $errors;
    }
}
