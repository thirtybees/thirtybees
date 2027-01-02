<?php
/**
 * 2007-2016 PrestaShop
 *
 * thirty bees is an extension to the PrestaShop e-commerce software developed by PrestaShop SA
 * Copyright (C) 2017-2024 thirty bees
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
 *  @author    thirty bees <contact@thirtybees.com>
 *  @author    PrestaShop SA <contact@prestashop.com>
 *  @copyright 2017-2024 thirty bees
 *  @copyright 2007-2016 PrestaShop SA
 *  @license   http://opensource.org/licenses/osl-3.0.php  Open Software License (OSL 3.0)
 *  PrestaShop is an internationally registered trademark & property of PrestaShop SA
 */

if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', getcwd());
}
include(_PS_ADMIN_DIR_.'/../config/config.inc.php');

/**
 * @deprecated 1.5.0
 * This file is deprecated, please use AdminPdfController instead
 */
Tools::displayFileAsDeprecated();

$context = Context::getContext();
$employee = $context->employee;
if (!$employee || !$employee->isLoggedBack()) {
    Tools::redirectAdmin($context->link->getAdminLink('AdminLogin'));
}

if (!$employee->hasAccess(AdminOrdersController::class, Profile::PERMISSION_VIEW)) {
    throw new PrestaShopException(Tools::displayError('You do not have permission to view this.'));
}

$function_array = [
    'pdf' => 'generateInvoicePDF',
    'id_order_slip' => 'generateOrderSlipPDF',
    'id_delivery' => 'generateDeliverySlipPDF',
    'delivery' => 'generateDeliverySlipPDF',
    'invoices' => 'generateInvoicesPDF',
    'invoices2' => 'generateInvoicesPDF2',
    'slips' => 'generateOrderSlipsPDF',
    'deliveryslips' => 'generateDeliverySlipsPDF',
    'id_supply_order' => 'generateSupplyOrderFormPDF'
];

foreach ($function_array as $var => $function) {
    if (isset($_GET[$var])) {
        $params = ['submitAction' => $function];
        foreach (['id_order', 'id_order_invoice', 'id_order_slip', 'id_delivery', 'date_from', 'date_to', 'id_order_state', 'id_supply_order'] as $parameter) {
            if (isset($_GET[$parameter]) && is_scalar($_GET[$parameter])) {
                $params[$parameter] = $_GET[$parameter];
            }
        }

        Tools::redirectAdmin($context->link->getAdminLink('AdminPdf', true, $params));
    }
}

exit;
