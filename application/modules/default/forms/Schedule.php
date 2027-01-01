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
 * Schedule Form
 *
 * Defines Master-Detail form elements and validation rules for `main_schedule`
 * plus the serialized `slots_payload` JSON field.
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Schedule extends Zend_Form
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
        $this->setAttrib('name', 'schedule');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int) $request->getParam('id', 0);

        /* --------------------------------------------------------------
         * 2. Explicit Regex Validator Declarations (SSOT VI.4)
         * -------------------------------------------------------------- */
        $codeRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])[a-zA-Z0-9_\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Code must contain at least one letter and only letters, numbers, underscores, or hyphens.',
                ],
            ],
        ];

        $nameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,\/]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Name must contain letters and cannot start with a space.',
                ],
            ],
        ];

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

        $slots_payload = new Zend_Form_Element_Hidden('slots_payload');
        $slots_payload->setAttrib('id', 'slots_payload');

        /* --------------------------------------------------------------
         * 4. Select Elements
         * -------------------------------------------------------------- */
        $cycle_type = new Zend_Form_Element_Select('cycle_type');
        $cycle_type->setLabel('Cycle Type')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOptions([
                'WEEKLY'   => 'Weekly (7-Day Mon-Sun)',
                'ROTATING' => 'Rotating (Custom N-Day Crew Cycle)',
                'DAILY'    => 'Daily (Same Shift Every Day)',
                'MONTHLY'  => 'Monthly (Day 1-31 Pattern)',
                'FLEXIBLE' => 'Flexible Roster',
            ]);

        /* --------------------------------------------------------------
         * 5. Text Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $anchor_date = new Zend_Form_Element_Text('anchor_date');
        $anchor_date->setLabel('Cycle Anchor Date')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD', 'autocomplete' => 'off'])
            ->setValue(date('Y-01-05'))
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a cycle anchor date.'])
            ->addValidator($dateValidator[0], $dateValidator[1], $dateValidator[2]);

        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Schedule Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., STD_MON_FRI'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a schedule code.'])
            ->addValidator('StringLength', true, ['max' => 60, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Schedule code cannot exceed 60 characters.']])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $excludeCode = ($idVal > 0) ? "id != {$idVal} AND isactive != 5" : 'isactive != 5';
        $codeUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_schedule',
            'field'   => 'code',
            'exclude' => $excludeCode,
        ]);
        $codeUnique->setMessage('This schedule code already exists.');
        $code->addValidator($codeUnique);

        $cycle_length_days = new Zend_Form_Element_Text('cycle_length_days');
        $cycle_length_days->setLabel('Cycle Length (Days)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '2', 'placeholder' => '7'])
            ->setValue('7')
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter cycle length in days.'])
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Cycle length must be a whole number of days.']])
            ->addValidator('Between', true, ['min' => 1, 'max' => 90, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Cycle length must be between 1 and 90 days.']]);

        $effective_from = new Zend_Form_Element_Text('effective_from');
        $effective_from->setLabel('Effective From')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD', 'autocomplete' => 'off'])
            ->setValue(date('Y-01-01'))
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an effective start date.'])
            ->addValidator($dateValidator[0], $dateValidator[1], $dateValidator[2]);

        $effective_to = new Zend_Form_Element_Text('effective_to');
        $effective_to->setLabel('Effective To (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD', 'autocomplete' => 'off'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator($dateValidator[0], $dateValidator[1], $dateValidator[2]);

        $name = new Zend_Form_Element_Text('name');
        $name->setLabel('Schedule Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Standard Mon-Fri Office Schedule'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a schedule name.'])
            ->addValidator('StringLength', true, ['max' => 100, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Schedule name cannot exceed 100 characters.']])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $excludeName = ($idVal > 0) ? "id != {$idVal} AND isactive != 5" : 'isactive != 5';
        $nameUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_schedule',
            'field'   => 'name',
            'exclude' => $excludeName,
        ]);
        $nameUnique->setMessage('This schedule name already exists.');
        $name->addValidator($nameUnique);

        /* --------------------------------------------------------------
         * 6. Textarea Elements
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Description')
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
         * 8. Submit Element (SSOT VI.8; explicit AJAX submit in save.phtml per SSOT VII.10)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        /* --------------------------------------------------------------
         * 9. Build & Decorate (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $slots_payload,
            $cycle_type,
            $anchor_date,
            $code,
            $cycle_length_days,
            $effective_from,
            $effective_to,
            $name,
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
