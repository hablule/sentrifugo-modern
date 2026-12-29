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
 * Employee Language Form
 *
 * Defines validation and field mappings for `main_emp_language` across
 * four CEFR proficiency dimensions.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Emplanguage extends Zend_Form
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
        $this->setAttrib('name', 'emplanguage');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        /* --------------------------------------------------------------
         * TYPE: HIDDEN (Alphabetical)
         * -------------------------------------------------------------- */

        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * TYPE: SELECT (Alphabetical)
         * -------------------------------------------------------------- */

        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        $language_id = new Zend_Form_Element_Select('language_id');
        $language_id->setLabel('Language')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a language.']);

        $listening_level_id = new Zend_Form_Element_Select('listening_level_id');
        $listening_level_id->setLabel('Listening Proficiency (CEFR)')
            ->setAttrib('class', 'formDataElement cefr-level-select')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a listening proficiency level.']);

        $reading_level_id = new Zend_Form_Element_Select('reading_level_id');
        $reading_level_id->setLabel('Reading Proficiency (CEFR)')
            ->setAttrib('class', 'formDataElement cefr-level-select')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a reading proficiency level.']);

        $speaking_level_id = new Zend_Form_Element_Select('speaking_level_id');
        $speaking_level_id->setLabel('Speaking Proficiency (CEFR)')
            ->setAttrib('class', 'formDataElement cefr-level-select')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a speaking proficiency level.']);

        $writing_level_id = new Zend_Form_Element_Select('writing_level_id');
        $writing_level_id->setLabel('Writing Proficiency (CEFR)')
            ->setAttrib('class', 'formDataElement cefr-level-select')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a writing proficiency level.']);

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA (Alphabetical)
         * -------------------------------------------------------------- */

        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Notes / Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        /* --------------------------------------------------------------
         * TYPE: CHECKBOX (Alphabetical)
         * -------------------------------------------------------------- */

        $is_native = new Zend_Form_Element_Checkbox('is_native');
        $is_native->setLabel('Native / Mother Tongue')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $is_primary = new Zend_Form_Element_Checkbox('is_primary');
        $is_primary->setLabel('Primary Workplace Language')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * TYPE: SUBMIT (SSOT VI.8 & VII.10)
         * -------------------------------------------------------------- */

        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */

        $this->addElements([
            $idElement,
            $employee_id,
            $language_id,
            $listening_level_id,
            $reading_level_id,
            $speaking_level_id,
            $writing_level_id,
            $description,
            $is_native,
            $is_primary,
            $isactive,
            $submit,
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
