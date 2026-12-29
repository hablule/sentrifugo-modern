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
 * Employee Relationship Form
 *
 * Defines validation and upload rules for `main_emp_relationship`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Emprelationship extends Zend_Form
{
    public function init()
    {
        $this->setMethod('post');
        $this->setAttrib('id', 'formid');
        $this->setAttrib('name', 'emprelationship');
        $this->setAttrib('enctype', 'multipart/form-data');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        $nameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z \-\'.]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Name must contain letters and cannot start with a space.',
                ],
            ],
        ];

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

        $bloodgroup_id = new Zend_Form_Element_Select('bloodgroup_id');
        $bloodgroup_id->setLabel('Blood Group (Optional)')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $custody_type = new Zend_Form_Element_Select('custody_type');
        $custody_type->setLabel('Custody Status (Optional)')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false)
            ->addMultiOptions([
                ''                => 'Not Applicable',
                'BOTH_PARENTS'    => 'Both Parents',
                'FORMER_SPOUSE'   => 'Former Spouse',
                'SUBSCRIBER_ONLY' => 'Employee / Subscriber Only',
                'OTHER_UNKNOWN'   => 'Other / Unknown',
            ]);

        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        $gender_id = new Zend_Form_Element_Select('gender_id');
        $gender_id->setLabel('Gender (Optional)')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $relationship_id = new Zend_Form_Element_Select('relationship_id');
        $relationship_id->setLabel('Relationship')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a relationship.']);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */

        $dob = new Zend_Form_Element_Text('dob');
        $dob->setLabel('Date of Birth (Optional)')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $firstname = new Zend_Form_Element_Text('firstname');
        $firstname->setLabel('First Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter first name.'])
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $lastname = new Zend_Form_Element_Text('lastname');
        $lastname->setLabel('Last Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter last name.'])
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $middlename = new Zend_Form_Element_Text('middlename');
        $middlename->setLabel('Middle Name (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 60]);

        /* --------------------------------------------------------------
         * TYPE: FILE (SSOT VI.10 & VI.11)
         * -------------------------------------------------------------- */

        $attestation_file = new Zend_Form_Element_File('attestation_file');
        $attestation_file->setLabel('Supporting Certificate (Optional)')
            ->setAttrib('accept', '.pdf,.jpg,.jpeg,.png,.doc,.docx')
            ->setRequired(false)
            ->addValidator('Size', false, ['max' => '2MB'])
            ->addValidator('Extension', false, 'pdf,jpg,jpeg,png,doc,docx');

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA
         * -------------------------------------------------------------- */

        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Notes / Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        /* --------------------------------------------------------------
         * TYPE: CHECKBOX (Alphabetical)
         * -------------------------------------------------------------- */

        $is_beneficiary = new Zend_Form_Element_Checkbox('is_beneficiary');
        $is_beneficiary->setLabel('Insurance / Benefits Beneficiary')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $is_dependent = new Zend_Form_Element_Checkbox('is_dependent');
        $is_dependent->setLabel('Tax / Benefits Dependent')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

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

        $this->addElements([
            $existing_attestation,
            $idElement,
            $bloodgroup_id,
            $custody_type,
            $employee_id,
            $gender_id,
            $relationship_id,
            $dob,
            $firstname,
            $lastname,
            $middlename,
            $attestation_file,
            $description,
            $is_beneficiary,
            $is_dependent,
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
