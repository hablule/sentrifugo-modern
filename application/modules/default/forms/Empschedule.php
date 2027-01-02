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
 * Empschedule Form
 *
 * Defines effective-dated employee schedule assignment inputs and validators
 * for `main_emp_schedule`.
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Empschedule extends Zend_Form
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
        $this->setAttrib('name', 'empschedule');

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

        $schedule_id = new Zend_Form_Element_Select('schedule_id');
        $schedule_id->setLabel('Work Schedule')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a work schedule.']);

        $timezone_id = new Zend_Form_Element_Select('timezone_id');
        $timezone_id->setLabel('Timezone Override (Optional)')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        /* --------------------------------------------------------------
         * 5. Text Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $cycle_start_offset = new Zend_Form_Element_Text('cycle_start_offset');
        $cycle_start_offset->setLabel('Cycle Start Offset (Days)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '2', 'placeholder' => '0'])
            ->setValue('0')
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Offset must be a whole number (0 or greater).']])
            ->addValidator('Between', true, ['min' => 0, 'max' => 89, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Offset must be between 0 and 89 days.']]);

        $end_date = new Zend_Form_Element_Text('end_date');
        $end_date->setLabel('End Date (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD', 'autocomplete' => 'off'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator($dateValidator[0], $dateValidator[1], $dateValidator[2]);

        $start_date = new Zend_Form_Element_Text('start_date');
        $start_date->setLabel('Start Date')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD', 'autocomplete' => 'off'])
            ->setValue(date('Y-m-d'))
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a start date.'])
            ->addValidator($dateValidator[0], $dateValidator[1], $dateValidator[2]);

        /* --------------------------------------------------------------
         * 6. Textarea Elements
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Description / Notes')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', true, ['max' => 255, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Description cannot exceed 255 characters.']]);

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

        $urlAction  = "'empschedule/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'empschedule\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * 9. Build & Decorate (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $employee_id,
            $schedule_id,
            $timezone_id,
            $cycle_start_offset,
            $end_date,
            $start_date,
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
