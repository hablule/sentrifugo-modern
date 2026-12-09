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
 * Employee Certification Form
 *
 * Defines validation, filters, and attestation upload rules for employee
 * certification credentials, renewals, and validity tracking.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Empcertification extends Zend_Form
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
        $this->setAttrib('name', 'empcertification');
        $this->setAttrib('enctype', 'multipart/form-data');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        /* --------------------------------------------------------------
         * 2. Hidden Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $existing_attestation = new Zend_Form_Element_Hidden('existing_attestation');
        $existing_attestation->setAttrib('id', 'existing_attestation');

        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * 3. Select Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $certificate_id = new Zend_Form_Element_Select('certificate_id');
        $certificate_id->setLabel('Certificate')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a certificate.']);

        $credential_status = new Zend_Form_Element_Select('credential_status');
        $credential_status->setLabel('Credential Status')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select credential status.'])
            ->addMultiOptions([
                'Active'          => 'Active',
                'Pending Renewal' => 'Pending Renewal',
                'Expired'         => 'Expired',
                'Revoked'         => 'Revoked'
            ])
            ->setValue('Active');

        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        $provider_id = new Zend_Form_Element_Select('provider_id');
        $provider_id->setLabel('Issuing Provider (Optional)')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $renewed_from_id = new Zend_Form_Element_Select('renewed_from_id');
        $renewed_from_id->setLabel('Renewal Of Prior Credential (Optional)')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        /* --------------------------------------------------------------
         * 4. Text Elements (Alphabetical)
         * -------------------------------------------------------------- */

        // Credential Number Regex: Letters, numbers, spaces, dots, underscores, hyphens, slashes.
        $credentialRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[a-zA-Z0-9._\-\/ ]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Credential number may only contain letters, numbers, spaces, dots, underscores, hyphens, or slashes.'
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

        // URL Regex: Must be a valid HTTP/HTTPS URL with no spaces.
        $urlRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^https?:\/\/[^\s]+$/i',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Verification URL must be a valid http:// or https:// web address.'
                ]
            ]
        ];

        $credential_number = new Zend_Form_Element_Text('credential_number');
        $credential_number->setLabel('Credential / License Number')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., AWS-SAA-2024-904'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($credentialRegexValidator[0], $credentialRegexValidator[1], $credentialRegexValidator[2]);

        $expiry_date = new Zend_Form_Element_Text('expiry_date');
        $expiry_date->setLabel('Expiry Date (Optional)')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'Leave blank if non-expiring'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $issued_date = new Zend_Form_Element_Text('issued_date');
        $issued_date->setLabel('Issued Date')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the issued date.'])
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $verification_url = new Zend_Form_Element_Text('verification_url');
        $verification_url->setLabel('Verification URL (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '255', 'placeholder' => 'e.g., https://www.credly.com/badges/...'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255])
            ->addValidator($urlRegexValidator[0], $urlRegexValidator[1], $urlRegexValidator[2]);

        /* --------------------------------------------------------------
         * 5. File Element (SSOT VI.10 & VI.11)
         * -------------------------------------------------------------- */
        $attestation_file = new Zend_Form_Element_File('attestation_file');
        $attestation_file->setLabel('Certificate Attachment (Optional)')
            ->setRequired(false)
            ->addValidator('Size', false, ['max' => '2MB'])
            ->addValidator('Extension', false, 'pdf,jpg,jpeg,png,doc,docx');

        /* --------------------------------------------------------------
         * 6. Textarea Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $course_summary = new Zend_Form_Element_Textarea('course_summary');
        $course_summary->setLabel('Course / Credential Summary')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '2000'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 2000]);

        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Notes / Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        /* --------------------------------------------------------------
         * 7. Checkbox Elements
         * -------------------------------------------------------------- */
        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * 8. Submit Elements (SSOT VI.8 & VII.10)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        /* --------------------------------------------------------------
         * Build Form & Apply Decorators (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $existing_attestation,
            $idElement,
            $certificate_id,
            $credential_status,
            $employee_id,
            $provider_id,
            $renewed_from_id,
            $credential_number,
            $expiry_date,
            $issued_date,
            $verification_url,
            $attestation_file,
            $course_summary,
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
