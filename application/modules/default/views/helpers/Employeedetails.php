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
 * Employee Details View Helper (Legacy Compatibility Adapter)
 *
 * Prevents fatal plugin errors in unrefactored sibling views (`mydetails` / `myemployees`)
 * while the new Employee Profile shell handles Hero + Sticky + Vertical Tabs natively.
 *
 * @deprecated Superseded by `employee/save.phtml` and `employee/view.phtml` Hero/Tab layout (SSOT v7.1.0).
 * @category   Application
 * @package    Default
 * @subpackage Views
 * @author     Hablul Soft Solution <https://hablul.in>
 * @license    http://gnu.org GNU General Public License, version 3.0 (GPL-3.0)
 * @version    Sentrifugo-Modern v4.0
 */
class Zend_View_Helper_Employeedetails extends Zend_View_Helper_Abstract
{
    /**
     * Render a compact read-only employee summary banner for legacy tab views.
     *
     * @param array      $empdata
     * @param string     $con
     * @param int|string $userId
     * @return string
     */
    public function employeedetails($empdata = [], $con = '', $userId = '')
    {
        if (empty($empdata) || !is_array($empdata)) {
            return '';
        }

        $empId      = (int)($empdata['id'] ?? $userId);
        $fullName   = htmlspecialchars((string)($empdata['userfullname'] ?? ''), ENT_QUOTES, 'UTF-8');
        $code       = htmlspecialchars((string)($empdata['code'] ?? ''), ENT_QUOTES, 'UTF-8');
        $email      = htmlspecialchars((string)($empdata['primary_work_email'] ?? ($empdata['emailaddress'] ?? '')), ENT_QUOTES, 'UTF-8');
        $position   = htmlspecialchars((string)($empdata['position_name'] ?? ($empdata['position'] ?? '')), ENT_QUOTES, 'UTF-8');
        $avatarUrl  = BASE_URL . 'employee/avatar/id/' . $empId;
        $fallback   = MEDIA_PATH . 'images/profile_pic.png';

        $html  = '<div class="emp-legacy-compat-header" style="display:flex;align-items:center;gap:16px;padding:14px 18px;background:#fff;border:1px solid #e0e0e0;border-left:4px solid #26a69a;margin-bottom:16px;border-radius:3px;">';
        $html .= '<img src="' . $avatarUrl . '" onerror="this.src=\'' . $fallback . '\'" width="52" height="52" style="border-radius:4px;object-fit:cover;border:1px solid #ddd;" alt="' . $fullName . '" />';
        $html .= '<div style="flex:1;">';
        $html .= '<div style="font-size:16px;font-weight:600;color:#2c3e50;">' . $fullName . ($code !== '' ? ' <span style="font-size:12px;color:#777;font-weight:400;">(' . $code . ')</span>' : '') . '</div>';
        $html .= '<div style="font-size:12px;color:#555;margin-top:3px;">' . ($position !== '' ? $position . ' &bull; ' : '') . $email . '</div>';
        $html .= '</div></div>';

        return $html;
    }
}
