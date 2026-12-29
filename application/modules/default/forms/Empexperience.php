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
 * Employee Experience Form
 *
 * Defines validation, filters, and attestation upload rules for `main_emp_experience`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Empexperience extends Zend_Form
{
    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initialize form elements, validators, and decorators.
     *
     * @return void
     */
    public function init()
    {
        $this->setMethod('post');
        $this->setAttrib('id', 'formid');
        $this->setAttrib('name', 'empexperience');
        $this->setAttrib('enctype', 'multipart/form-data');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        $dateRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^\d{4}-\d{2}-\d{2}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Date must follow YYYY-MM-DD format.',
                ],
            ],
        ];

        $nameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,\'\/]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Must contain letters and cannot start with a space.',
                ],
            ],
        ];

        $emailRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?!.*\.{2})[a-zA-Z0-9_.+-]+@[a-zA-Z0-9-]+\.[a-zA-Z0-9-.]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Please enter a valid email address.',
                ],
            ],
        ];

        $phoneRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[0-9+\-\(\) ]{5,30}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Please enter a valid contact number.',
                ],
            ],
        ];

        /* --------------------------------------------------------------
         * TYPE: HIDDEN (Alphabetical)
         * -------------------------------------------------------------- */

        $existing_attestation = new Zend_Form_Element_Hidden('existing_attestation');
        $existing_attestation->setAttrib('id', 'existing_attestation');

        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * TYPE: SELECT (Alphabetical)
         * -------------------------------------------------------------- */

        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */

        $company_name = new Zend_Form_Element_Text('company_name');
        $company_name->setLabel('Company / Employer Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '150', 'placeholder' => 'e.g., Acme Corporation'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter company name.'])
            ->addValidator('StringLength', false, ['max' => 150])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $company_website = new Zend_Form_Element_Text('company_website');
        $company_website->setLabel('Company Website (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '255', 'placeholder' => 'https://example.com'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        $designation = new Zend_Form_Element_Text('designation');
        $designation->setLabel('Designation / Job Title')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Software Engineer'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter designation.'])
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $from_date = new Zend_Form_Element_Text('from_date');
        $from_date->setLabel('From Date')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter start date.'])
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $reason_for_leaving = new Zend_Form_Element_Text('reason_for_leaving');
        $reason_for_leaving->setLabel('Reason for Leaving (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '255'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        $reference_contact = new Zend_Form_Element_Text('reference_contact');
        $reference_contact->setLabel('Reference Phone (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '50', 'placeholder' => '+1-555-234-5678'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 50])
            ->addValidator($phoneRegexValidator[0], $phoneRegexValidator[1], $phoneRegexValidator[2]);

        $reference_email = new Zend_Form_Element_Text('reference_email');
        $reference_email->setLabel('Reference Email (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToLower')
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($emailRegexValidator[0], $emailRegexValidator[1], $emailRegexValidator[2]);

        $reference_name = new Zend_Form_Element_Text('reference_name');
        $reference_name->setLabel('Reference Name (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $to_date = new Zend_Form_Element_Text('to_date');
        $to_date->setLabel('To Date (Optional)')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        /* --------------------------------------------------------------
         * TYPE: FILE (SSOT VI.10 & VI.11)
         * -------------------------------------------------------------- */

        $attestation_file = new Zend_Form_Element_File('attestation_file');
        $attestation_file->setLabel('Experience / Relieving Letter (Optional)')
            ->setAttrib('accept', '.pdf,.jpg,.jpeg,.png,.doc,.docx')
            ->setRequired(false)
            ->addValidator('Size', false, ['max' => '2MB'])
            ->addValidator('Extension', false, 'pdf,jpg,jpeg,png,doc,docx');

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA (Alphabetical)
         * -------------------------------------------------------------- */

        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Notes / Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        $responsibilities = new Zend_Form_Element_Textarea('responsibilities');
        $responsibilities->setLabel('Key Responsibilities (Optional)')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4])
            ->addFilter('StringTrim')
            ->addFilter('StripTags');

        /* --------------------------------------------------------------
         * TYPE: CHECKBOX
         * -------------------------------------------------------------- */

        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * TYPE: SUBMIT (SSOT VI.8 & VII.10)
         * -------------------------------------------------------------- */

        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */

        $this->addElements([
            $existing_attestation,
            $idElement,
            $employee_id,
            $company_name,
            $company_website,
            $designation,
            $from_date,
            $reason_for_leaving,
            $reference_contact,
            $reference_email,
            $reference_name,
            $to_date,
            $attestation_file,
            $description,
            $responsibilities,
            $isactive,
            $submit,
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            if ($element instanceof Zend_Form_Element_File) {
                $element->setDecorators(['File']);
            } else {
                $element->setDecorators(['ViewHelper']);
            }
        }
    }
}
