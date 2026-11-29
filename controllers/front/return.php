<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

use Nayzo\Clictopay\PrestaShop\Payments;

class ClictopayReturnModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $attempt = $_GET['attempt'] ?? null;
        $key = $_GET['key'] ?? null;
        $status = 'invalid';
        if (is_string($attempt) && is_string($key)) {
            try {
                $result = (new Payments($this->module))->customerReturn($attempt, $key, $this->context);
                $status = $result['status'];
                if ($status === 'paid') {
                    $order = new Order((int) $result['id_order']);
                    if (Validate::isLoadedObject($order) && (int) $order->id_customer === (int) $this->context->customer->id
                        && (int) $order->id_shop === (int) $this->context->shop->id && $order->module === $this->module->name) {
                        Tools::redirect($this->context->link->getPageLink('order-confirmation', true, null, [
                            'id_cart' => (int) $order->id_cart, 'id_module' => (int) $this->module->id,
                            'id_order' => (int) $order->id, 'key' => $this->context->customer->secure_key,
                        ]));
                    }
                    $status = 'invalid';
                }
            } catch (Throwable $error) {
                Payments::debug($this->context->shop, 'return_error');
                $status = 'unavailable';
            }
        }
        $this->errors[] = $this->module->paymentMessage($status);
        $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
    }
}
