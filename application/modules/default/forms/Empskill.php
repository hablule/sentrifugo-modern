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
 * Employee Skill Form
 *
 * Defines validation, filters, and attestation upload rules for effective-dated
 * employee skill proficiency and competency records.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Empskill extends Zend_Form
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
        $this->setAttrib('name', 'empskill');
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
        $competency_level_id = new Zend_Form_Element_Select('competency_level_id');
        $competency_level_id->setLabel('Competency Level (Optional)')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        $measurement_index_id = new Zend_Form_Element_Select('measurement_index_id');
        $measurement_index_id->setLabel('Measurement Proficiency')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $save_mode = new Zend_Form_Element_Select('save_mode');
        $save_mode->setLabel('Update Mode')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false)
            ->addMultiOptions([
                'correction'  => 'Correct Current Record (In-Place Update)',
                'progression' => 'Log Proficiency Progression (Close Current & Add New Slice)'
            ])
            ->setValue('correction');

        $skill_id = new Zend_Form_Element_Select('skill_id');
        $skill_id->setLabel('Skill')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a leaf skill.']);

        $skill_source_id = new Zend_Form_Element_Select('skill_source_id');
        $skill_source_id->setLabel('Skill Source')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select how the skill was acquired.']);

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

        // Measurement Value Regex: Allows numeric values, units, and scores (e.g., 6.5, 92%, 4+ yrs).
        $measurementValueRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[a-zA-Z0-9 .+\-%\/]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Measurement value may only contain letters, numbers, spaces, and standard metric symbols (. + - % /).'
                ]
            ]
        ];

        $acquired_since = new Zend_Form_Element_Text('acquired_since');
        $acquired_since->setLabel('Acquired Since')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the date acquired.'])
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $effective_from = new Zend_Form_Element_Text('effective_from');
        $effective_from->setLabel('Effective From')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the effective start date.'])
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $effective_to = new Zend_Form_Element_Text('effective_to');
        $effective_to->setLabel('Effective To (Optional)')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'Leave blank if current'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $measurement_value = new Zend_Form_Element_Text('measurement_value');
        $measurement_value->setLabel('Measurement Value')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., 6.5 or 92%'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($measurementValueRegexValidator[0], $measurementValueRegexValidator[1], $measurementValueRegexValidator[2]);

        /* --------------------------------------------------------------
         * 5. File Element (SSOT VI.10 & VI.11)
         * -------------------------------------------------------------- */
        $attestation_file = new Zend_Form_Element_File('attestation_file');
        $attestation_file->setLabel('Supporting Attestation (Optional)')
            ->setRequired(false)
            ->addValidator('Size', false, ['max' => '2MB'])
            ->addValidator('Extension', false, 'pdf,jpg,jpeg,png,doc,docx');

        /* --------------------------------------------------------------
         * 6. Textarea Elements
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Notes / Description')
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
            $competency_level_id,
            $employee_id,
            $measurement_index_id,
            $save_mode,
            $skill_id,
            $skill_source_id,
            $acquired_since,
            $effective_from,
            $effective_to,
            $measurement_value,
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