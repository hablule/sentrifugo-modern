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
 * Schedule Controller
 *
 * Manages Master-Detail CRUD, cycle slot validation, shift-overlap prevention,
 * and DataGrid rendering for Work Schedules (`main_schedule`).
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_ScheduleController extends Zend_Controller_Action
{
    /** @var int|null */
    protected $_loginUserId;

    /** @var int|null */
    protected $_loginuserGroup;

    /** @var int|null */
    protected $_loginuserRole;

    /** @var Default_Model_Schedule */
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
        $this->_model   = new Default_Model_Schedule();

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
            ->addActionContext('getshifts', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Displays the Work Schedules DataGrid.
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
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/schedule';
            $this->view->menu_id       = SCHEDULE_MENU_ID;
        } catch (\Throwable $e) {
            error_log('Schedule Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Displays a read-only Work Schedule and its visual cycle roster matrix.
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
        $this->view->controllername = 'schedule';
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/schedule';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Renders the Add Work Schedule form.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/schedule';
        $this->render('save');
    }

    /**
     * Renders the modal popup for quick schedule creation (e.g., from Batch 2 EmpSchedule).
     *
     * @return void
     */
    public function addpopupAction()
    {
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $form = $this->_prepareForm();
        $form->setAction(BASE_URL . 'schedule/addpopup');
        $form->getElement('submit')->setAttrib('onclick', null);

        $request           = $this->getRequest();
        $msgarray          = [];
        $this->view->popup = '';

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $effFrom = trim((string) $request->getParam('effective_from', ''));
                $effTo   = trim((string) $request->getParam('effective_to', ''));
                if ($effTo !== '' && $effTo < $effFrom) {
                    $msgarray['effective_to'] = 'Effective To date cannot be earlier than Effective From date.';
                } else {
                    $db        = Zend_Db_Table::getDefaultAdapter();
                    $startedTx = !$db->getConnection()->inTransaction();
                    if ($startedTx) {
                        $db->beginTransaction();
                    }

                    try {
                        $cycleType   = trim((string) $request->getParam('cycle_type', 'WEEKLY'));
                        $cycleLength = ($cycleType === 'DAILY') ? 1 : (($cycleType === 'WEEKLY') ? 7 : (int) $request->getParam('cycle_length_days', 7));

                        $data = [
                            'code'              => strtoupper(trim((string) $request->getParam('code', ''))),
                            'name'              => trim((string) $request->getParam('name', '')),
                            'cycle_type'        => $cycleType,
                            'cycle_length_days' => $cycleLength,
                            'anchor_date'       => trim((string) $request->getParam('anchor_date', date('Y-01-05'))),
                            'effective_from'    => $effFrom,
                            'effective_to'      => ($effTo !== '') ? $effTo : null,
                            'description'       => trim((string) $request->getParam('description', '')),
                            'isactive'          => (int) $request->getParam('isactive', 1),
                        ];

                        $newId      = $this->_model->saveRecord($data);
                        $defaultShift = (int) $request->getParam('quick_shift_id', 0);
                        $slotsPayload = [];
                        for ($d = 1; $d <= $cycleLength; $d++) {
                            $isWork = ($cycleType === 'WEEKLY' && $d >= 6) ? 0 : 1;
                            $slotsPayload[] = [
                                'day_index'      => $d,
                                'slot_label'     => ($cycleType === 'WEEKLY') ? date('l', strtotime("Monday +" . ($d - 1) . " days")) : "Day {$d}",
                                'is_working_day' => $isWork,
                                'shift_ids'      => ($isWork === 1 && $defaultShift > 0) ? [$defaultShift] : [],
                            ];
                        }
                        $this->_model->syncScheduleSlots($newId, $slotsPayload);

                        sapp_Global::logManager(SCHEDULE_MENU_ID, 1, $this->_loginUserId, $newId);

                        if ($startedTx) {
                            $db->commit();
                        }

                        $activeRecords = $this->_model->getPairs(true);
                        $optionsHtml   = sapp_Global::selectOptionBuilder('', 'Select Work Schedule');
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
                        error_log('Schedule AddPopup Error: ' . $e->getMessage());
                        $msgarray['error'] = 'System error occurred while saving the work schedule.';
                    }
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->controllername = 'schedule';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    /**
     * Renders the Edit (or Add when id = 0 from Grid "+ Add" button) Work Schedule form.
     *
     * @return void
     */
    public function editAction()
    {
        $id = (int) $this->getRequest()->getParam('id', 0);
        if ($id > 0) {
            $data = $this->_model->getRecordById($id);
            if (!$data) {
                $this->_helper->flashMessenger->addMessage(['error' => 'Work Schedule record not found.']);
                $this->_redirect('schedule');
                return;
            }
        }

        $this->view->form          = $this->_prepareForm($id > 0 ? $id : null, false);
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/schedule';
        $this->render('save');
    }

    /**
     * Persists Master-Detail Work Schedule header + slots + shift mappings via JSON.
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = new Default_Form_Schedule();
        $request = $this->getRequest();

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $id           = (int) $request->getParam('id', 0);
                $slotsPayload = json_decode((string) $request->getParam('slots_payload', '[]'), true);
                if (!is_array($slotsPayload)) {
                    $slotsPayload = [];
                }

                $semanticErrors = $this->_validateSchedulePayload($request->getPost(), $slotsPayload);
                if (!empty($semanticErrors)) {
                    $wrapped = [];
                    foreach ($semanticErrors as $field => $msg) {
                        $wrapped[$field] = ['logic' => $msg];
                    }
                    $this->_helper->json($wrapped);
                    return;
                }

                $db        = Zend_Db_Table::getDefaultAdapter();
                $startedTx = !$db->getConnection()->inTransaction();
                if ($startedTx) {
                    $db->beginTransaction();
                }

                try {
                    $effTo = trim((string) $request->getParam('effective_to', ''));
                    $data  = [
                        'code'              => strtoupper(trim((string) $request->getParam('code', ''))),
                        'name'              => trim((string) $request->getParam('name', '')),
                        'cycle_type'        => trim((string) $request->getParam('cycle_type', 'WEEKLY')),
                        'cycle_length_days' => (int) $request->getParam('cycle_length_days', 7),
                        'anchor_date'       => trim((string) $request->getParam('anchor_date', date('Y-01-05'))),
                        'effective_from'    => trim((string) $request->getParam('effective_from', date('Y-01-01'))),
                        'effective_to'      => ($effTo !== '') ? $effTo : null,
                        'description'       => trim((string) $request->getParam('description', '')),
                        'isactive'          => (int) $request->getParam('isactive', 1),
                    ];

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $scheduleId = $this->_model->saveRecord($data, $id > 0 ? $id : null);

                    $this->_model->syncScheduleSlots($scheduleId, $slotsPayload);
                    sapp_Global::logManager(SCHEDULE_MENU_ID, $actionFlag, $this->_loginUserId, $scheduleId);

                    if ($startedTx) {
                        $db->commit();
                    }

                    $verb = ($actionFlag === 1) ? 'added' : 'updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Work Schedule {$verb} successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTx && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Schedule Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the work schedule.']);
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
     * Soft-deletes a Work Schedule after verifying no employees are assigned to it.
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
                sapp_Global::logManager(SCHEDULE_MENU_ID, 3, $this->_loginUserId, $id);

                if ($startedTx) {
                    $db->commit();
                }

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Work Schedule deleted successfully.']);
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
     * Toggles active/inactive status of a Work Schedule.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int) $this->getRequest()->getParam('id', 0);
            $status = (int) $this->getRequest()->getParam('status', 0);

            $this->_model->toggleStatus($id, $status);
            sapp_Global::logManager(SCHEDULE_MENU_ID, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Schedule Toggle Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: AJAX & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * Returns active shifts with category metadata as JSON for live palette refreshes.
     *
     * @return void
     */
    public function getshiftsAction()
    {
        $shiftModel = new Default_Model_Shift();
        $this->_helper->json(['shifts' => $shiftModel->getAllActiveWithCategory(true)]);
    }

    /**
     * Instantiates and prepares the Schedule form and child roster metadata.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Schedule
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form       = new Default_Form_Schedule();
        $shiftModel = new Default_Model_Shift();

        $this->view->activeShifts = $shiftModel->getAllActiveWithCategory(true);
        $this->view->childSlots   = [];

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
                $form->populate($data);
                $form->getElement('submit')->setLabel('Update');
                $this->view->childSlots = $this->_model->getSlotsWithShifts((int) $id);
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
     * Validates cycle length rules, effective dates, working-day shift assignments,
     * and split-shift time non-overlap rules.
     *
     * @param array $post
     * @param array $slotsPayload
     * @return array
     */
    private function _validateSchedulePayload(array $post, array $slotsPayload): array
    {
        $errors      = [];
        $cycleType   = trim((string) ($post['cycle_type'] ?? 'WEEKLY'));
        $cycleLength = (int) ($post['cycle_length_days'] ?? 0);
        $effFrom     = trim((string) ($post['effective_from'] ?? ''));
        $effTo       = trim((string) ($post['effective_to'] ?? ''));

        if ($effTo !== '' && $effTo < $effFrom) {
            $errors['effective_to'] = 'Effective To date cannot be earlier than Effective From date.';
        }

        if ($cycleType === 'DAILY' && $cycleLength !== 1) {
            $errors['cycle_length_days'] = 'Daily schedules must have Cycle Length = 1 day.';
        } elseif ($cycleType === 'WEEKLY' && $cycleLength !== 7) {
            $errors['cycle_length_days'] = 'Weekly schedules must have Cycle Length = 7 days.';
        } elseif ($cycleType === 'ROTATING' && ($cycleLength < 2 || $cycleLength > 90)) {
            $errors['cycle_length_days'] = 'Rotating schedules must have Cycle Length between 2 and 90 days.';
        } elseif ($cycleType === 'MONTHLY' && ($cycleLength < 28 || $cycleLength > 31)) {
            $errors['cycle_length_days'] = 'Monthly schedules must have Cycle Length between 28 and 31 days.';
        }

        if (count($slotsPayload) !== $cycleLength) {
            $errors['slots_payload'] = "Schedule must define exactly {$cycleLength} cycle slot(s).";
            return $errors;
        }

        $shiftModel  = new Default_Model_Shift();
        $activeShifts = [];
        foreach ($shiftModel->getAllActiveWithCategory(true) as $sh) {
            $activeShifts[(int) $sh['id']] = $sh;
        }

        $hasWorkingDay = false;
        foreach ($slotsPayload as $slot) {
            $dayIdx    = (int) ($slot['day_index'] ?? 0);
            $label     = trim((string) ($slot['slot_label'] ?? "Day {$dayIdx}"));
            $isWorking = ((int) ($slot['is_working_day'] ?? 0) === 1);
            $shiftIds  = isset($slot['shift_ids']) && is_array($slot['shift_ids'])
                ? array_values(array_unique(array_filter(array_map('intval', $slot['shift_ids']))))
                : [];

            if (!$isWorking) {
                continue;
            }

            $hasWorkingDay = true;
            if (empty($shiftIds)) {
                $errors['slots_payload'] = "{$label} is marked as a Working Day and requires at least one Shift.";
                break;
            }

            // Validate split-shift windows do not overlap on the same slot
            $intervals = [];
            foreach ($shiftIds as $sid) {
                if (!isset($activeShifts[$sid])) {
                    $errors['slots_payload'] = "{$label} references an inactive or invalid Shift (#{$sid}).";
                    break 2;
                }
                $sh   = $activeShifts[$sid];
                $sMin = $this->_timeToMinutes((string) $sh['start_time']);
                $eMin = $this->_timeToMinutes((string) $sh['end_time']);
                if ((int) $sh['is_overnight'] === 1) {
                    $eMin += 1440;
                }
                foreach ($intervals as $prev) {
                    if ($sMin < $prev['end'] && $eMin > $prev['start']) {
                        $errors['slots_payload'] = "{$label} has overlapping shifts ({$prev['name']} and {$sh['name']}).";
                        break 3;
                    }
                }
                $intervals[] = ['start' => $sMin, 'end' => $eMin, 'name' => $sh['name']];
            }
        }

        if (empty($errors['slots_payload']) && !$hasWorkingDay) {
            $errors['slots_payload'] = 'A Work Schedule must include at least one Working Day.';
        }

        return $errors;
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
}
