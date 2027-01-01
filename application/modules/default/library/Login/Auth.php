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
 * Login Authentication Adapter Factory
 *
 * Resolves LDAP, username, or email authentication adapters against canonical `main_user`.
 * Refactored to comply with SSOT v7.1.0.
 *
 * @category   Application
 * @package    Default
 * @subpackage Library
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Login_Auth
{
    private function __construct()
    {
    }

    /**
     * Build the configured authentication adapter for LDAP, username, or email login.
     *
     * @param string $adapter
     * @param array  $options
     * @return Zend_Auth_Adapter_Interface|false
     */
    public static function _getAdapter($adapter, $options)
    {
        if (empty($adapter) || empty($options) || !is_array($options)) {
            return false;
        }
        if (!in_array($adapter, ['ldap', 'db', 'email'], true)) {
            return false;
        }
        if (!array_key_exists('username', $options) || !array_key_exists('user_password', $options)) {
            return false;
        }

        $username = $options['username'];
        $password = $options['user_password'];
        $auth     = null;

        switch ($adapter) {
            case 'ldap':
                $auth = new Zend_Auth_Adapter_Ldap($options['ldap'], $username, $password);
                break;

            case 'db':
                $auth = new Zend_Auth_Adapter_DbTable($options['db'], 'main_user', 'username', 'emppassword');
                $auth->setIdentity($username)->setCredential($password);
                break;

            case 'email':
                $auth = new Zend_Auth_Adapter_DbTable($options['db'], 'main_user', 'emailaddress', 'emppassword');
                $auth->setIdentity($username)->setCredential($password);
                break;
        }

        try {
            $orgInfoModel = new Default_Model_Organisationinfo();
            $getorgData   = $orgInfoModel->getorgrecords();
            if (!empty($getorgData)) {
                $companyId = $getorgData[0]['company_id'] ?? ($getorgData[0]['id'] ?? null);
                if (!empty($companyId)) {
                    $data            = $orgInfoModel->getOrganisationData($companyId);
                    $organizationImg = new Zend_Session_Namespace('organizationinfo');
                    if (!empty($data['org_image'])) {
                        $organizationImg->orgimg = $data['org_image'];
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('Login_Auth Org Logo Load Warning: ' . $e->getMessage());
        }

        return $auth;
    }
}