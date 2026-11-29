<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_2_0_0($module)
{
    // ZIP updates may overlay files without removing the original public endpoints.
    foreach (['controllers/front/smtcontrol.php', 'controllers/front/echec.php', 'controllers/front/succes.php',
        'controllers/front/order.php', 'controllers/front/validation.php', 'payment.php', 'logos/download.jpg'] as $file) {
        $path = dirname(__DIR__).'/'.$file;
        if ((is_file($path) || is_link($path)) && !unlink($path)) {
            return false;
        }
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }

    if (!$module->installPaymentHooks()) {
        return false;
    }
    $legacyHook = Hook::getIdByName('payment', false);
    if ($legacyHook && !$module->unregisterHook($legacyHook, Shop::getShops(false, null, true))) {
        return false;
    }

    // The legacy URL/affilie config keys are unnamespaced and may be shared by other modules.
    return Db::getInstance()->execute('DROP TABLE IF EXISTS `'._DB_PREFIX_.'clictopay`');
}
