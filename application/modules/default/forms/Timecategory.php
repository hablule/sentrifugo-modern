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
 * Timecategory Form
 *
 * Defines validation, regex rules, and Sentrifugo AJAX submit configuration for
 * `main_time_category`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Timecategory extends Zend_Form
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
        $this->setAttrib('name', 'timecategory');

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
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Name must contain letters, cannot start with a space, and may only use standard business characters.',
                ],
            ],
        ];

        $hexRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^#[0-9A-Fa-f]{6}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Color must be a valid 6-digit hex code (e.g., #26A69A).',
                ],
            ],
        ];

        /* --------------------------------------------------------------
         * 3. Hidden Elements (SSOT VI.6)
         * -------------------------------------------------------------- */
        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * 4. Text Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Category Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., REG, NIGHT, FLEX'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a category code.'])
            ->addValidator('StringLength', true, ['max' => 60, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Category code cannot exceed 60 characters.']])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $excludeCode = ($idVal > 0) ? "id != {$idVal} AND isactive != 5" : 'isactive != 5';
        $codeUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_time_category',
            'field'   => 'code',
            'exclude' => $excludeCode,
        ]);
        $codeUnique->setMessage('This time category code already exists.');
        $code->addValidator($codeUnique);

        $color_hex = new Zend_Form_Element_Text('color_hex');
        $color_hex->setLabel('Badge Color')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '7', 'placeholder' => '#26A69A'])
            ->setRequired(true)
            ->setValue('#26A69A')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a badge color.'])
            ->addValidator('StringLength', true, ['min' => 7, 'max' => 7, 'messages' => [Zend_Validate_StringLength::TOO_SHORT => 'Color must be 7 characters (#RRGGBB).', Zend_Validate_StringLength::TOO_LONG => 'Color must be 7 characters (#RRGGBB).']])
            ->addValidator($hexRegexValidator[0], $hexRegexValidator[1], $hexRegexValidator[2]);

        $name = new Zend_Form_Element_Text('name');
        $name->setLabel('Category Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Regular Day, Night Shift'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a category name.'])
            ->addValidator('StringLength', true, ['max' => 100, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Category name cannot exceed 100 characters.']])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $excludeName = ($idVal > 0) ? "id != {$idVal} AND isactive != 5" : 'isactive != 5';
        $nameUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_time_category',
            'field'   => 'name',
            'exclude' => $excludeName,
        ]);
        $nameUnique->setMessage('This time category name already exists.');
        $name->addValidator($nameUnique);

        /* --------------------------------------------------------------
         * 5. Textarea Elements
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', true, ['max' => 255, 'messages' => [Zend_Validate_StringLength::TOO_LONG => 'Description cannot exceed 255 characters.']]);

        /* --------------------------------------------------------------
         * 6. Checkbox Elements
         * -------------------------------------------------------------- */
        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * 7. Submit Element (SSOT VI.8 & VI.9)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $urlAction  = "'timecategory/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'timecategory\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * 8. Build & Decorate (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $code,
            $color_hex,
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
