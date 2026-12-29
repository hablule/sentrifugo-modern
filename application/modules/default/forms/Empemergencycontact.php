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
 * Employee Emergency Contact Form
 *
 * Defines validation and field mappings for `main_emp_emergency_contact`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Empemergencycontact extends Zend_Form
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
        $this->setAttrib('name', 'empemergencycontact');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        $nameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,\']*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Contact name must contain letters and cannot start with a space.',
                ],
            ],
        ];

        $phoneRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[0-9+\-\(\) ]{5,30}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Please enter a valid phone number (digits, +, -, spaces, parentheses).',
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

        /* --------------------------------------------------------------
         * TYPE: HIDDEN (Alphabetical)
         * -------------------------------------------------------------- */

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

        $relationship_id = new Zend_Form_Element_Select('relationship_id');
        $relationship_id->setLabel('Relationship')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a relationship.']);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */

        $address = new Zend_Form_Element_Text('address');
        $address->setLabel('Address (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '255', 'placeholder' => 'Street, City, Postal Code'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        $contact_name = new Zend_Form_Element_Text('contact_name');
        $contact_name->setLabel('Contact Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Jane Doe'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter contact name.'])
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $email = new Zend_Form_Element_Text('email');
        $email->setLabel('Email (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., jane.doe@example.com'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToLower')
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($emailRegexValidator[0], $emailRegexValidator[1], $emailRegexValidator[2]);

        $primary_phone = new Zend_Form_Element_Text('primary_phone');
        $primary_phone->setLabel('Primary Phone')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '50', 'placeholder' => 'e.g., +1-555-234-5678'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter primary phone number.'])
            ->addValidator('StringLength', false, ['max' => 50])
            ->addValidator($phoneRegexValidator[0], $phoneRegexValidator[1], $phoneRegexValidator[2]);

        $priority_order = new Zend_Form_Element_Text('priority_order');
        $priority_order->setLabel('Call Priority Order')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '2', 'placeholder' => '1'])
            ->setRequired(true)
            ->setValue('1')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter priority order.'])
            ->addValidator('Digits', true, ['messages' => 'Priority order must be a whole number.'])
            ->addValidator('Between', true, ['min' => 1, 'max' => 99, 'messages' => 'Priority order must be between 1 and 99.']);

        $secondary_phone = new Zend_Form_Element_Text('secondary_phone');
        $secondary_phone->setLabel('Secondary Phone (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '50', 'placeholder' => 'e.g., +1-555-987-6543'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 50])
            ->addValidator($phoneRegexValidator[0], $phoneRegexValidator[1], $phoneRegexValidator[2]);

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA (Alphabetical)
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

        $is_primary = new Zend_Form_Element_Checkbox('is_primary');
        $is_primary->setLabel('Primary Emergency Contact')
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

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */

        $this->addElements([
            $idElement,
            $employee_id,
            $relationship_id,
            $address,
            $contact_name,
            $email,
            $primary_phone,
            $priority_order,
            $secondary_phone,
            $description,
            $is_primary,
            $isactive,
            $submit,
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
