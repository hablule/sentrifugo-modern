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
 * External User Management Form
 *
 * Defines validation and AJAX submission rules for external/agency accounts
 * stored in `main_user` (`employee_id IS NULL`). Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Usermanagement extends Zend_Form
{
    public function init()
    {
        $this->setMethod('post');
        $this->setAttrib('id', 'formid');
        $this->setAttrib('name', 'usermanagement');

        $request       = Zend_Controller_Front::getInstance()->getRequest();
        $idVal         = (int)$request->getParam('id', 0);
        $excludeClause = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';

        $usernameRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])[a-zA-Z0-9_.\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Username must contain letters and only letters, numbers, dots, underscores, or hyphens.',
                ],
            ],
        ];

        $emailRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?!.*\.{2})[a-zA-Z0-9_.+-]+@[a-zA-Z0-9-]+\.[a-zA-Z0-9-.]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Please enter valid email.',
                ],
            ],
        ];

        $id         = new Zend_Form_Element_Hidden('id');
        $company_id = new Zend_Form_Element_Hidden('company_id');
        $act_inact  = new Zend_Form_Element_Hidden('act_inact');

        $employeeId = new Zend_Form_Element_Select('employeeId');
        $employeeId->setRegisterInArrayValidator(false)
            ->setLabel('User Type')
            ->setAttrib('class', 'formDataElement');
        if ($idVal === 0) {
            $employeeId->setRequired(true)->addValidator('NotEmpty', false, ['messages' => 'Please select user type.']);
        }

        $username = new Zend_Form_Element_Text('username');
        $username->setLabel('Username')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', false, ['messages' => 'Please enter username.'])
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($usernameRegexValidator[0], $usernameRegexValidator[1], $usernameRegexValidator[2]);

        $usernameUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_user',
            'field'   => 'username',
            'exclude' => $excludeClause,
        ]);
        $usernameUnique->setMessage('Username already exists.');
        $username->addValidator($usernameUnique);

        $emailaddress = new Zend_Form_Element_Text('emailaddress');
        $emailaddress->setLabel('Email')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '150'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToLower')
            ->addValidator('NotEmpty', false, ['messages' => 'Please enter email.'])
            ->addValidator('StringLength', false, ['max' => 150])
            ->addValidator($emailRegexValidator[0], $emailRegexValidator[1], $emailRegexValidator[2]);

        $emailUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_user',
            'field'   => 'emailaddress',
            'exclude' => $excludeClause,
        ]);
        $emailUnique->setMessage('Email already exists.');
        $emailaddress->addValidator($emailUnique);

        $emprole = new Zend_Form_Element_Select('emprole');
        $emprole->setRegisterInArrayValidator(false)
            ->setRequired(true)
            ->setLabel('Assign Role')
            ->setAttrib('class', 'formDataElement')
            ->addValidator('NotEmpty', false, ['messages' => 'Please select role.']);

        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Description / Full Name & Notes')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $urlAction  = "'usermanagement/saveupdate/format/json'";
        $jsFunction = "'redirecttocontroller(\\'usermanagement\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        $this->addElements([
            $id,
            $company_id,
            $act_inact,
            $employeeId,
            $username,
            $emailaddress,
            $emprole,
            $description,
            $submit,
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
