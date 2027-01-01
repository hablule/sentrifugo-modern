<?php
/********************************************************************************* 
 *  This file is part of Sentrifugo.
 *  Copyright (C) 2014 Sapplica
 *   
 *  Sentrifugo is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  Sentrifugo is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with Sentrifugo.  If not, see <http://www.gnu.org/licenses/>.
 *
 *  Sentrifugo Support <support@sentrifugo.com>
 ********************************************************************************/

class Expenses_Model_Paymentmode extends Zend_Db_Table_Abstract
{
    protected $_name = 'expense_payment_methods';
    protected $_primary = 'id';
	
	
	
	
	public function getGrid($sort,$by,$perPage,$pageNo,$searchData,$call,$dashboardcall,$a='',$b='',$c='',$d='')
	{
		$searchQuery = '';
		$searchArray = [];
		$data = [];

		  if($searchData != '' && $searchData!='undefined')
        {
            $searchValues = json_decode($searchData);
            if(count($searchValues) >0)
            {
                foreach($searchValues as $key => $val)
                {    
                    if($key == 'created_date')                    
                        $searchQuery .= " date(".$key.") = '".  sapp_Global::change_date($val,'database')."' AND ";					
                    else
                        $searchQuery .= " ".$key." like '%".$val."%' AND ";
                    $searchArray[$key] = $val;
                }
                $searchQuery = rtrim($searchQuery," AND");
            }
        }
			
		$objName = 'paymentmode';
		
		$tableFields = [
					'action'=>'Action',
					'payment_method_name' => 'Payment Mode',
					'userfullname' => 'Created By',
					'created_date' => 'Created Date',
		];
	//echo "<pre/>"; print_r($tableFields);exit;
		$tablecontent = $this->getPaymentModeData($sort, $by, $pageNo, $perPage,$searchQuery);
		$dataTmp = [
			'sort' => $sort,
			'by' => $by,
			'pageNo' => $pageNo,
			'perPage' => $perPage,				
			'tablecontent' => $tablecontent,
			'objectname' => $objName,
			'extra' => [],
			'tableheader' => $tableFields,
			'jsGridFnName' => 'getAjaxgridData',
			'jsFillFnName' => '',
			'searchArray' => $searchArray,
			'call'=>$call,
			'dashboardcall'=>$dashboardcall,
			'menuName' => 'Payment Mode',
			 'search_filters' => [
                            
                            'created_date'=>['type'=>'datepicker'],
                            
                        ],
			];
			return $dataTmp;
	}

	/**
	 * This will fetch all the paymentmode details.
	 *
	 * @param string $sort
	 * @param string $by
	 * @param number $pageNo
	 * @param number $perPage
	 * @param string $searchQuery
	 *
	 * @return array $payment_modes
	 */
	public function getPaymentModeData($sort, $by, $pageNo, $perPage,$searchQuery)
	{
		$where = "p.isactive = 1";

		if($searchQuery)
		$where .= " AND ".$searchQuery;
		$db = Zend_Db_Table::getDefaultAdapter();
		$payment_modes = $this->select()
		->setIntegrityCheck(false)
		->from(['p' => 'expense_payment_methods'],['p.*','created_date'=>'DATE_FORMAT(created_date,"'.DATEFORMAT_MYSQL.'")','payment_method_name'=>'p.payment_method_name'])
	    ->joinInner(['u'=>'main_user'], "u.id = p.createdby and
	    u.isactive = 1",['id'=>'p.id'])
		->joinInner(['e'=>'main_employee'],'u.employee_id = e.id',['userfullname'=>
	    'e.userfullname'])
		->where($where)
		->order("$by $sort")
		->limitPage($pageNo, $perPage); 
		return $payment_modes; 
		 

	}
	
		/*This action is used in advances */
	
    	public function getPaymentList()
	{
		$select = $this->select()
		->setIntegrityCheck(false)
		->from(['p'=>$this->_name],['p.id','payment_method_name'])
		->where('p.isactive = 1 ')
		->order('p.payment_method_name');
		return $this->fetchAll($select)->toArray();
	}
	
	
	
	
				/**
	 * This method will save or update the payment details based on the  id.
	 *
	 * @param array $data
	 * @param string $where
	 */
	public function saveOrUpdatePaymentmodeData($data, $where){
		

		if($where != ''){
			$this->update($data, $where);
			return 'update';
			
		} else {
			$this->insert($data);
			$id=$this->getAdapter()->lastInsertId($this->_name);
			return $id;
		}
	}
	public function getsinglePaymentstatusData($id)
	{
		$row = $this->fetchRow("id = '".$id."' and isactive = 1");
		if (!$row) {
			
                    return [];
		}
                else
		return $row->toArray();
	}

	
	
	
	
	public function isPaymentExistForexpense($payment_id)
	{
		$db = Zend_Db_Table::getDefaultAdapter();
		$query = "SELECT COUNT(*) as count FROM expenses WHERE isactive =1 AND expense_payment_id=".$payment_id;
		$result = $db->query($query)->fetch();
		return $result['count'];
	}
}