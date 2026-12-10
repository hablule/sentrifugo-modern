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
 * Military Rank Form
 *
 * Defines validation, filters, and AJAX submission for Military Ranks.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Militaryrank extends Zend_Form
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
        $this->setAttrib('name', 'militaryrank');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        /* --------------------------------------------------------------
         * 2. Hidden Elements (SSOT VI.6)
         * -------------------------------------------------------------- */
        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * 3. Select Elements
         * -------------------------------------------------------------- */
        $military_branch_id = new Zend_Form_Element_Select('military_branch_id');
        $military_branch_id->setLabel('Military Branch')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a military branch.']);

        /* --------------------------------------------------------------
         * 4. Text Elements (Alphabetical)
         * -------------------------------------------------------------- */

        // Code Regex: Requires at least one letter; allows letters, numbers, underscores (_), and hyphens (-). No spaces.
        $codeRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])[a-zA-Z0-9_\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Code must contain letters and may only use numbers, underscores (_), or hyphens (-).'
                ]
            ]
        ];

        // Date Regex: Strictly YYYY-MM-DD format.
        $dateRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^\d{4}-\d{2}-\d{2}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Date must follow YYYY-MM-DD format.'
                ]
            ]
        ];

        // Name Regex: Requires at least one letter; cannot start with a space; allows letters, numbers, spaces, and standard punctuation (- _ ( ) & . ,).
        $nameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Name must contain letters, cannot start with a space, and may only use standard punctuation (- _ ( ) & . ,).'
                ]
            ]
        ];

        // Standard Code Regex: Letters, numbers, hyphens, dots.
        $standardCodeRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[a-zA-Z0-9.\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Standard code may only contain letters, numbers, dots, and hyphens (e.g., OF-3, E-5).'
                ]
            ]
        ];

        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Rank Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., CPT or SGT'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a rank code.'])
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $codification_scheme = new Zend_Form_Element_Text('codification_scheme');
        $codification_scheme->setLabel('Codification Scheme (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '40', 'placeholder' => 'e.g., NATO STANAG 2116'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 40]);

        $effective_from = new Zend_Form_Element_Text('effective_from');
        $effective_from->setLabel('Effective From (Optional)')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $effective_to = new Zend_Form_Element_Text('effective_to');
        $effective_to->setLabel('Retired Date (Optional)')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'Leave blank if active'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $name = new Zend_Form_Element_Text('name');
        $name->setLabel('Rank Title / Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Captain'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the rank title.'])
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $standard_code = new Zend_Form_Element_Text('standard_code');
        $standard_code->setLabel('Standard Code (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '20', 'placeholder' => 'e.g., OF-3 or E-5'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('StringLength', false, ['max' => 20])
            ->addValidator($standardCodeRegexValidator[0], $standardCodeRegexValidator[1], $standardCodeRegexValidator[2]);

        /* --------------------------------------------------------------
         * 5. Textarea Elements
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        /* --------------------------------------------------------------
         * 6. Checkbox Elements
         * -------------------------------------------------------------- */
        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * 7. Submit Elements (SSOT VI.8 & VI.9)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $urlAction  = "'militaryrank/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'militaryrank\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * Build Form & Apply Decorators (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $military_branch_id,
            $code,
            $codification_scheme,
            $effective_from,
            $effective_to,
            $name,
            $standard_code,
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
