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
 * Employee Document Form
 *
 * Defines validation, dynamic document status controls, and secure file upload rules
 * for main_emp_document. Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Empdocument extends Zend_Form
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
        $this->setAttrib('name', 'empdocument');
        $this->setAttrib('enctype', 'multipart/form-data');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        // SSOT VI.4: Explicit regex validator definitions
        $titleRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z0-9])([^ ][a-zA-Z0-9 \-_()&.,\/]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Title cannot start with a space and may only include standard characters.'
                ]
            ]
        ];

        $docNumberRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[a-zA-Z0-9\-\/ ]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Document number may only contain letters, numbers, spaces, hyphens, and slashes.'
                ]
            ]
        ];

        $dateRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^\d{4}-\d{2}-\d{2}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Date must be in YYYY-MM-DD format.'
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
        $document_id = new Zend_Form_Element_Select('document_id');
        $document_id->setLabel('Document')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Document')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a document.']);

        $document_provider_id = new Zend_Form_Element_Select('document_provider_id');
        $document_provider_id->setLabel('Issuing Provider')
            ->setAttrib('class', 'formDataElement')
            ->setRegisterInArrayValidator(false)
            ->addMultiOption('', 'Select Issuing Provider');

        $document_status_list_id = new Zend_Form_Element_Select('document_status_list_id');
        $document_status_list_id->setLabel('Document Status')
            ->setAttrib('class', 'formDataElement')
            ->setRegisterInArrayValidator(false)
            ->addMultiOption('', 'Select Status');

        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Employee')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        $renewed_from_id = new Zend_Form_Element_Select('renewed_from_id');
        $renewed_from_id->setLabel('Renewed From (Prior Document)')
            ->setAttrib('class', 'formDataElement')
            ->setRegisterInArrayValidator(false)
            ->addMultiOption('', 'None (New Issuance)');

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */
        $document_number = new Zend_Form_Element_Text('document_number');
        $document_number->setLabel('Document / ID Number')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., US-P-99812044'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 100, 'messages' => ['stringLengthTooLong' => 'Document number cannot exceed 100 characters.']])
            ->addValidator($docNumberRegexValidator[0], $docNumberRegexValidator[1], $docNumberRegexValidator[2]);

        $document_title = new Zend_Form_Element_Text('document_title');
        $document_title->setLabel('Document Title / Label')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Signed Employment Contract 2026'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 100, 'messages' => ['stringLengthTooLong' => 'Document title cannot exceed 100 characters.']])
            ->addValidator($titleRegexValidator[0], $titleRegexValidator[1], $titleRegexValidator[2]);

        $expiry_date = new Zend_Form_Element_Text('expiry_date');
        $expiry_date->setLabel('Expiry Date')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $issued_date = new Zend_Form_Element_Text('issued_date');
        $issued_date->setLabel('Issued / Effective Date')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the issued date.'])
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $status_text = new Zend_Form_Element_Text('status_text');
        $status_text->setLabel('Status (Custom)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., Verified - Permanent'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 60, 'messages' => ['stringLengthTooLong' => 'Status text cannot exceed 60 characters.']]);

        $verification_url = new Zend_Form_Element_Text('verification_url');
        $verification_url->setLabel('Verification URL')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '255', 'placeholder' => 'https://verify.example.gov/...'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255, 'messages' => ['stringLengthTooLong' => 'Verification URL cannot exceed 255 characters.']])
            ->addValidator('Callback', true, [
                'callback' => function ($value) {
                    return $value === '' || filter_var($value, FILTER_VALIDATE_URL) !== false;
                },
                'messages' => [Zend_Validate_Callback::INVALID_VALUE => 'Please enter a valid URL.']
            ]);

        /* --------------------------------------------------------------
         * TYPE: FILE (SSOT VI.7, VI.10, VI.11)
         * -------------------------------------------------------------- */
        $attestation_file = new Zend_Form_Element_File('attestation_file');
        $attestation_file->setLabel('Document Scan / Attachment')
            ->setRequired(false)
            ->setAttrib('class', 'formDataElement')
            ->setAttrib('accept', '.pdf,.jpg,.jpeg,.png,.doc,.docx')
            ->addValidator('Size', false, ['min' => '1B', 'max' => '5MB', 'messages' => [
                Zend_Validate_File_Size::TOO_BIG   => 'Attachment must not exceed 5 MB.',
                Zend_Validate_File_Size::TOO_SMALL => 'Attachment file cannot be empty.'
            ]])
            ->addValidator('Extension', false, [
                'extension' => 'pdf,jpg,jpeg,png,doc,docx',
                'messages'  => [
                    Zend_Validate_File_Extension::FALSE_EXTENSION => 'Only PDF, JPG, JPEG, PNG, DOC, and DOCX files are allowed.'
                ]
            ]);

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Notes / Description')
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
         * TYPE: SUBMIT (SSOT VI.8)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $document_id,
            $document_provider_id,
            $document_status_list_id,
            $employee_id,
            $renewed_from_id,
            $document_number,
            $document_title,
            $expiry_date,
            $issued_date,
            $status_text,
            $verification_url,
            $attestation_file,
            $description,
            $isactive,
            $submit
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            if ($element instanceof Zend_Form_Element_File) {
                $element->setDecorators(['File']);
            } else {
                $element->setDecorators(['ViewHelper']);
            }
        }
    }
}
