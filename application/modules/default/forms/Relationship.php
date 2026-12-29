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
 * Relationship Form
 *
 * Defines validation and AJAX submission rules for `main_relationship`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Relationship extends Zend_Form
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
        $this->setAttrib('name', 'relationship');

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
                    Zend_Validate_Regex::NOT_MATCH => 'Relationship name must contain letters and cannot start with a space.',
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

        $relationtype = new Zend_Form_Element_Select('relationtype');
        $relationtype->setLabel('Relationship Category')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a relationship category.'])
            ->addMultiOptions([
                ''         => 'Select Category',
                'SPOUSE'   => 'Spouse',
                'CHILD'    => 'Child',
                'PARENT'   => 'Parent',
                'PARTNER'  => 'Partner',
                'EXTENDED' => 'Extended Family',
                'INLAW'    => 'In-Law',
                'ADOPTION' => 'Adoption',
                'OTHER'    => 'Other',
            ]);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */

        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Relationship Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., SPOUSE, MOTHER, FRIEND'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a relationship code.'])
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $codeUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_relationship',
            'field'   => 'code',
            'exclude' => $excludeClause,
        ]);
        $codeUnique->setMessage('This relationship code already exists.');
        $code->addValidator($codeUnique);

        $name = new Zend_Form_Element_Text('name');
        $name->setLabel('Relationship Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Spouse, Mother, Domestic Partner'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a relationship name.'])
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $nameUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_relationship',
            'field'   => 'name',
            'exclude' => $excludeClause,
        ]);
        $nameUnique->setMessage('This relationship name already exists.');
        $name->addValidator($nameUnique);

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

        $urlAction  = "'relationship/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'relationship\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */

        $this->addElements([
            $idElement,
            $relationtype,
            $code,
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
