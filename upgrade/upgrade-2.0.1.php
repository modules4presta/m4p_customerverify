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
 * Names the back office menu entry in every installed language.
 */
function upgrade_module_2_0_1(M4p_CustomerVerify $module): bool
{
    return $module->syncTabNames();
}
