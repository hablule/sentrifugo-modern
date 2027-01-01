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
 * System User Form
 *
 * Defines validation and field mappings for `main_user`, supporting both
 * employee-linked internal accounts and external/system accounts (`employee_id NULL`).
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_User extends Zend_Form
{
    public function init()
    {
        $this->setMethod('post');
        $this->setAttrib('id', 'formid');
        $this->setAttrib('name', 'user');

        $request       = Zend_Controller_Front::getInstance()->getRequest();
        $idVal         = (int)$request->getParam('id', 0);
        $excludeClause = ($idVal > 0) ? "id != $idVal AND isactive != 5" : 'isactive != 5';

        $codeRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z0-9])[a-zA-Z0-9_\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Code may only contain letters, numbers, underscores, and hyphens.',
                ],
            ],
        ];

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
                    Zend_Validate_Regex::NOT_MATCH => 'Please enter a valid email address.',
                ],
            ],
        ];

        /* --------------------------------------------------------------
         * TYPE: HIDDEN
         * -------------------------------------------------------------- */

        $idElement = new Zend_Form_Element_Hidden('id');
        $idElement->setValue($idVal);

        /* --------------------------------------------------------------
         * TYPE: SELECT
         * -------------------------------------------------------------- */

        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Linked Employee (Leave blank for External/System User)')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(false);

        $empUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_user',
            'field'   => 'employee_id',
            'exclude' => $excludeClause,
        ]);
        $empUnique->setMessage('This employee already has a linked system user account.');
        $employee_id->addValidator($empUnique);

        $themes = new Zend_Form_Element_Select('themes');
        $themes->setLabel('UI Theme')
            ->setAttrib('class', 'formDataElement')
            ->addMultiOptions([
                'default' => 'Default',
                'brown'   => 'Brown',
                'gray'    => 'Gray',
                'peacock' => 'Peacock',
                'skyblue' => 'Sky Blue',
                'green'   => 'Green',
                'orange'  => 'Orange',
            ])
            ->setValue('default');

        /* --------------------------------------------------------------
         * TYPE: TEXT
         * -------------------------------------------------------------- */

        $code = new Zend_Form_Element_Text('code');
        $code->setLabel('User Code')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60', 'placeholder' => 'e.g., USR-1042'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a user code.'])
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($codeRegexValidator[0], $codeRegexValidator[1], $codeRegexValidator[2]);

        $codeUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_user',
            'field'   => 'code',
            'exclude' => $excludeClause,
        ]);
        $codeUnique->setMessage('This user code already exists.');
        $code->addValidator($codeUnique);

        $emailaddress = new Zend_Form_Element_Text('emailaddress');
        $emailaddress->setLabel('Email Address')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '150', 'placeholder' => 'user@example.com'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addFilter('StringToLower')
            ->addValidator('StringLength', false, ['max' => 150])
            ->addValidator($emailRegexValidator[0], $emailRegexValidator[1], $emailRegexValidator[2]);

        $emailUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_user',
            'field'   => 'emailaddress',
            'exclude' => $excludeClause,
        ]);
        $emailUnique->setMessage('This email address is already associated with another user.');
        $emailaddress->addValidator($emailUnique);

        $ldapUserName = new Zend_Form_Element_Text('ldapUserName');
        $ldapUserName->setLabel('LDAP Username (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100'])
            ->setRequired(false)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 100]);

        $ldapUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_user',
            'field'   => 'ldapUserName',
            'exclude' => $excludeClause,
        ]);
        $ldapUnique->setMessage('This LDAP username already exists.');
        $ldapUserName->addValidator($ldapUnique);

        $username = new Zend_Form_Element_Text('username');
        $username->setLabel('Username')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '60'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter a username.'])
            ->addValidator('StringLength', false, ['max' => 60])
            ->addValidator($usernameRegexValidator[0], $usernameRegexValidator[1], $usernameRegexValidator[2]);

        $userUnique = new Zend_Validate_Db_NoRecordExists([
            'table'   => 'main_user',
            'field'   => 'username',
            'exclude' => $excludeClause,
        ]);
        $userUnique->setMessage('This username already exists.');
        $username->addValidator($userUnique);

        /* --------------------------------------------------------------
         * TYPE: PASSWORD
         * -------------------------------------------------------------- */

        $password = new Zend_Form_Element_Password('password');
        $password->setLabel('Password')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '64', 'autocomplete' => 'new-password'])
            ->addFilter('StringTrim');

        $confirmpassword = new Zend_Form_Element_Password('confirmpassword');
        $confirmpassword->setLabel('Confirm Password')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '64', 'autocomplete' => 'new-password'])
            ->addFilter('StringTrim');

        if ($idVal === 0) {
            $password->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Password is required for new users.']);
            $confirmpassword->setRequired(true)->addValidator('NotEmpty', true, ['messages' => 'Please confirm the password.']);
        }

        /* --------------------------------------------------------------
         * TYPE: TEXTAREA & CHECKBOXES
         * -------------------------------------------------------------- */

        $description = new Zend_Form_Element_Textarea('description');
        $description->setLabel('Description')
            ->setAttribs(['class' => 'formDataElement fck_editor_height', 'rows' => 4, 'maxlength' => '255'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 255]);

        $emptemplock = new Zend_Form_Element_Checkbox('emptemplock');
        $emptemplock->setLabel('Temporarily Locked')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $is_ldap_user = new Zend_Form_Element_Checkbox('is_ldap_user');
        $is_ldap_user->setLabel('Primary LDAP Authentication')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * TYPE: SUBMIT
         * -------------------------------------------------------------- */

        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $this->addElements([
            $idElement,
            $employee_id,
            $themes,
            $code,
            $emailaddress,
            $ldapUserName,
            $username,
            $password,
            $confirmpassword,
            $description,
            $emptemplock,
            $is_ldap_user,
            $isactive,
            $submit,
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
