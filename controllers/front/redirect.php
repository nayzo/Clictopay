<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

use Nayzo\Clictopay\PrestaShop\Payments;

class ClictopayRedirectModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        $status = 'invalid';
        $cart = $this->context->cart;
        $token = $_POST['clictopay_token'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $cart instanceof Cart && is_string($token)
            && hash_equals($this->module->checkoutToken($cart), $token)) {
            try {
                $result = (new Payments($this->module))->start($cart, $this->context);
                $status = $result['status'];
                if ($status === 'redirect') {
                    // The API client already restricted the URL to the selected gateway host and HTTPS.
                    Tools::redirect($result['form_url']);
                }
                if ($status === 'paid') {
                    $order = new Order((int) $result['id_order']);
                    Tools::redirect($this->context->link->getPageLink('order-confirmation', true, null, [
                        'id_cart' => (int) $order->id_cart, 'id_module' => (int) $this->module->id,
                        'id_order' => (int) $order->id, 'key' => $this->context->customer->secure_key,
                    ]));
                }
            } catch (Throwable $error) {
                Payments::debug($this->context->shop, 'checkout_error');
                $status = 'unavailable';
            }
        }
        $this->errors[] = $this->module->paymentMessage($status);
        $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
    }
}
