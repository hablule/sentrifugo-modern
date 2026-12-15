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
 * Card Provider Form
 *
 * Defines validation, conditional bank linkage, and submission behavior
 * for main_card_provider. Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Cardprovider extends Zend_Form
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
        $this->setAttrib('name', 'cardprovider');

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
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,\/]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Provider name must contain at least one letter, cannot start with a space, and may only include standard characters.'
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
        $bank_id = new Zend_Form_Element_Select('bank_id');
        $bank_id->setLabel('Issuing Bank')
            ->setAttrib('class', 'formDataElement')
            ->setRegisterInArrayValidator(false)
            ->addMultiOption('', 'Select Bank');

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */
        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Provider Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., VISA or CHASE_CARD'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a provider code.'])
            ->addValidator('StringLength', false, ['max' => 60, 'messages' => ['stringLengthTooLong' => 'Provider code cannot exceed 60 characters.']])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $excludeCode = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';
        $codeUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_card_provider',
            'field'   => 'code',
            'exclude' => $excludeCode
        ]);
        $codeUnique->setMessage('This provider code already exists.');
        $code->addValidator($codeUnique);

        $name = new Zend_Form_Element_Text('name');
        $name->setLabel('Provider Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Visa Inc.'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a provider name.'])
            ->addValidator('StringLength', false, ['max' => 100, 'messages' => ['stringLengthTooLong' => 'Provider name cannot exceed 100 characters.']])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $excludeName = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';
        $nameUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_card_provider',
            'field'   => 'name',
            'exclude' => $excludeName
        ]);
        $nameUnique->setMessage('This provider name already exists.');
        $name->addValidator($nameUnique);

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
         * TYPE: CHECKBOX (Alphabetical)
         * -------------------------------------------------------------- */
        $is_bank = new Zend_Form_Element_Checkbox('is_bank');
        $is_bank->setLabel('Issued by a Bank?')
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

        $urlAction  = "'cardprovider/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'cardprovider\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $bank_id,
            $code,
            $name,
            $description,
            $is_bank,
            $isactive,
            $submit
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
