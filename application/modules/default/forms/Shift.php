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
 * Shift Form
 *
 * Defines validation, time-format rules, and AJAX submit configuration for
 * `main_shift`.
 * Complies with SSOT v7.1.1.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Shift extends Zend_Form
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
        $this->setAttrib('name', 'shift');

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
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,:]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Name must contain letters and cannot start with a space.',
                ],
            ],
        ];

        $timeRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Please enter a valid 24-hour time (HH:MM).',
                ],
            ],
        ];

        /* --------------------------------------------------------------
         * 3. Hidden Elements
         * -------------------------------------------------------------- */
        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * 4. Select Elements
         * -------------------------------------------------------------- */
        $time_category_id = new Zend_Form_Element_Select('time_category_id');
        $time_category_id->setLabel('Time Category')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a time category.']);

        /* --------------------------------------------------------------
         * 5. Text Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $break_minutes = new Zend_Form_Element_Text('break_minutes');
        $break_minutes->setLabel('Break Duration (Mins)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '4', 'placeholder' => '30'])
            ->setValue('0')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Must be a whole number of minutes.']])
            ->addValidator('Between', true, ['min' => 0, 'max' => 480, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Break must be between 0 and 480 minutes.']]);

        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Shift Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., DAY_STD, NIGHT_8H'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a shift code.'])
            ->addValidator('StringLength', true, ['max' => 60, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Shift code cannot exceed 60 characters.']])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $excludeCode = ($idVal > 0) ? "id != {$idVal} AND isactive != 5" : 'isactive != 5';
        $codeUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_shift',
            'field'   => 'code',
            'exclude' => $excludeCode,
        ]);
        $codeUnique->setMessage('This shift code already exists.');
        $code->addValidator($codeUnique);

        $core_end_time = new Zend_Form_Element_Text('core_end_time');
        $core_end_time->setLabel('Core Hours End')
            ->setAttribs(['class' => 'formDataElement', 'type' => 'time', 'maxlength' => '8'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator($timeRegexValidator[0], $timeRegexValidator[1], $timeRegexValidator[2]);

        $core_start_time = new Zend_Form_Element_Text('core_start_time');
        $core_start_time->setLabel('Core Hours Start')
            ->setAttribs(['class' => 'formDataElement', 'type' => 'time', 'maxlength' => '8'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator($timeRegexValidator[0], $timeRegexValidator[1], $timeRegexValidator[2]);

        $early_in_limit_minutes = new Zend_Form_Element_Text('early_in_limit_minutes');
        $early_in_limit_minutes->setLabel('Early-In Limit (Mins)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '4', 'placeholder' => '30'])
            ->setValue('0')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Must be a whole number of minutes.']])
            ->addValidator('Between', true, ['min' => 0, 'max' => 240, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Value must be between 0 and 240 minutes.']]);

        $end_time = new Zend_Form_Element_Text('end_time');
        $end_time->setLabel('End Time')
            ->setAttribs(['class' => 'formDataElement', 'type' => 'time', 'maxlength' => '8'])
            ->setValue('17:30')
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter shift end time.'])
            ->addValidator($timeRegexValidator[0], $timeRegexValidator[1], $timeRegexValidator[2]);

        $expected_work_minutes = new Zend_Form_Element_Text('expected_work_minutes');
        $expected_work_minutes->setLabel('Expected Work (Mins)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '4', 'placeholder' => '480'])
            ->setValue('480')
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter expected work minutes.'])
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Must be a whole number of minutes.']])
            ->addValidator('Between', true, ['min' => 15, 'max' => 1440, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Expected work must be between 15 and 1440 minutes.']]);

        $grace_in_minutes = new Zend_Form_Element_Text('grace_in_minutes');
        $grace_in_minutes->setLabel('Grace-In Tolerance (Mins)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '4', 'placeholder' => '15'])
            ->setValue('0')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Must be a whole number of minutes.']])
            ->addValidator('Between', true, ['min' => 0, 'max' => 240, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Grace-in must be between 0 and 240 minutes.']]);

        $grace_out_minutes = new Zend_Form_Element_Text('grace_out_minutes');
        $grace_out_minutes->setLabel('Grace-Out Tolerance (Mins)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '4', 'placeholder' => '10'])
            ->setValue('0')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Must be a whole number of minutes.']])
            ->addValidator('Between', true, ['min' => 0, 'max' => 240, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Grace-out must be between 0 and 240 minutes.']]);

        $late_out_limit_minutes = new Zend_Form_Element_Text('late_out_limit_minutes');
        $late_out_limit_minutes->setLabel('Late-Out Limit (Mins)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '4', 'placeholder' => '30'])
            ->setValue('0')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Must be a whole number of minutes.']])
            ->addValidator('Between', true, ['min' => 0, 'max' => 240, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Value must be between 0 and 240 minutes.']]);

        $minimum_work_minutes = new Zend_Form_Element_Text('minimum_work_minutes');
        $minimum_work_minutes->setLabel('Minimum Work (Mins)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '4', 'placeholder' => '240'])
            ->setValue('0')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Must be a whole number of minutes.']])
            ->addValidator('Between', true, ['min' => 0, 'max' => 1440, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Minimum work must be between 0 and 1440 minutes.']]);

        $name = new Zend_Form_Element_Text('name');
        $name->setLabel('Shift Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Standard Day Shift (09:00-17:30)'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a shift name.'])
            ->addValidator('StringLength', true, ['max' => 100, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Shift name cannot exceed 100 characters.']])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $excludeName = ($idVal > 0) ? "id != {$idVal} AND isactive != 5" : 'isactive != 5';
        $nameUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_shift',
            'field'   => 'name',
            'exclude' => $excludeName,
        ]);
        $nameUnique->setMessage('This shift name already exists.');
        $name->addValidator($nameUnique);

        $start_time = new Zend_Form_Element_Text('start_time');
        $start_time->setLabel('Start Time')
            ->setAttribs(['class' => 'formDataElement', 'type' => 'time', 'maxlength' => '8'])
            ->setValue('09:00')
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter shift start time.'])
            ->addValidator($timeRegexValidator[0], $timeRegexValidator[1], $timeRegexValidator[2]);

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
         * 7. Checkbox Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $allow_auto_checkin = new Zend_Form_Element_Checkbox('allow_auto_checkin');
        $allow_auto_checkin->setLabel('Auto Check-In')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $allow_auto_checkout = new Zend_Form_Element_Checkbox('allow_auto_checkout');
        $allow_auto_checkout->setLabel('Auto Check-Out')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $is_flexible = new Zend_Form_Element_Checkbox('is_flexible');
        $is_flexible->setLabel('Flexible Shift')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $is_overnight = new Zend_Form_Element_Checkbox('is_overnight');
        $is_overnight->setLabel('Overnight (Cross-Midnight)')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $is_paid_break = new Zend_Form_Element_Checkbox('is_paid_break');
        $is_paid_break->setLabel('Paid Break')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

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

        $urlAction  = "'shift/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'shift\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * 9. Build & Decorate (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $time_category_id,
            $break_minutes,
            $code,
            $core_end_time,
            $core_start_time,
            $early_in_limit_minutes,
            $end_time,
            $expected_work_minutes,
            $grace_in_minutes,
            $grace_out_minutes,
            $late_out_limit_minutes,
            $minimum_work_minutes,
            $name,
            $start_time,
            $description,
            $allow_auto_checkin,
            $allow_auto_checkout,
            $is_flexible,
            $is_overnight,
            $is_paid_break,
            $isactive,
            $submit,
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
