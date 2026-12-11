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
 * Document Form
 *
 * Defines validation, lookup selects, compliance flags, and submission behavior
 * for main_document. Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Document extends Zend_Form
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
        $this->setAttrib('name', 'document');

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
                    Zend_Validate_Regex::NOT_MATCH => 'Name must contain at least one letter, cannot start with a space, and may only include standard characters.'
                ]
            ]
        ];

        /* --------------------------------------------------------------
         * TYPE: HIDDEN
         * -------------------------------------------------------------- */
        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * TYPE: SELECT (Alphabetical)
         * -------------------------------------------------------------- */
        $document_category_id = new Zend_Form_Element_Select('document_category_id');
        $document_category_id->setLabel('Document Category')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Document Category')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a document category.']);

        $document_purpose_id = new Zend_Form_Element_Select('document_purpose_id');
        $document_purpose_id->setLabel('Document Purpose')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Document Purpose')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a document purpose.']);

        $document_status_id = new Zend_Form_Element_Select('document_status_id');
        $document_status_id->setLabel('Status Scheme')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Status Scheme')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a status scheme.']);

        $document_type_id = new Zend_Form_Element_Select('document_type_id');
        $document_type_id->setLabel('Document Type')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Document Type')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a document type.']);

        $issuing_authority_level = new Zend_Form_Element_Select('issuing_authority_level');
        $issuing_authority_level->setLabel('Issuing Authority Level')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOptions([
                'ANY'           => 'Any Authority Level',
                'NATIONAL'      => 'National / Federal',
                'STATE'         => 'State / Provincial',
                'MUNICIPAL'     => 'Municipal / Local',
                'INTERNATIONAL' => 'International / Supranational',
                'ORGANIZATION'  => 'Organization / Internal'
            ]);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */
        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('Document Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., DOC_PASSPORT'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToUpper')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a document code.'])
            ->addValidator('StringLength', false, ['max' => 60, 'messages' => ['stringLengthTooLong' => 'Document code cannot exceed 60 characters.']])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $excludeCode = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';
        $codeUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_document',
            'field'   => 'code',
            'exclude' => $excludeCode
        ]);
        $codeUnique->setMessage('This document code already exists.');
        $code->addValidator($codeUnique);

        $expiry_alert_days = new Zend_Form_Element_Text('expiry_alert_days');
        $expiry_alert_days->setLabel('Expiry Alert Lead Days')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '4', 'placeholder' => 'e.g., 90'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('Digits', true, ['messages' => [Zend_Validate_Digits::NOT_DIGITS => 'Lead days must be a whole number.']])
            ->addValidator('Between', true, ['min' => 0, 'max' => 3650, 'messages' => [Zend_Validate_Between::NOT_BETWEEN => 'Lead days must be between 0 and 3650.']]);

        $name = new Zend_Form_Element_Text('name');
        $name->setLabel('Document Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., International Passport'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a document name.'])
            ->addValidator('StringLength', false, ['max' => 100, 'messages' => ['stringLengthTooLong' => 'Document name cannot exceed 100 characters.']])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        $excludeName = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';
        $nameUnique  = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_document',
            'field'   => 'name',
            'exclude' => $excludeName
        ]);
        $nameUnique->setMessage('This document name already exists.');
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
        $has_expiry = new Zend_Form_Element_Checkbox('has_expiry');
        $has_expiry->setLabel('Has Expiry Date?')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        $is_mandatory = new Zend_Form_Element_Checkbox('is_mandatory');
        $is_mandatory->setLabel('Mandatory for Employees?')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $is_numbered = new Zend_Form_Element_Checkbox('is_numbered');
        $is_numbered->setLabel('Has Document / ID Number?')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        $is_photo_id = new Zend_Form_Element_Checkbox('is_photo_id');
        $is_photo_id->setLabel('Photo ID Document?')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $is_work_eligibility = new Zend_Form_Element_Checkbox('is_work_eligibility');
        $is_work_eligibility->setLabel('Work Eligibility Document?')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        $requires_provider = new Zend_Form_Element_Checkbox('requires_provider');
        $requires_provider->setLabel('Requires Issuing Provider?')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * TYPE: SUBMIT (SSOT VI.8 & VI.9)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $urlAction  = "'document/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'document\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $document_category_id,
            $document_purpose_id,
            $document_status_id,
            $document_type_id,
            $issuing_authority_level,
            $code,
            $expiry_alert_days,
            $name,
            $description,
            $has_expiry,
            $is_mandatory,
            $is_numbered,
            $is_photo_id,
            $is_work_eligibility,
            $isactive,
            $requires_provider,
            $submit
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
