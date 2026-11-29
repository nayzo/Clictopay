<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

use Nayzo\Clictopay\PrestaShop\Payments;
use Nayzo\Clictopay\PrestaShop\Settings;

class ClictopayCronModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $shop = $this->context->shop;
        $token = $_SERVER['HTTP_X_CLICTOPAY_TOKEN'] ?? '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !Tools::usingSecureMode() || !is_string($token) || !hash_equals(Settings::cronToken($shop), $token)) {
            http_response_code(403);
            exit('{"error":"forbidden"}');
        }
        $hours = self::parameter('hours', 24, 168);
        $limit = self::parameter('limit', 2, 5);
        if ($hours === null || $limit === null) {
            http_response_code(400);
            exit('{"error":"invalid_parameters"}');
        }
        try {
            $counts = (new Payments($this->module))->reconcile($shop, $hours, $limit);
            if ($counts['errors'] > 0 || $counts['review'] > 0) {
                http_response_code(503);
            }
            exit(json_encode($counts));
        } catch (Throwable $error) {
            Payments::debug($shop, 'cron_error');
            http_response_code(503);
            exit('{"error":"reconciliation_failed"}');
        }
    }

    private static function parameter(string $name, int $default, int $max): ?int
    {
        $value = filter_var($_POST[$name] ?? $default, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);

        return $value === false ? null : $value;
    }
}
