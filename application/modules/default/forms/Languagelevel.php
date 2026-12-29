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
 * Language Level Form
 *
 * Defines validation and AJAX submission rules for `main_language_level`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Languagelevel extends Zend_Form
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
        $this->setAttrib('name', 'languagelevel');

        $request       = Zend_Controller_Front::getInstance()->getRequest();
        $idVal         = (int)$request->getParam('id', 0);
        $excludeClause = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';

        /* --------------------------------------------------------------
         * STANDARD REGEX VALIDATORS (SSOT VI.4)
         * -------------------------------------------------------------- */

        $codeRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])[a-zA-Z0-9_\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Code must contain at least one letter and only letters, numbers, underscores, or hyphens (no spaces).',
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

        /* --------------------------------------------------------------
         * TYPE: HIDDEN (Alphabetical)
         * -------------------------------------------------------------- */

        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * TYPE: SELECT (Alphabetical)
         * -------------------------------------------------------------- */

        $cefr_level = new Zend_Form_Element_Select('cefr_level');
        $cefr_level->setLabel('CEFR Tier')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a CEFR tier.'])
            ->addMultiOptions([
                ''       => 'Select CEFR Tier',
                'A1'     => 'A1 (Beginner)',
                'A2'     => 'A2 (Elementary)',
                'B1'     => 'B1 (Intermediate)',
                'B2'     => 'B2 (Upper Intermediate)',
                'C1'     => 'C1 (Advanced)',
                'C2'     => 'C2 (Mastery)',
                'NATIVE' => 'NATIVE (Native / Bilingual)',
            ]);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */

        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Level Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '20', 'placeholder' => 'e.g., CEFR_B2'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a level code.'])
            ->addValidator('StringLength', false, ['max' => 20])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $codeUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_language_level',
            'field'   => 'code',
            'exclude' => $excludeClause,
        ]);
        $codeUnique->setMessage('This level code already exists.');
        $code->addValidator($codeUnique);

        $name = new Zend_Form_Element_Text('name');
        $name->setLabel('Level Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., B2 - Upper Intermediate'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a level name.'])
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $nameUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_language_level',
            'field'   => 'name',
            'exclude' => $excludeClause,
        ]);
        $nameUnique->setMessage('This level name already exists.');
        $name->addValidator($nameUnique);

        $sort_order = new Zend_Form_Element_Text('sort_order');
        $sort_order->setLabel('Sort Order')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '3', 'placeholder' => 'e.g., 1'])
            ->setRequired(true)
            ->setValue('1')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a sort order.'])
            ->addValidator('Digits', true, ['messages' => 'Sort order must be a whole number.'])
            ->addValidator('Between', true, ['min' => 1, 'max' => 255, 'messages' => 'Sort order must be between 1 and 255.']);

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA (Alphabetical)
         * -------------------------------------------------------------- */

        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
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
         * TYPE: SUBMIT (SSOT VI.8 & VI.9)
         * -------------------------------------------------------------- */

        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $urlAction  = "'languagelevel/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'languagelevel\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */

        $this->addElements([
            $idElement,
            $cefr_level,
            $code,
            $name,
            $sort_order,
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
