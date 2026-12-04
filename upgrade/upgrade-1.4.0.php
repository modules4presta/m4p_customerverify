<?php

declare(strict_types=1);

/**
 * m4p_customerverify
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Writes the account type settings and texts that are not set yet and registers the registration form hooks.
 */
function upgrade_module_1_4_0(M4p_CustomerVerify $module): bool
{
    return M4pCustomerVerifyAccountTypes::installSettings()
        && $module->registerHook('additionalCustomerFormFields')
        && $module->registerHook('validateCustomerFormFields');
}
