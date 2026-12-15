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
 * Bank Form
 *
 * Defines validation, ISO 9362 SWIFT/BIC checks, and submission behavior
 * for main_bank. Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Bank extends Zend_Form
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
        $this->setAttrib('name', 'bank');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        // SSOT VI.4: Explicit regex validator definitions
        $codeRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])[a-zA-Z0-9_\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Code must contain at least one letter and only letters, numbers, underscores, or hyphens.'
                ]
            ]
        ];

        $nameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Bank name must contain at least one letter, cannot start with a space, and may only include standard characters.'
                ]
            ]
        ];

        $swiftRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[A-Z]{4}[A-Z]{2}[A-Z0-9]{2}([A-Z0-9]{3})?$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'SWIFT/BIC must follow ISO 9362 format (8 or 11 alphanumeric characters, e.g., CHASUS33).'
                ]
            ]
        ];

        $routingRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[A-Za-z0-9\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Routing number may only contain letters, numbers, and hyphens.'
                ]
            ]
        ];

        /* --------------------------------------------------------------
         * TYPE: HIDDEN
         * -------------------------------------------------------------- */
        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * TYPE: SELECT
         * -------------------------------------------------------------- */
        $country_id = new Zend_Form_Element_Select('country_id');
        $country_id->setLabel('Country')
            ->setAttrib('class', 'formDataElement')
            ->setRegisterInArrayValidator(false)
            ->addMultiOption('', 'Select Country');

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */
        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Bank Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., JPM_US'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a bank code.'])
            ->addValidator('StringLength', false, ['max' => 60, 'messages' => ['stringLengthTooLong' => 'Bank code cannot exceed 60 characters.']])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $excludeCode = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';
        $codeUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_bank',
            'field'   => 'code',
            'exclude' => $excludeCode
        ]);
        $codeUnique->setMessage('This bank code already exists.');
        $code->addValidator($codeUnique);

        $name = new Zend_Form_Element_Text('name');
        $name->setLabel('Bank Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., JPMorgan Chase Bank'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a bank name.'])
            ->addValidator('StringLength', false, ['max' => 100, 'messages' => ['stringLengthTooLong' => 'Bank name cannot exceed 100 characters.']])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $excludeName = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';
        $nameUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_bank',
            'field'   => 'name',
            'exclude' => $excludeName
        ]);
        $nameUnique->setMessage('This bank name already exists.');
        $name->addValidator($nameUnique);

        $routing_number = new Zend_Form_Element_Text('routing_number');
        $routing_number->setLabel('Routing / Clearing Number')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '30', 'placeholder' => 'e.g., 021000021'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 30, 'messages' => ['stringLengthTooLong' => 'Routing number cannot exceed 30 characters.']])
            ->addValidator($routingRegexValidator[0], $routingRegexValidator[1], $routingRegexValidator[2]);

        $swift_code = new Zend_Form_Element_Text('swift_code');
        $swift_code->setLabel('SWIFT / BIC Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '11', 'placeholder' => 'e.g., CHASUS33'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('StringLength', false, ['max' => 11, 'messages' => ['stringLengthTooLong' => 'SWIFT/BIC cannot exceed 11 characters.']])
            ->addValidator($swiftRegexValidator[0], $swiftRegexValidator[1], $swiftRegexValidator[2]);

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255, 'messages' => ['stringLengthTooLong' => 'Description cannot exceed 255 characters.']]);

        /* --------------------------------------------------------------
         * TYPE: CHECKBOX
         * -------------------------------------------------------------- */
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

        $urlAction  = "'bank/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'bank\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $country_id,
            $code,
            $name,
            $routing_number,
            $swift_code,
            $description,
            $isactive,
            $submit
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
