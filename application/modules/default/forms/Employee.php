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
 * Employee Form
 *
 * Defines canonical Core Operational Identity elements (`main_employee`),
 * strict regex/length validation, read-only cached field handling, and
 * secure avatar file upload element.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Employee extends Zend_Form
{
    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initialize Employee form elements, validators, and decorators.
     *
     * @return void
     */
    public function init()
    {
        $this->setMethod('post');
        $this->setAttrib('id', 'formid');
        $this->setAttrib('name', 'employee');
        $this->setAttrib('enctype', 'multipart/form-data');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        $excludeClause = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';

        /* --------------------------------------------------------------
         * STANDARD REGEX VALIDATORS (SSOT VI.4)
         * -------------------------------------------------------------- */

        $codeRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z0-9])[a-zA-Z0-9_\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Employee code may only contain letters, numbers, underscores, or hyphens (no spaces).',
                ],
            ],
        ];

        $personNameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => "/^(?=.*[a-zA-Z])([^ ][a-zA-Z .'\-]*)$/",
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Name must contain letters, cannot start with a space, and may only use letters, spaces, dots, hyphens, or apostrophes.',
                ],
            ],
        ];

        $emailRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?!.*\.{2})[a-zA-Z0-9_.+-]+@[a-zA-Z0-9-]+\.[a-zA-Z0-9-.]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Please enter a valid work email address.',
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

        $yearsExpRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^\d{1,2}(\.\d{1,2})?$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Years of experience must be a valid number (e.g., 5 or 3.5).',
                ],
            ],
        ];

        /* --------------------------------------------------------------
         * TYPE: HIDDEN (Alphabetical)
         * -------------------------------------------------------------- */

        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * TYPE: SELECT (Alphabetical)
         * -------------------------------------------------------------- */

        $backgroundchk_status = new Zend_Form_Element_Select('backgroundchk_status');
        $backgroundchk_status->setLabel('Background Check Status')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false)
            ->addMultiOptions([
                'Yet to start'   => 'Yet to start',
                'In Process'     => 'In Process',
                'Completed'      => 'Completed',
                'On hold'        => 'On hold',
                'Not Applicable' => 'Not Applicable',
            ])
            ->setValue('Yet to start');

        $candidatereferredby = new Zend_Form_Element_Select('candidatereferredby');
        $candidatereferredby->setLabel('Referred By')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $current_position_id = new Zend_Form_Element_Select('current_position_id');
        $current_position_id->setLabel('Current Position')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $employment_type_id = new Zend_Form_Element_Select('employment_type_id');
        $employment_type_id->setLabel('Employment Type')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employment type.']);

        $modeofentry = new Zend_Form_Element_Select('modeofentry');
        $modeofentry->setLabel('Entry Mode')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $reporting_manager_id = new Zend_Form_Element_Select('reporting_manager_id');
        $reporting_manager_id->setLabel('Reporting Manager')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $title_id = new Zend_Form_Element_Select('title_id');
        $title_id->setLabel('Title / Salutation')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */

        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Employee Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., EMP-1042'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter an employee code.'])
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $codeUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_employee',
            'field'   => 'code',
            'exclude' => $excludeClause,
        ]);
        $codeUnique->setMessage('This employee code already exists.');
        $code->addValidator($codeUnique);

        $date_of_joining = new Zend_Form_Element_Text('date_of_joining');
        $date_of_joining->setLabel('Date of Joining')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select the date of joining.'])
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $date_of_leaving = new Zend_Form_Element_Text('date_of_leaving');
        $date_of_leaving->setLabel('Date of Leaving')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $firstname = new Zend_Form_Element_Text('firstname');
        $firstname->setLabel('First Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '50'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter first name.'])
            ->addValidator('StringLength', false, ['max' => 50])
            ->addValidator($personNameRegexValidator[0], $personNameRegexValidator[1], $personNameRegexValidator[2]);

        $lastname = new Zend_Form_Element_Text('lastname');
        $lastname->setLabel('Last Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '50'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter last name.'])
            ->addValidator('StringLength', false, ['max' => 50])
            ->addValidator($personNameRegexValidator[0], $personNameRegexValidator[1], $personNameRegexValidator[2]);

        $middlename = new Zend_Form_Element_Text('middlename');
        $middlename->setLabel('Middle Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '50'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 50])
            ->addValidator($personNameRegexValidator[0], $personNameRegexValidator[1], $personNameRegexValidator[2]);

        $primary_work_email = new Zend_Form_Element_Text('primary_work_email');
        $primary_work_email->setLabel('Primary Work Email')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'name@company.com'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter primary work email.'])
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($emailRegexValidator[0], $emailRegexValidator[1], $emailRegexValidator[2]);

        $emailUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_employee',
            'field'   => 'primary_work_email',
            'exclude' => $excludeClause,
        ]);
        $emailUnique->setMessage('This work email address is already assigned to another employee.');
        $primary_work_email->addValidator($emailUnique);

        $years_exp = new Zend_Form_Element_Text('years_exp');
        $years_exp->setLabel('Prior Experience (Years)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '20', 'placeholder' => 'e.g., 5'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 20])
            ->addValidator($yearsExpRegexValidator[0], $yearsExpRegexValidator[1], $yearsExpRegexValidator[2]);

        /* --------------------------------------------------------------
         * TYPE: FILE (Avatar - validated cleanly via $_FILES in Controller)
         * -------------------------------------------------------------- */

        $profileimg = new Zend_Form_Element_File('profileimg');
        $profileimg->setLabel('Profile Photo')
            ->setAttribs([
                'accept' => 'image/jpeg,image/png,image/gif,.jpg,.jpeg,.png,.gif',
                'class'  => 'formDataElement',
            ])
            ->setRequired(false)
            ->addValidator('Size', false, ['max' => '2MB'])
            ->addValidator('Extension', false, 'jpg,jpeg,png,gif');

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA (Alphabetical)
         * -------------------------------------------------------------- */

        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Notes / Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        /* --------------------------------------------------------------
         * TYPE: CHECKBOX (Alphabetical)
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
            $idElement,
            $backgroundchk_status,
            $candidatereferredby,
            $current_position_id,
            $employment_type_id,
            $modeofentry,
            $reporting_manager_id,
            $title_id,
            $code,
            $date_of_joining,
            $date_of_leaving,
            $firstname,
            $lastname,
            $middlename,
            $primary_work_email,
            $years_exp,
            $profileimg,
            $description,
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
