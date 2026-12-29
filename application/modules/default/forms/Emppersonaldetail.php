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
 * Employee Personal Detail Form
 *
 * Defines 1:1 PII demographic fields (`main_emp_personaldetail`) and read-only
 * cached `primary_personal_email` display.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Emppersonaldetail extends Zend_Form
{
    /* =================================================================================
     * GROUP 1: INITIALIZATION & LIFECYCLE
     * ================================================================================= */

    /**
     * Initialize Personal Detail form elements, validators, and decorators.
     *
     * @return void
     */
    public function init()
    {
        $this->setMethod('post');
        $this->setAttrib('id', 'personalformid');
        $this->setAttrib('name', 'emppersonaldetail');

        $dateRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^\d{4}-\d{2}-\d{2}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Date must follow YYYY-MM-DD format.',
                ],
            ],
        ];

        /* --------------------------------------------------------------
         * TYPE: HIDDEN (Alphabetical)
         * -------------------------------------------------------------- */

        $employee_id = new Zend_Form_Element_Hidden('employee_id');
        $personal_id = new Zend_Form_Element_Hidden('personal_id');

        /* --------------------------------------------------------------
         * TYPE: SELECT (Alphabetical)
         * -------------------------------------------------------------- */

        $bloodgroup_id = new Zend_Form_Element_Select('bloodgroup_id');
        $bloodgroup_id->setLabel('Blood Group')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $ethniccode_id = new Zend_Form_Element_Select('ethniccode_id');
        $ethniccode_id->setLabel('Ethnic Group')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $gender_id = new Zend_Form_Element_Select('gender_id');
        $gender_id->setLabel('Gender')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $maritalstatus_id = new Zend_Form_Element_Select('maritalstatus_id');
        $maritalstatus_id->setLabel('Marital Status')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $racecode_id = new Zend_Form_Element_Select('racecode_id');
        $racecode_id->setLabel('Race Classification')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $religion_id = new Zend_Form_Element_Select('religion_id');
        $religion_id->setLabel('Religion')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $primary_language_id = new Zend_Form_Element_Select('primary_language_id');
        $primary_language_id->setLabel('Primary Language (Cached)')
            ->setAttribs(['class' => 'formDataElement', 'disabled' => 'disabled'])
            ->setRequired(false);

        $primary_nationality_id = new Zend_Form_Element_Select('primary_nationality_id');
        $primary_nationality_id->setLabel('Primary Nationality (Cached)')
            ->setAttribs(['class' => 'formDataElement', 'disabled' => 'disabled'])
            ->setRequired(false);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */

        $celebrated_dob = new Zend_Form_Element_Text('celebrated_dob');
        $celebrated_dob->setLabel('Celebrated Date of Birth')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $dob = new Zend_Form_Element_Text('dob');
        $dob->setLabel('Legal Date of Birth')
            ->setAttribs(['class' => 'formDataElement datepicker-field', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $primary_personal_email = new Zend_Form_Element_Text('primary_personal_email');
        $primary_personal_email->setLabel('Primary Personal Email (Synced)')
            ->setAttribs([
                'class'       => 'formDataElement',
                'maxlength'   => '100',
                'readonly'    => 'readonly',
                'disabled'    => 'disabled',
                'placeholder' => 'Managed in Contact & Emails tab (Batch 3)',
            ])
            ->setRequired(false);

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */

        $this->addElements([
            $employee_id,
            $personal_id,
            $bloodgroup_id,
            $ethniccode_id,
            $gender_id,
            $maritalstatus_id,
            $racecode_id,
            $religion_id,
            $primary_language_id,
            $primary_nationality_id,
            $celebrated_dob,
            $dob,
            $primary_personal_email
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
