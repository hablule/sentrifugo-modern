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
 * Catalog Request Controller
 *
 * Dual-routed controller managing Self-Service catalog requests (/catalogrequest/mine)
 * and HR Governance review/approval (/catalogrequest).
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Controllers
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_CatalogrequestController extends Zend_Controller_Action
{
    protected $_loginEmployeeId;
    protected $_loginUserId;
    protected $_loginuserGroup;
    protected $_loginuserRole;
    protected $_model;
    protected $_options;

    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initializes model, auth context, employee ID resolution (SSOT V.18), and view privileges.
     *
     * @return void
     */
    public function init()
    {
        $this->_options = $this->getInvokeArg('bootstrap')->getOptions();
        $this->_model   = new Default_Model_Catalogrequest();

        $auth = Zend_Auth::getInstance();
        if ($auth->hasIdentity()) {
            $user = $auth->getStorage()->read();
            $this->_loginUserId    = (int)$user->id;
            $this->_loginuserRole  = $user->emprole;
            $this->_loginuserGroup = $user->group_id;

            // SSOT V.18: Resolve Employee ID cleanly; gracefully remains null for non-employee admins
            if (!empty($user->empid) && (int)$user->empid > 0) {
                $this->_loginEmployeeId = (int)$user->empid;
            } else {
                $usersModel = new Default_Model_Users();
                $empId = method_exists($usersModel, 'getEmpFromUser')
                    ? $usersModel->getEmpFromUser($this->_loginUserId)
                    : null;
                $this->_loginEmployeeId = (!empty($empId) && (int)$empId > 0) ? (int)$empId : null;
            }

            $this->view->loginuserRole   = $this->_loginuserRole;
            $this->view->loginuserGroup  = $this->_loginuserGroup;
            $this->view->loginEmployeeId = $this->_loginEmployeeId;
        }

        require_once APPLICATION_PATH . '/modules/default/library/utilClasses/Util.php';
    }

    /**
     * Validates active session and configures AjaxContext for JSON endpoints.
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
            ->addActionContext('resolverequest', 'json')
            ->initContext();
    }

    /* =================================================================================
     * GROUP 2: DATA DISPLAY & RETRIEVAL
     * ================================================================================= */

    /**
     * Renders the HR Governance Catalog Requests queue (/catalogrequest).
     *
     * @return void
     */
    public function indexAction()
    {
        $this->_processGrid('manage');
    }

    /**
     * Renders the Employee Self-Service Catalog Requests grid (/catalogrequest/mine).
     *
     * @return void
     */
    public function mineAction()
    {
        $this->_processGrid('mine');
        $this->render('index');
    }

    /**
     * Renders a read-only detailed view of a Catalog Request.
     *
     * @return void
     */
    public function viewAction()
    {
        $request = $this->getRequest();
        $id      = (int)$request->getParam('id');
        $context = $this->_resolveContext($request->getParam('context'));
        $detail  = ($id > 0) ? $this->_model->getDetailedRecordById($id) : null;

        if (!$detail || ($context === 'mine' && !$this->_model->isOwnedByActor($detail, $this->_loginEmployeeId, $this->_loginUserId))) {
            $this->view->nodata = true;
        }

        $this->view->detail         = $detail;
        $this->view->id             = $id;
        $this->view->context        = $context;
        $this->view->controllername = 'catalogrequest';
        $this->view->canEditMine    = $detail
            && $detail['status'] === 'Pending'
            && $this->_model->isOwnedByActor($detail, $this->_loginEmployeeId, $this->_loginUserId);

        $this->_injectMenuContext($context);
    }

    /* =================================================================================
     * GROUP 3: MODIFICATION & PERSISTENCE
     * ================================================================================= */

    /**
     * Displays the Add Catalog Request form.
     *
     * @return void
     */
    public function addAction()
    {
        $context = $this->_resolveContext($this->getRequest()->getParam('context', 'mine'));
        $this->view->form    = $this->_prepareForm(null, false, $context);
        $this->view->context = $context;
        $this->_injectMenuContext($context);
        $this->render('save');
    }

    /**
     * Handles the On-The-Fly Popup Add workflow for requesting a missing item
     * from within Employee Skill / Certification / Education forms (SSOT VIII).
     *
     * @return void
     */
    public function addpopupAction()
    {
        Zend_Layout::getMvcInstance()->setLayoutPath(APPLICATION_PATH . '/layouts/scripts/popup/');

        $request      = $this->getRequest();
        $targetEntity = trim((string)$request->getParam('target_entity', ''));

        $form = new Default_Form_Catalogrequest();
        $form->setAction(BASE_URL . 'catalogrequest/addpopup');
        $form->getElement('submit')->setAttrib('onclick', null);

        if ($targetEntity !== '' && array_key_exists($targetEntity, $this->_model->getTargetEntityOptions())) {
            $form->getElement('target_entity')->setValue($targetEntity);
        }

        $msgarray          = [];
        $this->view->popup = '';

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $targetEntity  = trim((string)$request->getParam('target_entity'));
                $requestedName = trim((string)$request->getParam('requested_name'));

                if ($this->_model->checkExistsInTargetCatalog($targetEntity, $requestedName)) {
                    $msgarray['requested_name'] = 'This item already exists in the selected catalog. Please select it directly.';
                } elseif ($this->_model->checkPendingDuplicate($targetEntity, $requestedName)) {
                    $msgarray['requested_name'] = 'A pending request for this exact item already exists.';
                } else {
                    $db = Zend_Db_Table::getDefaultAdapter();
                    $startedTransaction = !$db->getConnection()->inTransaction();
                    if ($startedTransaction) {
                        $db->beginTransaction();
                    }

                    try {
                        $refUrl = trim((string)$request->getParam('reference_url', ''));

                        $data = [
                            'target_entity'            => $targetEntity,
                            'requested_name'           => $requestedName,
                            'reference_url'            => ($refUrl !== '') ? $refUrl : null,
                            'description'              => trim((string)$request->getParam('description')),
                            'requested_by_employee_id' => $this->_loginEmployeeId
                        ];

                        $newId  = $this->_model->saveRecord($data);
                        $menuId = defined('MY_CATALOG_REQUEST_MENU_ID') ? MY_CATALOG_REQUEST_MENU_ID : 419;
                        sapp_Global::logManager($menuId, 1, $this->_loginUserId, $newId);

                        if ($startedTransaction) {
                            $db->commit();
                        }

                        $this->view->eventact = 'submitted';
                        $this->view->popup    = 'close';
                    } catch (\Throwable $dbError) {
                        if ($startedTransaction && $db->getConnection()->inTransaction()) {
                            $db->rollBack();
                        }
                        error_log('CatalogRequest Popup Save Error: ' . $dbError->getMessage());
                        $msgarray['error'] = 'System error occurred while submitting the catalog request.';
                    }
                }
            } else {
                foreach ($form->getMessages() as $field => $errors) {
                    $msgarray[$field] = current($errors);
                }
            }
        }

        $this->view->controllername = 'catalogrequest';
        $this->view->msgarray       = $msgarray;
        $this->view->form           = $form;
    }

    /**
     * Displays the Edit form for Pending requests (in 'mine' context) or redirects
     * HR reviewers to the Governance Resolution screen (in 'manage' context).
     *
     * @return void
     */
    public function editAction()
    {
        $request = $this->getRequest();
        $id      = (int)$request->getParam('id');
        $context = $this->_resolveContext($request->getParam('context'));

        if ($id <= 0) {
            $this->addAction();
            return;
        }

        if ($context === 'manage') {
            $this->_redirect('catalogrequest/resolve/id/' . $id);
            return;
        }

        $row = ($id > 0) ? $this->_model->getRecordById($id) : null;
        if (!$row) {
            $this->_helper->flashMessenger->addMessage(['error' => 'Catalog request not found.']);
            $this->_redirect('catalogrequest/mine');
            return;
        }

        if (!$this->_model->isOwnedByActor($row, $this->_loginEmployeeId, $this->_loginUserId)) {
            $this->_helper->flashMessenger->addMessage(['error' => 'You can only modify your own catalog requests.']);
            $this->_redirect('catalogrequest/mine');
            return;
        }

        if ($row['status'] !== 'Pending') {
            $this->_helper->flashMessenger->addMessage(['error' => "This request is already {$row['status']} and can no longer be edited."]);
            $this->_redirect('catalogrequest/mine');
            return;
        }

        $this->view->form    = $this->_prepareForm($id, false, 'mine');
        $this->view->context = 'mine';
        $this->_injectMenuContext('mine');
        $this->render('save');
    }

    /**
     * Displays the HR Governance Resolution screen for a Pending Catalog Request.
     *
     * @return void
     */
    public function resolveAction()
    {
        $id  = (int)$this->getRequest()->getParam('id');
        $row = ($id > 0) ? $this->_model->getDetailedRecordById($id) : null;

        if (!$row) {
            $this->view->nodata = true;
            $this->_injectMenuContext('manage');
            return;
        }

        if ($row['status'] !== 'Pending') {
            $this->_helper->flashMessenger->addMessage(['error' => "This catalog request has already been {$row['status']} and is locked."]);
            $this->_redirect('catalogrequest');
            return;
        }

        $this->view->detail = $row;
        $this->view->form   = $this->_prepareResolveForm($row);
        $this->view->id     = $id;
        $this->_injectMenuContext('manage');
    }

    /**
     * Processes the HR Governance Resolution (Approve & Create, Map, or Reject) via AJAX JSON.
     *
     * @return void
     */
    public function resolverequestAction()
    {
        $request = $this->getRequest();
        if (!$request->isPost()) {
            return;
        }

        $id  = (int)$request->getParam('id');
        $row = ($id > 0) ? $this->_model->getRecordById($id) : null;

        if (!$row) {
            $this->_helper->json(['result' => 'exception', 'message' => 'Catalog request not found.']);
            return;
        }

        if ($row['status'] !== 'Pending') {
            $this->_helper->json(['result' => 'exception', 'message' => 'This catalog request has already been resolved.']);
            return;
        }

        $form = $this->_prepareResolveForm($row);
        $action = trim((string)$request->getParam('resolution_action', ''));
        $entity = $row['target_entity'];

        // Dynamically enforce required validators based on selected decision & target entity
        if ($action === 'Approve') {
            $form->getElement('code')->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Please assign a catalog code.']);
            $form->getElement('canonical_name')->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Please enter the canonical name.']);

            if ($entity === 'Skill') {
                $form->getElement('skill_category_id')->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Please select a skill category.']);
                $form->getElement('measurement_id')->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Please select a measurement scale.']);
                $form->getElement('sort_order')->setRequired(true);
            } elseif ($entity === 'CertificateProvider') {
                $form->getElement('provider_category_id')->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Please select a provider category.']);
            } elseif ($entity === 'Certificate') {
                $form->getElement('certificate_category_id')->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Please select a certificate category.']);
            }
        } elseif ($action === 'Map') {
            $form->getElement('existing_record_id')->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Please select an existing canonical record.']);
        } elseif ($action === 'Reject') {
            $form->getElement('reviewer_notes')->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Please enter reviewer notes explaining the rejection.']);
        }

        if (!$form->isValid($request->getPost())) {
            $this->_helper->json($form->getMessages());
            return;
        }

        try {
            $this->_model->resolveRequest($id, $action, $request->getPost(), $this->_loginEmployeeId);

            $menuId = defined('CATALOG_REQUEST_MENU_ID') ? CATALOG_REQUEST_MENU_ID : 420;
            sapp_Global::logManager($menuId, 2, $this->_loginUserId, $id);

            $labelMap = [
                'Approve' => 'approved and added to the master catalog',
                'Map'     => 'mapped to an existing canonical catalog entry',
                'Reject'  => 'rejected'
            ];
            $msgText = $labelMap[$action] ?? 'resolved';
            $this->_helper->flashMessenger->addMessage(['success' => "Catalog Request {$msgText} successfully."]);
            $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
        } catch (\Throwable $e) {
            error_log('CatalogRequest Resolve Error: ' . $e->getMessage());
            $this->_helper->json(['result' => 'exception', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Persists a Catalog Request (Add / Edit Pending) via AJAX JSON submission.
     *
     * @return void
     */
    public function saveAction()
    {
        $form    = new Default_Form_Catalogrequest();
        $request = $this->getRequest();

        if ($request->isPost()) {
            if ($form->isValid($request->getPost())) {
                $id            = (int)$request->getParam('id');
                $context       = $this->_resolveContext($request->getParam('context', 'mine'));
                $targetEntity  = trim((string)$request->getParam('target_entity'));
                $requestedName = trim((string)$request->getParam('requested_name'));

                if ($id > 0) {
                    $existing = $this->_model->getRecordById($id);
                    if (!$existing) {
                        $this->_helper->json(['result' => 'exception', 'message' => 'Catalog request not found.']);
                        return;
                    }
                    if ($existing['status'] !== 'Pending') {
                        $this->_helper->json(['result' => 'exception', 'message' => 'Only Pending catalog requests can be edited.']);
                        return;
                    }
                    if ($context === 'mine' && !$this->_model->isOwnedByActor($existing, $this->_loginEmployeeId, $this->_loginUserId)) {
                        $this->_helper->json(['result' => 'exception', 'message' => 'You can only edit your own catalog requests.']);
                        return;
                    }
                }

                if ($this->_model->checkExistsInTargetCatalog($targetEntity, $requestedName)) {
                    $this->_helper->json(['requested_name' => 'This item already exists in the selected catalog. Please select it directly.']);
                    return;
                }

                if ($this->_model->checkPendingDuplicate($targetEntity, $requestedName, ($id > 0 ? $id : null))) {
                    $this->_helper->json(['requested_name' => 'A pending request for this exact item already exists.']);
                    return;
                }

                $db = Zend_Db_Table::getDefaultAdapter();
                $startedTransaction = !$db->getConnection()->inTransaction();
                if ($startedTransaction) {
                    $db->beginTransaction();
                }

                try {
                    $refUrl = trim((string)$request->getParam('reference_url', ''));

                    $data = [
                        'target_entity'  => $targetEntity,
                        'requested_name' => $requestedName,
                        'reference_url'  => ($refUrl !== '') ? $refUrl : null,
                        'description'    => trim((string)$request->getParam('description'))
                    ];

                    if ($id <= 0) {
                        $data['requested_by_employee_id'] = $this->_loginEmployeeId;
                    }

                    $actionFlag = ($id > 0) ? 2 : 1;
                    $savedId    = $this->_model->saveRecord($data, $id);
                    $recordId   = ($id > 0) ? $id : $savedId;

                    $menuId = ($context === 'manage')
                        ? (defined('CATALOG_REQUEST_MENU_ID') ? CATALOG_REQUEST_MENU_ID : 420)
                        : (defined('MY_CATALOG_REQUEST_MENU_ID') ? MY_CATALOG_REQUEST_MENU_ID : 419);
                    sapp_Global::logManager($menuId, $actionFlag, $this->_loginUserId, $recordId);

                    if ($startedTransaction) {
                        $db->commit();
                    }

                    $msg = ($actionFlag == 1) ? 'Submitted' : 'Updated';
                    $this->_helper->flashMessenger->addMessage(['success' => "Catalog Request $msg successfully."]);
                    $this->_helper->json(['result' => 'saved', 'nomessage' => 'yes']);
                } catch (\Throwable $e) {
                    if ($startedTransaction && $db->getConnection()->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('CatalogRequest Save Error: ' . $e->getMessage());
                    $this->_helper->json(['result' => 'exception', 'message' => 'System error occurred while saving the request.']);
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
     * Soft-deletes/cancels a Pending Catalog Request via AJAX.
     *
     * @return void
     */
    public function deleteAction()
    {
        $request = $this->getRequest();
        $id      = (int)$request->getParam('objid');
        $context = $this->_resolveContext($request->getParam('context', 'mine'));

        if ($id) {
            try {
                $row = $this->_model->getRecordById($id);
                if ($row && $context === 'mine' && !$this->_model->isOwnedByActor($row, $this->_loginEmployeeId, $this->_loginUserId)) {
                    throw new Exception('You can only cancel your own catalog requests.');
                }

                $this->_model->deleteRecord($id);

                $menuId = ($context === 'manage')
                    ? (defined('CATALOG_REQUEST_MENU_ID') ? CATALOG_REQUEST_MENU_ID : 420)
                    : (defined('MY_CATALOG_REQUEST_MENU_ID') ? MY_CATALOG_REQUEST_MENU_ID : 419);
                sapp_Global::logManager($menuId, 3, $this->_loginUserId, $id);

                $this->_helper->json(['msgtype' => 'success', 'message' => 'Catalog Request cancelled successfully.']);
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

            $menuId = defined('CATALOG_REQUEST_MENU_ID') ? CATALOG_REQUEST_MENU_ID : 420;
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
     * Injects explicit absolute menu highlighting and menu_id per SSOT V.15-V.16.
     *
     * @param string $context
     * @return void
     */
    private function _injectMenuContext($context)
    {
        if ($context === 'mine') {
            $this->view->menu_id       = defined('MY_CATALOG_REQUEST_MENU_ID') ? MY_CATALOG_REQUEST_MENU_ID : 419;
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/catalogrequest/mine';
        } else {
            $this->view->menu_id       = defined('CATALOG_REQUEST_MENU_ID') ? CATALOG_REQUEST_MENU_ID : 420;
            $this->view->activeMenuUrl = rtrim(BASE_URL, '/') . '/catalogrequest';
        }
    }

    /**
     * Populates the requester Catalog Request form and sets read-only state if needed.
     *
     * @param int|null $id
     * @param bool     $readonly
     * @param string   $context
     * @return Default_Form_Catalogrequest
     */
    private function _prepareForm($id = null, $readonly = false, $context = 'mine')
    {
        $form = new Default_Form_Catalogrequest();
        $form->getElement('context')->setValue($context);

        if ($id) {
            $data = $this->_model->getRecordById($id);
            if ($data) {
                $form->populate($data);
                $form->getElement('submit')->setLabel('Update Request');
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
     * Populates the HR Resolution form dynamically based on the request's target entity.
     *
     * @param array $requestRow
     * @return Default_Form_Catalogrequestresolve
     */
    private function _prepareResolveForm(array $requestRow)
    {
        $form   = new Default_Form_Catalogrequestresolve();
        $entity = $requestRow['target_entity'];

        $form->getElement('id')->setValue((int)$requestRow['id']);
        $form->getElement('target_entity')->setValue($entity);
        $form->getElement('canonical_name')->setValue($requestRow['requested_name']);

        // Populate existing records for "Map to Existing"
        $existingPairs = $this->_model->getPairsByTargetEntity($entity, true);
        $form->getElement('existing_record_id')
            ->addMultiOption('', 'Select Existing Catalog Entry')
            ->addMultiOptions($existingPairs);

        // Populate entity-specific lookup dropdowns
        if ($entity === 'Skill') {
            $catModel   = new Default_Model_Skillcategory();
            $measModel  = new Default_Model_Measurement();
            $skillModel = new Default_Model_Skill();

            $form->getElement('skill_category_id')
                ->addMultiOption('', 'Select Skill Category')
                ->addMultiOptions($catModel->getPairs(true));

            $form->getElement('measurement_id')
                ->addMultiOption('', 'Select Measurement Scale')
                ->addMultiOptions($measModel->getPairs(true));

            $form->getElement('parent_id')
                ->addMultiOption('', 'Root Level (No Parent)')
                ->addMultiOptions($skillModel->getSummaryBreadcrumbPairs(null, true));
        } elseif ($entity === 'CertificateProvider') {
            $provCatModel = new Default_Model_Certificateprovidercategory();
            $form->getElement('provider_category_id')
                ->addMultiOption('', 'Select Provider Category')
                ->addMultiOptions($provCatModel->getPairs(true));
        } elseif ($entity === 'Certificate') {
            $certCatModel = new Default_Model_Certificatecategory();
            $provModel    = new Default_Model_Certificateprovider();

            $form->getElement('certificate_category_id')
                ->addMultiOption('', 'Select Certificate Category')
                ->addMultiOptions($certCatModel->getPairs(true));

            $form->getElement('provider_id')
                ->addMultiOption('', 'Vendor-Agnostic / None')
                ->addMultiOptions($provModel->getPairs(true));
        }

        return $form;
    }

    /**
     * Unified DataGrid coordinator for both 'mine' and 'manage' contexts (SSOT V.16).
     *
     * @param string $context
     * @return void
     */
    private function _processGrid($context)
    {
        try {
            $request = $this->getRequest();
            $call    = $request->getParam('call');
            if ($call == 'ajaxcall') {
                $this->_helper->layout->disableLayout();
            }

            $searchData    = (string)$request->getParam('searchData', '');
            $refresh       = $request->getParam('refresh');
            $dashboardcall = $request->getParam('dashboradcall');
            $page          = $request->getParam('page', 1);

            $sort    = $request->getParam('sort', 'ASC');
            $by      = $request->getParam('by', 'status');
            $perPage = ($dashboardcall == 'Yes')
                ? $request->getParam('per_page', DASHBOARD_PERPAGE)
                : $request->getParam('per_page', PERPAGE);

            if ($refresh == 'refresh') {
                $sort       = 'ASC';
                $by         = 'status';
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
                $context,
                $this->_loginEmployeeId,
                $this->_loginUserId
            );

            $this->view->dataArray = [$dataTmp];
            $this->view->call      = $call;
            $this->view->context   = $context;
            $this->view->messages  = $this->_helper->flashMessenger->getMessages();
            $this->_injectMenuContext($context);
        } catch (\Throwable $e) {
            error_log('CatalogRequest Grid Error: ' . $e->getMessage());
            if (APPLICATION_ENV == 'development') {
                Zend_Debug::dump($e->getMessage());
            }
        }
    }

    /**
     * Sanitizes routing context to strictly 'mine' or 'manage'.
     *
     * @param string|null $rawContext
     * @return string
     */
    private function _resolveContext($rawContext)
    {
        return ($rawContext === 'mine') ? 'mine' : 'manage';
    }
}
