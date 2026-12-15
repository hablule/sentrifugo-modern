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
 * Employee Payment Card Form
 *
 * Defines PCI-safe validation (masked PAN + last 4 digits + optional token,
 * never storing CVV/raw PAN) for main_emp_payment_card.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Forms
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Default_Form_Emppaymentcard extends Zend_Form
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
        $this->setAttrib('name', 'emppaymentcard');

        $request = Zend_Controller_Front::getInstance()->getRequest();
        $idVal   = (int)$request->getParam('id', 0);

        // SSOT VI.4: Explicit regex validator definitions
        $cardHolderRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^(?=.*[a-zA-Z])([^ ][a-zA-Z0-9 \-_()&.,]*)$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Name on card must contain at least one letter and cannot start with a space.'
                ]
            ]
        ];

        $lastFourRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[0-9]{4}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Last 4 digits must be exactly 4 numeric digits.'
                ]
            ]
        ];

        $maskedCardRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[\*X0-9\-\s]{4,25}$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Masked card number may only contain *, X, digits, spaces, and hyphens.'
                ]
            ]
        ];

        $tokenRegexValidator = [
            'Regex',
            true,
            [
                'pattern'  => '/^[A-Za-z0-9_\-]+$/',
                'messages' => [
                    Zend_Validate_Regex::NOT_MATCH => 'Card token may only contain letters, numbers, underscores, and hyphens.'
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
        $employee_id = new Zend_Form_Element_Select('employee_id');
        $employee_id->setLabel('Employee')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Employee')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select an employee.']);

        $payment_card_id = new Zend_Form_Element_Select('payment_card_id');
        $payment_card_id->setLabel('Payment Card Product')
            ->setAttrib('class', 'formDataElement')
            ->setRequired(true)
            ->addMultiOption('', 'Select Payment Card')
            ->addValidator('NotEmpty', true, ['messages' => 'Please select a payment card product.']);

        /* --------------------------------------------------------------
         * TYPE: TEXT (Alphabetical)
         * -------------------------------------------------------------- */
        $card_last_four = new Zend_Form_Element_Text('card_last_four');
        $card_last_four->setLabel('Last 4 Digits')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '4', 'placeholder' => 'e.g., 4821'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the last 4 digits of the card.'])
            ->addValidator('StringLength', false, ['min' => 4, 'max' => 4, 'messages' => [
                Zend_Validate_StringLength::TOO_SHORT => 'Last 4 digits must be exactly 4 characters.',
                Zend_Validate_StringLength::TOO_LONG  => 'Last 4 digits must be exactly 4 characters.'
            ]])
            ->addValidator($lastFourRegexValidator[0], $lastFourRegexValidator[1], $lastFourRegexValidator[2]);

        $card_token = new Zend_Form_Element_Text('card_token');
        $card_token->setLabel('Vault Token (Optional)')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., tok_amex_99281a'])
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('StringLength', false, ['max' => 100, 'messages' => ['stringLengthTooLong' => 'Card token cannot exceed 100 characters.']])
            ->addValidator($tokenRegexValidator[0], $tokenRegexValidator[1], $tokenRegexValidator[2]);

        $expiry_date = new Zend_Form_Element_Text('expiry_date');
        $expiry_date->setLabel('Expiry Date')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the expiry date.'])
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $issued_date = new Zend_Form_Element_Text('issued_date');
        $issued_date->setLabel('Issued Date')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '10', 'placeholder' => 'YYYY-MM-DD'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the issued date.'])
            ->addValidator('StringLength', false, ['max' => 10])
            ->addValidator($dateRegexValidator[0], $dateRegexValidator[1], $dateRegexValidator[2]);

        $masked_card_number = new Zend_Form_Element_Text('masked_card_number');
        $masked_card_number->setLabel('Masked Card Number')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '25', 'placeholder' => 'e.g., ****-****-****-4821'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the masked card number.'])
            ->addValidator('StringLength', false, ['max' => 25, 'messages' => ['stringLengthTooLong' => 'Masked card number cannot exceed 25 characters.']])
            ->addValidator($maskedCardRegexValidator[0], $maskedCardRegexValidator[1], $maskedCardRegexValidator[2]);

        $name_on_card = new Zend_Form_Element_Text('name_on_card');
        $name_on_card->setLabel('Name on Card')
            ->setAttribs(['class' => 'formDataElement', 'maxlength' => '100', 'placeholder' => 'e.g., ARTHUR PENDLETON'])
            ->setRequired(true)
            ->addFilter('StringTrim')
            ->addFilter('StripTags')
            ->addValidator('NotEmpty', true, ['messages' => 'Please enter the cardholder name.'])
            ->addValidator('StringLength', false, ['max' => 100, 'messages' => ['stringLengthTooLong' => 'Name on card cannot exceed 100 characters.']])
            ->addValidator($cardHolderRegexValidator[0], $cardHolderRegexValidator[1], $cardHolderRegexValidator[2]);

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
         * TYPE: CHECKBOX (Alphabetical)
         * -------------------------------------------------------------- */
        $is_default = new Zend_Form_Element_Checkbox('is_default');
        $is_default->setLabel('Primary Card?')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('0');

        $isactive = new Zend_Form_Element_Checkbox('isactive');
        $isactive->setLabel('Active')
            ->setCheckedValue('1')
            ->setUncheckedValue('0')
            ->setValue('1');

        /* --------------------------------------------------------------
         * TYPE: SUBMIT (SSOT VI.8 & VI.9)
         * -------------------------------------------------------------- */
        $submit = new Zend_Form_Element_Submit('submit');
        $submit->setLabel('Save')
            ->setAttribs(['id' => 'submitbutton', 'class' => 'actbtn_btn']);

        $urlAction  = "'emppaymentcard/save/format/json'";
        $jsFunction = "'redirecttocontroller(\\'emppaymentcard\\');'";
        $submit->setAttrib('onclick', "saveDetails($urlAction, '', '', $jsFunction);");

        /* --------------------------------------------------------------
         * BUILD & DECORATE (SSOT VI.7)
         * -------------------------------------------------------------- */
        $this->addElements([
            $idElement,
            $employee_id,
            $payment_card_id,
            $card_last_four,
            $card_token,
            $expiry_date,
            $issued_date,
            $masked_card_number,
            $name_on_card,
            $description,
            $is_default,
            $isactive,
            $submit
        ]);

        $this->clearDecorators();
        foreach ($this->getElements() as $element) {
            $element->setDecorators(['ViewHelper']);
        }
    }
}
