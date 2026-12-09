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
 * Catalog Request Form
 *
 * Defines validation and submission rules for employees/users requesting
 * missing master catalog entries.
 * Refactored to comply with SSOT v7.0.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Catalogrequest extends Zend_Form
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
        $this->setAttrib('name', 'catalogrequest');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);
        $context = trim((string)$request->getParam('context', 'mine'));

        /* --------------------------------------------------------------
         * 2. Hidden Elements (Alphabetical)
         * -------------------------------------------------------------- */
        $contextElement = new Zend_Form_Element_Hidden('context');
        $contextElement->setValue($context);

        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * 3. Select Elements
         * -------------------------------------------------------------- */
        $target_entity = new Zend_Form_Element_Select('target_entity');
        $target_entity->setLabel('Target Catalog')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a target catalog.'])
            ->addMultiOptions([
                ''                    => 'Select Target Catalog',
                'StudyLevel'          => 'Study Level',
                'StudyField'          => 'Study Field',
                'Institution'         => 'Institution',
                'Skill'               => 'Skill',
                'SkillSource'         => 'Skill Source',
                'Certificate'         => 'Certificate',
                'CertificateProvider' => 'Certificate Provider'
            ]);

        /* --------------------------------------------------------------
         * 4. Text Elements (Alphabetical)
         * -------------------------------------------------------------- */

        // Name Regex: Requires at least one letter; cannot start with a space; allows letters, numbers, spaces, and standard punctuation (- _ ( ) & . ,).
        $nameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Requested name must contain letters, cannot start with a space, and may only use standard punctuation (- _ ( ) & . ,).'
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
                    Zend_Validate_Regex::NOT_MATCH => 'Reference URL must be a valid http:// or https:// web address.'
                ]
            ]
        ];

        // Reference URL (Optional)
        $reference_url = new Zend_Form_Element_Text('reference_url');
        $reference_url->setLabel('Reference URL (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '255', 'placeholder' => 'e.g., https://www.tudelft.nl'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255])
            ->addValidator($urlRegexValidator[0], $urlRegexValidator[1], $urlRegexValidator[2]);

        // Requested Name
        $requested_name = new Zend_Form_Element_Text('requested_name');
        $requested_name->setLabel('Requested Value Name')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., Delft University of Technology'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the requested catalog value name.'])
            ->addValidator('StringLength', false, ['max' => 100])
            ->addValidator($nameRegexValidator[0], $nameRegexValidator[1], $nameRegexValidator[2]);

        /* --------------------------------------------------------------
         * 5. Textarea Elements (Justification)
         * -------------------------------------------------------------- */
        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Justification / Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please provide a justification for adding this catalog item.'])
            ->addValidator('StringLength', false, ['max' => 255]);

        /* --------------------------------------------------------------
         * 6. Submit Elements (SSOT VI.8 & VI.9)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Submit Request')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $redirectRoute = ($context === 'manage') ? 'catalogrequest' : 'catalogrequest/mine';
        $urlAction     = "'catalogrequest/save/format/json'";
        $jsFunction    = "'redirecttocontroller(\\'{$redirectRoute}\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * Build Form & Apply Decorators (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $contextElement,
            $idElement,
            $target_entity,
            $reference_url,
            $requested_name,
            $description,
            $submit
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
