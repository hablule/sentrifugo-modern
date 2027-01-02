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
 * Empschedule Controller
 *
 * Manages Admin CRUD for effective-dated employee schedule assignments (`/empschedule`),
 * the ESS personal calendar view (`/empschedule/mine`), and JSON roster preview endpoints.
 * Complies with SSOT v7.1.1 (including Sections V.15, V.18, V.19).
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmpscheduleController extends Zend_Controller_Action
{
    /** @var int|null */
    protected $_loginEmployeeId;

    /** @var int|null */
    protected $_loginUserId;

    /** @var int|null */
    protected $_loginuserGroup;

    /** @var int|null */
    protected $_loginuserRole;

    /** @var Default_Model_Empschedule */
    protected $_model;

    /** @var array */
    protected $_options;

    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initializes controller dependencies, resolves canonical Employee ID (SSOT V.18),
     * and assigns view ACL variables.
     *
     * @return void
     */
    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Empschedule();

        $auth = Zend_Auth::getInstance();
        if ($auth->hasIdentity()) {
            $user = $auth->getStorage()->read();
            $this->_loginUserId    = (int) $user->id;
            $this->_loginuserRole  = (int) $user->emprole;
            $this->_loginuserGroup = (int) $user->group_id;

            // SSOT V.18: Resolve main_employee.id from main_user.id
            $this->_loginEmployeeId = $this->_resolveEmployeeIdFromUser($this->_loginUserId);

            $this->view->loginuserRole   = $this->_loginuserRole;
            $this->view->loginuserGroup  = $this->_loginuserGroup;
            $this->view->loginEmployeeId = $this->_loginEmployeeId;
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
            ->addActionContext('preview', 'json')
            ->addActionContext('teampreview', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Displays the Employee Schedules DataGrid (Admin / HR).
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
            $by      = (string) $request->getParam('by', 'employee_name');
            $perPage = ($dashboardcall === 'Yes')
                ? (int) $request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int) $request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'ASC';
                $by         = 'employee_name';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall);

            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empschedule';
            $this->view->menu_id       = EMPSCHEDULE_MENU_ID;
        } catch (\Throwable $e) {
            error_log('Empschedule Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * ESS Action: Displays the logged-in employee's resolved monthly roster calendar.
     *
     * @return void
     */
    public function mineAction()
    {
        $monthParam = (string) $this->getRequest()->getParam('month', date('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam)) {
            $monthParam = date('Y-m');
        }

        $this->view->currentMonth  = $monthParam;
        $this->view->employeeId    = $this->_loginEmployeeId;
        $this->view->resolvedDays  = [];
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empschedule/mine';
        $this->view->menu_id       = MYSCHEDULE_MENU_ID;

        if ($this->_loginEmployeeId) {
            $this->_loadResolverClasses();
            $startDate = "{$monthParam}-01";
            $endDate   = date('Y-m-t', strtotime($startDate));
            $resolver  = new Sentrifugo_Service_ScheduleResolver();
            $this->view->resolvedDays = $resolver->resolveEmployeeRange($this->_loginEmployeeId, $startDate, $endDate, true);
        }
    }

    /**
     * Displays a read-only employee schedule assignment and resolved preview calendar.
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
            $this->view->form   = $this->_prepareForm($id, true);
            $this->view->record = $data;
        }

        $this->view->id             = $id;
        $this->view->controllername = 'empschedule';
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empschedule';
    }

    /**
     * Manager ESS Action: Displays the Team Roster Matrix (Direct L1 / Full Tree L1+).
     *
     * @return void
     */
    public function teamAction()
    {
        $request    = $this->getRequest();
        $monthParam = (string) $request->getParam('month', date('Y-m'));
        $scope      = (string) $request->getParam('scope', 'direct');

        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam)) {
            $monthParam = date('Y-m');
        }
        if ($scope !== 'all') {
            $scope = 'direct';
        }

        $this->view->currentMonth  = $monthParam;
        $this->view->scope         = $scope;
        $this->view->employeeId    = $this->_loginEmployeeId;
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empschedule/team';
        $this->view->menu_id       = MYTEAMSCHEDULE_MENU_ID;
        $this->view->teamData      = $this->_loginEmployeeId
            ? $this->_buildTeamRosterPayload($this->_loginEmployeeId, $monthParam, $scope)
            : [];
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Renders the Add Employee Schedule form.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empschedule';
        $this->render('save');
    }

    /**
     * Renders the Edit (or Add when id = 0 from Grid "+ Add" button) form (SSOT V.19).
     *
     * @return void
     */
    public function editAction()
    {
        $id = (int) $this->getRequest()->getParam('id', 0);
        if ($id > 0) {
            $data = $this->_model->getRecordById($id);
            if (!$data) {
                $this->_helper->flashMessenger->addMessage(['error' => 'Employee Schedule assignment not found.']);
                $this->_redirect('empschedule');
                return;
            }
        }

        $this->view->form          = $this->_prepareForm($id > 0 ? $id : null, false);
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empschedule';
        $this->render('save');
    }

    /**
     * Persists Add/Edit Employee Schedule assignments with overlap protection.
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = $this->_prepareForm();
        $request = $this->getRequest();

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $id         = (int) $request->getParam('id', 0);
                $employeeId = (int) $request->getParam('employee_id', 0);
                $scheduleId = (int) $request->getParam('schedule_id', 0);
                $tzIdRaw    = trim((string) $request->getParam('timezone_id', ''));
                $offset     = (int) $request->getParam('cycle_start_offset', 0);
                $startDate  = trim((string) $request->getParam('start_date', ''));
                $endDateRaw = trim((string) $request->getParam('end_date', ''));
                $endDate    = ($endDateRaw !== '') ? $endDateRaw : null;
                $isActive   = (int) $request->getParam('isactive', 1);

                $logicErrors = [];
                if ($endDate !== null && $endDate < $startDate) {
                    $logicErrors['end_date'] = ['logic' => 'End Date cannot be earlier than Start Date.'];
                }

                $schModel = new Default_Model_Schedule();
                $schRow   = $schModel->getRecordById($scheduleId);
                if ($schRow && $offset >= (int) $schRow['cycle_length_days']) {
                    $logicErrors['cycle_start_offset'] = [
                        'logic' => "Offset must be less than the selected schedule's cycle length ({$schRow['cycle_length_days']} days).",
                    ];
                }

                if ($isActive === 1 && empty($logicErrors)) {
                    $conflict = $this->_model->checkDateOverlap($employeeId, $startDate, $endDate, $id > 0 ? $id : null);
                    if ($conflict) {
                        $logicErrors['start_date'] = [
                            'logic' => "Overlaps with active assignment '{$conflict['schedule_name']}' ({$conflict['start_date']} to {$conflict['end_date_label']}). Close or adjust the existing assignment first.",
                        ];
                    }
                }

                if (!empty($logicErrors)) {
                    $this->_helper->json($logicErrors);
                    return;
                }

                $db        = Zend_Db_Table::getDefaultAdapter();
                $startedTx = !$db->getConnection()->inTransaction();
                if ($startedTx) {
                    $db->beginTransaction();
                }

                try {
                    $data = [
                        'employee_id'        => $employeeId,
                        'schedule_id'        => $scheduleId,
                        'timezone_id'        => ($tzIdRaw !== '') ? (int) $tzIdRaw : null,
                        'cycle_start_offset' => $offset,
                        'start_date'         => $startDate,
                        'end_date'           => $endDate,
                        'description'        => trim((string) $request->getParam('description', '')),
                        'isactive'           => $isActive,
                    ];

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $savedId    = $this->_model->saveRecord($data, $id > 0 ? $id : null);
                    $recordId   = ($id > 0) ? $id : (int) $savedId;

                    sapp_Global::logManager(EMPSCHEDULE_MENU_ID, $actionFlag, $this->_loginUserId, $recordId);

                    if ($startedTx) {
                        $db->commit();
                    }

                    $verb = ($actionFlag === 1) ? 'assigned' : 'updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Employee Schedule {$verb} successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTx && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Empschedule Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the assignment.']);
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
     * Soft-deletes an employee schedule assignment.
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
                sapp_Global::logManager(EMPSCHEDULE_MENU_ID, 3, $this->_loginUserId, $id);

                if ($startedTx) {
                    $db->commit();
                }

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Employee Schedule deleted successfully.']);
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
     * Toggles active/inactive status of an employee schedule assignment.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int) $this->getRequest()->getParam('id', 0);
            $status = (int) $this->getRequest()->getParam('status', 0);

            $this->_model->toggleStatus($id, $status);
            sapp_Global::logManager(EMPSCHEDULE_MENU_ID, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Empschedule Toggle Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no', 'message' => $e->getMessage()]);
        }
    }

    /* =================================================================================
     * GROUP 5: AJAX & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * AJAX endpoint returning resolved monthly schedule days for any employee.
     *
     * @return void
     */
    public function previewAction()
    {
        $request    = $this->getRequest();
        $scope      = (string) $request->getParam('scope', '');
        $employeeId = ($scope === 'mine') ? (int) $this->_loginEmployeeId : (int) $request->getParam('employee_id', 0);
        $monthParam = (string) $request->getParam('month', date('Y-m'));

        if ($employeeId <= 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam)) {
            $this->_helper->json(['days' => []]);
            return;
        }

        $this->_loadResolverClasses();
        $startDate = "{$monthParam}-01";
        $endDate   = date('Y-m-t', strtotime($startDate));
        $resolver  = new Sentrifugo_Service_ScheduleResolver();
        $days      = $resolver->resolveEmployeeRange($employeeId, $startDate, $endDate, true);

        $this->_helper->json([
            'month'       => $monthParam,
            'employee_id' => $employeeId,
            'days'        => $days,
        ]);
    }

    /**
     * Safely ensures ScheduleResolver and HolidayEngine service classes are loaded.
     *
     * @return void
     */
    private function _loadResolverClasses(): void
    {
        if (!class_exists('Sentrifugo_Service_HolidayEngine')) {
            require_once APPLICATION_PATH . '/../library/Sentrifugo/Service/HolidayEngine.php';
        }
        if (!class_exists('Sentrifugo_Service_ScheduleResolver')) {
            require_once APPLICATION_PATH . '/../library/Sentrifugo/Service/ScheduleResolver.php';
        }
    }

    /**
     * Instantiates and prepares the Empschedule form with native addMultiOptions.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Empschedule
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form     = new Default_Form_Empschedule();
        $schModel = new Default_Model_Schedule();

        $form->employee_id->addMultiOption('', 'Select Employee')
            ->addMultiOptions($this->_model->getEmployeePairs());

        $form->schedule_id->addMultiOption('', 'Select Work Schedule')
            ->addMultiOptions($schModel->getPairs(true));

        $form->timezone_id->addMultiOption('', 'Use Global Site Default')
            ->addMultiOptions($this->_model->getTimezonePairs());

        // Pass schedule metadata for live rotating-offset preview hints
        $schMeta = [];
        foreach ($schModel->getAllRecords(null, null, null, null, 1) as $sRow) {
            $schMeta[(int) $sRow['id']] = [
                'cycle_type'        => $sRow['cycle_type'],
                'cycle_length_days' => (int) $sRow['cycle_length_days'],
                'anchor_date'       => $sRow['anchor_date'],
            ];
        }
        $this->view->scheduleMeta = $schMeta;

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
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
     * Resolves canonical main_employee.id from main_user.id (SSOT V.18).
     *
     * @param int $userId
     * @return int|null
     */
    private function _resolveEmployeeIdFromUser(int $userId): ?int
    {
        try {
            $db    = Zend_Db_Table::getDefaultAdapter();
            $empId = $db->fetchOne(
                $db->select()
                    ->from('main_user', 'employee_id')
                    ->where('id = ?', $userId)
                    ->where('isactive != ?', 5)
                    ->limit(1)
            );
            return !empty($empId) ? (int) $empId : null;
        } catch (\Throwable $e) {
            error_log('Empschedule User->Employee Resolution Error: ' . $e->getMessage());
            return null;
        }
    }


    /**
     * AJAX JSON endpoint returning resolved monthly roster rows for the manager's team.
     *
     * @return void
     */
    public function teampreviewAction()
    {
        $request    = $this->getRequest();
        $monthParam = (string) $request->getParam('month', date('Y-m'));
        $scope      = (string) $request->getParam('scope', 'direct');

        if (!$this->_loginEmployeeId || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthParam)) {
            $this->_helper->json(['month' => $monthParam, 'scope' => $scope, 'members' => []]);
            return;
        }
        if ($scope !== 'all') {
            $scope = 'direct';
        }

        $this->_helper->json([
            'month'   => $monthParam,
            'scope'   => $scope,
            'members' => $this->_buildTeamRosterPayload($this->_loginEmployeeId, $monthParam, $scope),
        ]);
    }

    /**
     * Builds the resolved schedule payload for all direct/indirect reports.
     *
     * @param int    $managerEmployeeId
     * @param string $monthParam
     * @param string $scope
     * @return array
     */
    private function _buildTeamRosterPayload(int $managerEmployeeId, string $monthParam, string $scope): array
    {
        $members = $this->_fetchTeamMembers($managerEmployeeId, $scope);
        if (empty($members)) {
            return [];
        }

        $this->_loadResolverClasses();
        $startDate = "{$monthParam}-01";
        $endDate   = date('Y-m-t', strtotime($startDate));
        $resolver  = new Sentrifugo_Service_ScheduleResolver();

        $payload = [];
        foreach ($members as $m) {
            $empId     = (int) $m['id'];
            $payload[] = [
                'employee_id' => $empId,
                'code'        => $m['code'] ?? '',
                'name'        => $m['userfullname'],
                'depth'       => (int) $m['depth'],
                'days'        => $resolver->resolveEmployeeRange($empId, $startDate, $endDate, true),
            ];
        }

        return $payload;
    }

    /**
     * Cycle-safe iterative BFS lookup of direct (L1) or full downward tree (L1+) reports
     * via main_employee.reporting_manager_id.
     *
     * @param int    $managerEmployeeId
     * @param string $scope              'direct' | 'all'
     * @param int    $maxMembers
     * @return array
     */
    private function _fetchTeamMembers(int $managerEmployeeId, string $scope = 'direct', int $maxMembers = 100): array
    {
        $db      = Zend_Db_Table::getDefaultAdapter();
        $visited = [$managerEmployeeId => true];
        $queue   = [['id' => $managerEmployeeId, 'depth' => 0]];
        $results = [];

        while (!empty($queue) && count($results) < $maxMembers) {
            $curr = array_shift($queue);
            $rows = $db->fetchAll(
                $db->select()
                    ->from('main_employee', ['id', 'code', 'userfullname'])
                    ->where('reporting_manager_id = ?', (int) $curr['id'])
                    ->where('isactive = ?', 1)
                    ->order('userfullname ASC')
            );

            foreach ($rows as $row) {
                $rid = (int) $row['id'];
                if (isset($visited[$rid])) {
                    continue;
                }
                $visited[$rid] = true;
                $nextDepth     = (int) $curr['depth'] + 1;
                $results[]     = [
                    'id'           => $rid,
                    'code'         => $row['code'],
                    'userfullname' => $row['userfullname'],
                    'depth'        => $nextDepth,
                ];
                if ($scope === 'all' && count($results) < $maxMembers) {
                    $queue[] = ['id' => $rid, 'depth' => $nextDepth];
                }
                if (count($results) >= $maxMembers) {
                    break;
                }
            }
        }

        return $results;
    }
}
