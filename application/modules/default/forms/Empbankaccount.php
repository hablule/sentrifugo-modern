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
 * Employee Bank Account Form
 *
 * Defines validation, IBAN/BBAN formatting, and submission behavior for
 * main_emp_bank_account. Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Empbankaccount extends Zend_Form
{
    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initializes form elements, validators, filters, and decorators.
     *
     * @return void
     */
    public function init()
    {
        $this->setMethod('post');
        $this->setAttrib('id', 'formid');
        $this->setAttrib('name', 'empbankaccount');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        // SSOT VI.4: Explicit regex validator definitions
        $holderNameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Account holder name must contain at least one letter and cannot start with a space.'
                ]
            ]
        ];

        $accountNumberRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[A-Za-z0-9\-\s]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Account number may only contain letters, numbers, spaces, and hyphens.'
                ]
            ]
        ];

        $bbanRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[A-Za-z0-9\s]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'BBAN may only contain alphanumeric characters.'
                ]
            ]
        ];

        $ibanRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[A-Z]{2}[0-9]{2}[A-Z0-9]{1,30}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'IBAN must follow ISO 13616 format (e.g., GB29HBUK40053088412093).'
                ]
            ]
        ];

        /* --------------------------------------------------------------
         * TYPE: HIDDEN
         * -------------------------------------------------------------- */
        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * TYPE: SELECT (Alphabetical)
         * -------------------------------------------------------------- */
        $bank_account_type_id = new Zend_Form_Element_Select('bank_account_type_id');
        $bank_account_type_id->setLabel('Account Type')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Account Type')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a bank account type.']);

        $bank_id = new Zend_Form_Element_Select('bank_id');
        $bank_id->setLabel('Bank')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Bank')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a bank.']);

        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Employee')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */
        $account_holder_name = new Zend_Form_Element_Text('account_holder_name');
        $account_holder_name->setLabel('Account Holder Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Arthur Pendleton'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 100, 'messages' => ['stringLengthTooLong' => 'Account holder name cannot exceed 100 characters.']])
            ->addValidator($holderNameRegexValidator[0], $holderNameRegexValidator[1], $holderNameRegexValidator[2]);

        $account_number = new Zend_Form_Element_Text('account_number');
        $account_number->setLabel('Account Number')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., 0048291044'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter an account number.'])
            ->addValidator('StringLength', false, ['max' => 60, 'messages' => ['stringLengthTooLong' => 'Account number cannot exceed 60 characters.']])
            ->addValidator($accountNumberRegexValidator[0], $accountNumberRegexValidator[1], $accountNumberRegexValidator[2]);

        $bban = new Zend_Form_Element_Text('bban');
        $bban->setLabel('BBAN')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'Basic Bank Account Number'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('StringLength', false, ['max' => 60, 'messages' => ['stringLengthTooLong' => 'BBAN cannot exceed 60 characters.']])
            ->addValidator($bbanRegexValidator[0], $bbanRegexValidator[1], $bbanRegexValidator[2]);

        $iban = new Zend_Form_Element_Text('iban');
        $iban->setLabel('IBAN')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., GB29HBUK40053088412093'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addFilter(new Zend_Filter_PregReplace(['match' => '/\s+/', 'replace' => '']))
            ->addValidator('StringLength', false, ['max' => 60, 'messages' => ['stringLengthTooLong' => 'IBAN cannot exceed 60 characters.']])
            ->addValidator($ibanRegexValidator[0], $ibanRegexValidator[1], $ibanRegexValidator[2]);

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Notes / Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255, 'messages' => ['stringLengthTooLong' => 'Description cannot exceed 255 characters.']]);

        /* --------------------------------------------------------------
         * TYPE: CHECKBOX (Alphabetical)
         * -------------------------------------------------------------- */
        $is_default = new Zend_Form_Element_Checkbox('is_default');
        $is_default->setLabel('Primary Payroll Account?')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * TYPE: SUBMIT (SSOT VI.8 & VI.9)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $urlAction  = "'empbankaccount/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'empbankaccount\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $bank_account_type_id,
            $bank_id,
            $employee_id,
            $account_holder_name,
            $account_number,
            $bban,
            $iban,
            $description,
            $is_default,
            $isactive,
            $submit
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
