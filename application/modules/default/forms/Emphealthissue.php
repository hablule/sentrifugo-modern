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
 * Employee Health Issue Form
 *
 * Defines validation, filters, and medical documentation upload rules for
 * employee health issues and clinical severities.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Emphealthissue extends Zend_Form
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
        $this->setAttrib('name', 'emphealthissue');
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
        $condition_status = new Zend_Form_Element_Select('condition_status');
        $condition_status->setLabel('Condition Status')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select condition status.'])
            ->addMultiOptions([
                'Active'       => 'Active',
                'Managed'      => 'Managed',
                'In Remission' => 'In Remission',
                'Resolved'     => 'Resolved'
            ])
            ->setValue('Active');

        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        $health_issue_id = new Zend_Form_Element_Select('health_issue_id');
        $health_issue_id->setLabel('Health Issue')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a health issue.']);

        $severity_level_id = new Zend_Form_Element_Select('severity_level_id');
        $severity_level_id->setLabel('Severity Level')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        /* --------------------------------------------------------------
         * 4. Text Elements (Alphabetical)
         * -------------------------------------------------------------- */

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

        // Clinical Attention Regex: Standard readable text without leading space.
        $attentionRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z0-9])([^ ][a-zA-Z0-9 \-_()&.,:\/]+)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Entry cannot start with a space and may only contain standard punctuation.'
                ]
            ]
        ];

        // Severity Value Regex: Allows numeric scores or scales (e.g., 6 / 10, Mild-Moderate).
        $severityValueRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[a-zA-Z0-9 .+\-%\/]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Severity value may only contain letters, numbers, spaces, and standard symbols (. + - % /).'
                ]
            ]
        ];

        $clinical_attention = new Zend_Form_Element_Text('clinical_attention');
        $clinical_attention->setLabel('Workplace Care / Attention Note (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Keep rescue inhaler accessible'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($attentionRegexValidator[0], $attentionRegexValidator[1], $attentionRegexValidator[2]);

        $diagnosed_on = new Zend_Form_Element_Text('diagnosed_on');
        $diagnosed_on->setLabel('Diagnosed On (Optional)')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $resolved_on = new Zend_Form_Element_Text('resolved_on');
        $resolved_on->setLabel('Resolved On (Optional)')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $severity_value = new Zend_Form_Element_Text('severity_value');
        $severity_value->setLabel('Severity Value')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., 6 / 10'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($severityValueRegexValidator[0], $severityValueRegexValidator[1], $severityValueRegexValidator[2]);

        /* --------------------------------------------------------------
         * 5. File Element (SSOT VI.10 & VI.11 - No Count validator for PHP 8.3)
         * -------------------------------------------------------------- */
        $attestation_file = new Zend_Form_Element_File('attestation_file');
        $attestation_file->setLabel('Medical Documentation (Optional)')
            ->setRequired(false)
            ->addValidator('Size', false, ['max' => '2MB'])
            ->addValidator('Extension', false, 'pdf,jpg,jpeg,png,doc,docx');

        /* --------------------------------------------------------------
         * 6. Textarea Elements
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Clinical Notes / Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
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
            $condition_status,
            $employee_id,
            $health_issue_id,
            $severity_level_id,
            $clinical_attention,
            $diagnosed_on,
            $resolved_on,
            $severity_value,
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
