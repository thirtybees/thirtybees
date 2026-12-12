<?php
/**
 * 2007-2016 PrestaShop
 *
 * thirty bees is an extension to the PrestaShop e-commerce software developed by PrestaShop SA
 * Copyright (C) 2017-2026 thirty bees
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@thirtybees.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to https://www.thirtybees.com for more information.
 *
 * @author    thirty bees <contact@thirtybees.com>
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2017-2026 thirty bees
 * @copyright 2007-2016 PrestaShop SA
 * @license   http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 *  PrestaShop is an internationally registered trademark & property of PrestaShop SA
 */

/**
 * Public redemption endpoint for employee password reset links.
 *
 * Recovery starts in the back office, but redemption deliberately happens on
 * a front-office route so recovery emails never disclose the administration
 * directory. This controller accepts only employee-scoped tokens and never
 * creates a customer or employee login session.
 */
class EmployeePasswordControllerCore extends FrontController
{
    /** @var string $php_self */
    public $php_self = 'employee-password';

    /** @var bool $auth */
    public $auth = false;

    /** @var Employee|false|null */
    protected $employee;

    /** @var string */
    protected $resetToken = '';

    /**
     * @return void
     *
     * @throws PrestaShopException
     */
    public function init()
    {
        parent::init();

        header('X-Robots-Tag: noindex, nofollow', true);
        header('Referrer-Policy: no-referrer', true);
    }

    /**
     * @return void
     *
     * @throws PrestaShopException
     */
    public function postProcess()
    {
        $employee = $this->getEmployee();
        if (!$employee) {
            return;
        }

        // Validate the emailed capability, move it into the encrypted FO
        // cookie, then render the form from a clean URL so the token is not
        // exposed in referrer headers sent while the page loads theme assets.
        if (!$this->isPostRequest()
            && Tools::getValue('token')
            && Tools::getIntValue('id_employee')
        ) {
            $this->rememberPendingResetToken((int) $employee->id, $this->resetToken);
            Tools::redirect($this->context->link->getPageLink('employee-password', true));
        }

        $password = Tools::getValue('password');
        if ($password !== false && $password !== '') {
            $confirmation = Tools::getValue('confirm_password');
            if (!Validate::isPasswdAdmin($password)) {
                $this->errors[] = Tools::displayError('This password does not meet the employee account security requirements.');
            } elseif ($password !== $confirmation) {
                $this->errors[] = Tools::displayError('Password does not match value from confirmation field.');
            } else {
                $this->setNewPassword($employee, $password);
            }
        }
    }

    /**
     * @return void
     *
     * @throws PrestaShopException
     */
    public function initContent()
    {
        parent::initContent();

        $employee = $this->getEmployee();
        $this->context->smarty->assign([
            'employee'                          => $employee,
            'employee_password_reset_available' => (bool) $employee,
            'employee_password_reset_token'     => $employee ? $this->resetToken : '',
        ]);

        $this->setTemplate(_PS_THEME_DIR_.'employee-password-set.tpl');
    }

    /**
     * @param Employee $employee
     * @param string $password
     *
     * @return void
     *
     * @throws PrestaShopException
     */
    protected function setNewPassword(Employee $employee, $password)
    {
        $employee->passwd = Tools::hash($password);
        $employee->last_passwd_gen = date('Y-m-d H:i:s', time());
        if ($employee->update()) {
            $this->forgetPendingResetToken();
            Hook::triggerEvent('actionEmployeePasswordRenew', [
                'employee' => $employee,
            ]);
            $this->context->smarty->assign(['confirmation' => 1]);
        } else {
            $this->errors[] = Tools::displayError('An error occurred while updating the employee account password.');
        }
    }

    /**
     * @return Employee|false
     */
    protected function getEmployee()
    {
        if (is_null($this->employee)) {
            try {
                $this->employee = $this->resolveEmployee();
            } catch (PrestaShopException $e) {
                $this->employee = false;
                $this->forgetPendingResetToken();
                $this->errors[] = $e->getMessage();
            }
        }

        return $this->employee;
    }

    /**
     * @return Employee|false
     *
     * @throws PrestaShopException
     */
    protected function resolveEmployee()
    {
        $token = (string) Tools::getValue('token');
        $idEmployee = Tools::getIntValue('id_employee');
        if (!$this->isPostRequest() && !$token && !$idEmployee) {
            list($idEmployee, $token) = $this->getPendingResetToken();
        }
        if (!$token && !$idEmployee) {
            return false;
        }

        if ($token && $idEmployee) {
            $employee = new Employee($idEmployee);
            if (Validate::isLoadedObject($employee)
                && $employee->active
                && ($employee->getAssociatedShops() || $employee->isSuperAdmin())
                && $employee->isValidPasswordResetToken($token)
            ) {
                $this->resetToken = $token;
                return $employee;
            }
        }

        throw new PrestaShopException(Tools::displayError('This password setup link is invalid or has expired. Request a new link or contact an authorized manager.'));
    }

    /**
     * @return bool
     */
    protected function isPostRequest()
    {
        return isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST';
    }

    /**
     * @return array
     */
    protected function getPendingResetToken()
    {
        $cookie = $this->context->cookie;
        if ($cookie && isset($cookie->employee_password_reset_token)) {
            $parts = explode('|', (string) $cookie->employee_password_reset_token, 2);
            if (count($parts) === 2) {
                return [(int) $parts[0], $parts[1]];
            }
        }

        return [0, ''];
    }

    /**
     * @param int $idEmployee
     * @param string $token
     *
     * @return void
     */
    protected function rememberPendingResetToken($idEmployee, $token)
    {
        $cookie = $this->context->cookie;
        if ($cookie) {
            $cookie->employee_password_reset_token = (int) $idEmployee.'|'.$token;
            $cookie->write();
        }
    }

    /**
     * @return void
     */
    protected function forgetPendingResetToken()
    {
        $cookie = $this->context->cookie;
        if ($cookie && isset($cookie->employee_password_reset_token)) {
            unset($cookie->employee_password_reset_token);
            $cookie->write();
        }
    }
}
