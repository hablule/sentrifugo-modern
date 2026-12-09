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
 * Catalog Request Resolution Form
 *
 * Defines HR governance controls for Approving (promoting into target lookup),
 * Mapping to an existing canonical record, or Rejecting a Catalog Request.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Catalogrequestresolve extends Zend_Form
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
        $this->setAttrib('name', 'catalogrequestresolve');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        /* --------------------------------------------------------------
         * 2. Hidden Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        $target_entity = new Zend_Form_Element_Hidden('target_entity');
        $target_entity->setAttrib('id', 'target_entity');

        /* --------------------------------------------------------------
         * 3. Select Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $certificate_category_id = new Zend_Form_Element_Select('certificate_category_id');
        $certificate_category_id->setLabel('Certificate Category')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $existing_record_id = new Zend_Form_Element_Select('existing_record_id');
        $existing_record_id->setLabel('Existing Canonical Record')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $is_summary = new Zend_Form_Element_Select('is_summary');
        $is_summary->setLabel('Skill Node Type')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false)
            ->addMultiOptions([
                '0' => 'Leaf Skill (Assignable)',
                '1' => 'Summary Group (Folder Node)'
            ])
            ->setValue('0');

        $measurement_id = new Zend_Form_Element_Select('measurement_id');
        $measurement_id->setLabel('Measurement Scale')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $parent_id = new Zend_Form_Element_Select('parent_id');
        $parent_id->setLabel('Parent Skill Group')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $provider_category_id = new Zend_Form_Element_Select('provider_category_id');
        $provider_category_id->setLabel('Provider Category')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $provider_id = new Zend_Form_Element_Select('provider_id');
        $provider_id->setLabel('Certificate Provider (Optional)')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $resolution_action = new Zend_Form_Element_Select('resolution_action');
        $resolution_action->setLabel('Resolution Decision')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a resolution decision.'])
            ->addMultiOptions([
                'Approve' => 'Approve & Create New',
                'Map'     => 'Map to Existing',
                'Reject'  => 'Reject Request'
            ]);

        $skill_category_id = new Zend_Form_Element_Select('skill_category_id');
        $skill_category_id->setLabel('Skill Category')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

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

        // Exam Code Regex: Allows letters, numbers, dots, underscores, hyphens, and slashes.
        $examCodeRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[a-zA-Z0-9._\-\/]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Exam code may only contain letters, numbers, dots, underscores, hyphens, or slashes.'
                ]
            ]
        ];

        // ISCED / ISCED-F Regex: Letters, numbers, dots, and hyphens.
        $iscedRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[a-zA-Z0-9.\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'ISCED code may only contain letters, numbers, dots, and hyphens.'
                ]
            ]
        ];

        // ROR ID Regex: Alphanumeric characters only.
        $rorRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[a-zA-Z0-9]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'ROR ID must contain only alphanumeric characters.'
                ]
            ]
        ];

        // Taxonomy Code Regex: ESCO, O*NET, or SFIA identifiers.
        $taxonomyRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[a-zA-Z0-9._\-:\/]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Taxonomy code may only contain letters, numbers, dots, underscores, hyphens, colons, or slashes.'
                ]
            ]
        ];

        $canonical_name = new Zend_Form_Element_Text('canonical_name');
        $canonical_name->setLabel('Canonical Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'Verified official name'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Assigned Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., TUD_NLD'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $exam_code = new Zend_Form_Element_Text('exam_code');
        $exam_code->setLabel('Exam / Credential Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., CKA'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($examCodeRegexValidator[0], $examCodeRegexValidator[1], $examCodeRegexValidator[2]);

        $isced = new Zend_Form_Element_Text('isced');
        $isced->setLabel('ISCED Code (UNESCO 2011)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'e.g., 06'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($iscedRegexValidator[0], $iscedRegexValidator[1], $iscedRegexValidator[2]);

        $isced_f = new Zend_Form_Element_Text('isced_f');
        $isced_f->setLabel('ISCED-F Code (UNESCO 2013)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'e.g., 0613'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($iscedRegexValidator[0], $iscedRegexValidator[1], $iscedRegexValidator[2]);

        $ror_id = new Zend_Form_Element_Text('ror_id');
        $ror_id->setLabel('ROR ID (Global Registry)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '30', 'placeholder' => 'e.g., 02e2c7k09'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToLower')
            ->addValidator('StringLength', false, ['max' => 30])
            ->addValidator($rorRegexValidator[0], $rorRegexValidator[1], $rorRegexValidator[2]);

        $sort_order = new Zend_Form_Element_Text('sort_order');
        $sort_order->setLabel('Display Order')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '5', 'placeholder' => '1'])
            ->setRequired(false)
            ->setValue('1')
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Display order must be a positive integer.']])
            ->addValidator('GreaterThan', true, ['min' => 0, 'messages' => [Zend_Validate_GreaterThan::NOT_GREATER => 'Display order must be at least 1.']]);

        $taxonomy_code = new Zend_Form_Element_Text('taxonomy_code');
        $taxonomy_code->setLabel('Taxonomy Code (ESCO / SFIA / O*NET)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., SFIA-PROG'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($taxonomyRegexValidator[0], $taxonomyRegexValidator[1], $taxonomyRegexValidator[2]);

        /* --------------------------------------------------------------
         * 5. Textarea Elements
         * -------------------------------------------------------------- */
        $reviewer_notes = new Zend_Form_Element_Textarea('reviewer_notes');
        $reviewer_notes->setLabel('Reviewer Notes')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        /* --------------------------------------------------------------
         * 6. Submit Elements (SSOT VI.8)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Submit Resolution')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        /* --------------------------------------------------------------
         * Build Form & Apply Decorators (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $target_entity,
            $certificate_category_id,
            $existing_record_id,
            $is_summary,
            $measurement_id,
            $parent_id,
            $provider_category_id,
            $provider_id,
            $resolution_action,
            $skill_category_id,
            $canonical_name,
            $code,
            $exam_code,
            $isced,
            $isced_f,
            $ror_id,
            $sort_order,
            $taxonomy_code,
            $reviewer_notes,
            $submit
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
