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
 * Empscheduleexception Controller
 *
 * Handles CRUD, conditional shift validation, duplicate-date checks, and live
 * baseline-schedule lookups for single-date overrides (`main_emp_schedule_exception`).
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_EmpscheduleexceptionController extends Zend_Controller_Action
{
    /** @var int|null */
    protected $_loginUserId;

    /** @var int|null */
    protected $_loginuserGroup;

    /** @var int|null */
    protected $_loginuserRole;

    /** @var Default_Model_Empscheduleexception */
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
        $this->_model   = new Default_Model_Empscheduleexception();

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
            ->addActionContext('currentday', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Displays the Schedule Exceptions DataGrid.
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

            $sort    = (string) $request->getParam('sort', 'DESC');
            $by      = (string) $request->getParam('by', 'exception_date');
            $perPage = ($dashboardcall === 'Yes')
                ? (int) $request->getParam('per_page', DASHBOARD_PERPAGE)
                : (int) $request->getParam('per_page', PERPAGE);

            if ($refresh === 'refresh') {
                $sort       = 'DESC';
                $by         = 'exception_date';
                $page       = 1;
                $searchData = '';
            }

            $dataTmp = $this->_model->getGrid($sort, $by, $perPage, $page, rtrim($searchData, ','), $call, $dashboardcall);

            $this->view->dataArray     = [$dataTmp];
            $this->view->call          = $call;
            $this->view->messages      = $this->_helper->flashMessenger->getMessages();
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empscheduleexception';
            $this->view->menu_id       = EMPSCHEDULEEXCEPTION_MENU_ID;
        } catch (\Throwable $e) {
            error_log('Empscheduleexception Index Error: ' . $e->getMessage());
            if (APPLICATION_ENV === 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Displays a read-only schedule exception record.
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
        $this->view->controllername = 'empscheduleexception';
        $this->view->activeMenuUrl  = rtrim(BASE_URL, '/') . '/empscheduleexception';
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Renders the Add Schedule Exception form.
     *
     * @return void
     */
    public function addAction()
    {
        $this->view->form          = $this->_prepareForm();
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empscheduleexception';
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
                $this->_helper->flashMessenger->addMessage(['error' => 'Schedule Exception record not found.']);
                $this->_redirect('empscheduleexception');
                return;
            }
        }

        $this->view->form          = $this->_prepareForm($id > 0 ? $id : null, false);
        $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/empscheduleexception';
        $this->render('save');
    }

    /**
     * Persists Add/Edit schedule exceptions with duplicate-date & XOR shift rules.
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = $this->_prepareForm();
        $request = $this->getRequest();

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $id            = (int) $request->getParam('id', 0);
                $employeeId    = (int) $request->getParam('employee_id', 0);
                $exceptionDate = trim((string) $request->getParam('exception_date', ''));
                $exceptionType = trim((string) $request->getParam('exception_type', 'SHIFT_OVERRIDE'));
                $shiftIdRaw    = (int) $request->getParam('shift_id', 0);

                $logicErrors = [];
                if ($this->_model->checkDuplicateDate($employeeId, $exceptionDate, $id > 0 ? $id : null)) {
                    $logicErrors['exception_date'] = ['logic' => 'An exception already exists for this employee on the selected date.'];
                }

                if ($exceptionType === 'REST_DAY') {
                    $shiftId = null;
                } elseif ($shiftIdRaw <= 0) {
                    $logicErrors['shift_id'] = ['logic' => 'Please select a shift for Shift Override or Working Day exceptions.'];
                    $shiftId = null;
                } else {
                    $shiftId = $shiftIdRaw;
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
                        'employee_id'    => $employeeId,
                        'exception_date' => $exceptionDate,
                        'exception_type' => $exceptionType,
                        'shift_id'       => $shiftId,
                        'reason'         => trim((string) $request->getParam('reason', '')),
                        'description'    => trim((string) $request->getParam('description', '')),
                        'isactive'       => (int) $request->getParam('isactive', 1),
                    ];

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $savedId    = $this->_model->saveRecord($data, $id > 0 ? $id : null);
                    $recordId   = ($id > 0) ? $id : (int) $savedId;

                    sapp_Global::logManager(EMPSCHEDULEEXCEPTION_MENU_ID, $actionFlag, $this->_loginUserId, $recordId);

                    if ($startedTx) {
                        $db->commit();
                    }

                    $verb = ($actionFlag === 1) ? 'added' : 'updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Schedule Exception {$verb} successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTx && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Empscheduleexception Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the exception.']);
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
     * Soft-deletes a schedule exception.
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
                sapp_Global::logManager(EMPSCHEDULEEXCEPTION_MENU_ID, 3, $this->_loginUserId, $id);

                if ($startedTx) {
                    $db->commit();
                }

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Schedule Exception deleted successfully.']);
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
     * Toggles active/inactive status of a schedule exception.
     *
     * @return void
     */
    public function makeactiveinactiveAction()
    {
        try {
            $id     = (int) $this->getRequest()->getParam('id', 0);
            $status = (int) $this->getRequest()->getParam('status', 0);

            $this->_model->toggleStatus($id, $status);
            sapp_Global::logManager(EMPSCHEDULEEXCEPTION_MENU_ID, 4, $this->_loginUserId, $id);

            $this->_helper->json(['result' => 'yes']);
        } catch (\Throwable $e) {
            error_log('Empscheduleexception Toggle Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'no']);
        }
    }

    /* =================================================================================
     * GROUP 5: AJAX & INTERNAL HELPERS
     * ================================================================================= */

    /**
     * AJAX endpoint returning the employee's resolved baseline schedule for a date
     * (shown inside save.phtml before applying an override).
     *
     * @return void
     */
    public function currentdayAction()
    {
        $employeeId = (int) $this->getRequest()->getParam('employee_id', 0);
        $date       = trim((string) $this->getRequest()->getParam('date', ''));

        if ($employeeId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $this->_helper->json(['resolved' => null]);
            return;
        }

        if (!class_exists('Sentrifugo_Service_HolidayEngine')) {
            require_once APPLICATION_PATH . '/../library/Sentrifugo/Service/HolidayEngine.php';
        }
        if (!class_exists('Sentrifugo_Service_ScheduleResolver')) {
            require_once APPLICATION_PATH . '/../library/Sentrifugo/Service/ScheduleResolver.php';
        }

        $resolver = new Sentrifugo_Service_ScheduleResolver();
        $this->_helper->json([
            'resolved' => $resolver->resolveEmployeeDay($employeeId, $date, true),
        ]);
    }

    /**
     * Instantiates and prepares the Empscheduleexception form.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @return Default_Form_Empscheduleexception
     */
    private function _prepareForm($id = null, $readonly = false)
    {
        $form       = new Default_Form_Empscheduleexception();
        $empModel   = new Default_Model_Empschedule();
        $shiftModel = new Default_Model_Shift();

        $form->employee_id->addMultiOption('', 'Select Employee')
            ->addMultiOptions($empModel->getEmployeePairs());

        $form->shift_id->addMultiOption('', 'Select Shift')
            ->addMultiOptions($shiftModel->getPairs(true));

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
}
