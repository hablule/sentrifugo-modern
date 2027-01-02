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
 * Empscheduleexception Form
 *
 * Defines validation and AJAX submission configuration for single-date
 * employee schedule overrides (`main_emp_schedule_exception`).
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Empscheduleexception extends Zend_Form
{
    /**
     * Initializes form elements, validators, and decorators.
     *
     * @return void
     */
    public function init()
    {
        /* --------------------------------------------------------------
         * 1. Form Configuration (SSOT VI.5)
         * -------------------------------------------------------------- */
        $this->setMethod('post');
        $this->setAttrib('id', 'formid');
        $this->setAttrib('name', 'empscheduleexception');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int) $request->getParam('id', 0);

        /* --------------------------------------------------------------
         * 2. Explicit Validator Declarations (SSOT VI.4)
         * -------------------------------------------------------------- */
        $dateValidator = [
            'Date',
            true,
            [
                'format'   => 'yyyy-MM-dd',
                'messages' => [
                    Zend_Validate_Date::FALSEFORMAT  => 'Please enter a valid date (YYYY-MM-DD).',
                    Zend_Validate_Date::INVALID_DATE => 'Please enter a valid calendar date.',
                ],
            ],
        ];

        $reasonRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,:\/]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Reason must contain letters and cannot start with a space.',
                ],
            ],
        ];

        /* --------------------------------------------------------------
         * 3. Hidden Elements
         * -------------------------------------------------------------- */
        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * 4. Select Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        $exception_type = new Zend_Form_Element_Select('exception_type');
        $exception_type->setLabel('Override Type')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOptions([
                'SHIFT_OVERRIDE' => 'Shift Override (Replace shift on working day)',
                'REST_DAY'       => 'Rest Day (Convert working day to off-day)',
                'WORKING_DAY'    => 'Working Day (Assign shift on rest day)',
            ]);

        $shift_id = new Zend_Form_Element_Select('shift_id');
        $shift_id->setLabel('Replacement / Assigned Shift')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false); // Conditionally enforced in Controller saveAction

        /* --------------------------------------------------------------
         * 5. Text Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $exception_date = new Zend_Form_Element_Text('exception_date');
        $exception_date->setLabel('Exception Date')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD', 'autocomplete' => 'off'])
            ->setValue(date('Y-m-d'))
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an exception date.'])
            ->addValidator($dateValidator[0], $dateValidator[1], $dateValidator[2]);

        $reason = new Zend_Form_Element_Text('reason');
        $reason->setLabel('Reason')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '255', 'placeholder' => 'e.g., Compensatory off for weekend deployment'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a reason for this schedule override.'])
            ->addValidator('StringLength', true, ['max' => 255, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Reason cannot exceed 255 characters.']])
            ->addValidator($reasonRegexValidator[0], $reasonRegexValidator[1], $reasonRegexValidator[2]);

        /* --------------------------------------------------------------
         * 6. Textarea Elements
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Additional Notes')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', true, ['max' => 255, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Notes cannot exceed 255 characters.']]);

        /* --------------------------------------------------------------
         * 7. Checkbox Elements
         * -------------------------------------------------------------- */
        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * 8. Submit Element (SSOT VI.8 & VI.9)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $urlAction  = "'empscheduleexception/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'empscheduleexception\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * 9. Build & Decorate (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $employee_id,
            $exception_type,
            $shift_id,
            $exception_date,
            $reason,
            $description,
            $isactive,
            $submit,
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
