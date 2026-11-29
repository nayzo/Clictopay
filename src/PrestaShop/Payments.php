<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay\PrestaShop;

use Address;
use Cart;
use CartRule;
use Clictopay;
use Context;
use Country;
use Currency;
use Customer;
use Link;
use Nayzo\Clictopay\GatewayException;
use Nayzo\Clictopay\Key;
use Nayzo\Clictopay\Money;
use Order;
use PrestaShopLogger;
use Shop;
use ShopUrl;
use Validate;

final class Payments
{
    private $module;
    private $transactions;

    public function __construct(Clictopay $module)
    {
        $this->module = $module;
        $this->transactions = new Transactions();
    }

    public function start(Cart $cart, Context $context): array
    {
        $shop = $context->shop;
        $idShop = (int) $shop->id;
        $idCart = (int) $cart->id;

        return $this->transactions->locked($idShop, $idCart, function () use ($idShop, $idCart, $context, $shop) {
            $cart = new Cart($idCart);
            if (!$this->module->canPay($cart, $context) || $this->transactions->existingOrder($idCart)) {
                return ['status' => 'unavailable'];
            }
            $gateway = $this->module->gateway($shop);
            $account = Settings::account($shop);
            $currency = new Currency((int) $cart->id_currency, null, $idShop);
            $iso = $currency->iso_code;
            $amount = self::minor($cart, $iso);
            if ($amount <= 0) {
                return ['status' => 'unavailable'];
            }
            $fingerprint = self::fingerprint($cart);
            $existing = $this->transactions->openForCart($idCart, $idShop);
            if ($existing) {
                if ($existing['status'] === 'pending' && (int) $existing['amount_minor'] === $amount
                    && (int) $existing['id_customer'] === (int) $cart->id_customer && (int) $existing['id_currency'] === (int) $currency->id
                    && hash_equals($existing['account_key'], $account) && hash_equals($existing['cart_fingerprint'], $fingerprint)) {
                    // Recheck before resuming. The customer may already have paid in another tab.
                    $result = $this->refreshLocked($existing, $shop);
                    if ($result['status'] === 'pending' && $result['gateway_status'] === 0) {
                        return ['status' => 'redirect', 'form_url' => $existing['form_url']];
                    }
                    if (!in_array($result['status'], ['cancelled', 'refunded', 'declined'], true)) {
                        return $result;
                    }
                } else {
                    return ['status' => 'blocked'];
                }
            }

            $number = bin2hex(random_bytes(16));
            $return = $context->link->getModuleLink('clictopay', 'return', [
                'attempt' => $number,
                'key' => Key::sign(_COOKIE_KEY_, 'return', $number, (string) $idShop, (string) $idCart, (string) $cart->id_customer),
            ], true, (int) $context->language->id, $idShop);
            if (strpos($return, 'https://') !== 0 || strpos($context->link->getBaseLink($idShop, true), 'https://') !== 0) {
                return ['status' => 'unavailable'];
            }
            $id = $this->transactions->insert([
                'id_cart' => $idCart,
                'id_shop' => $idShop,
                'id_customer' => (int) $cart->id_customer,
                'id_currency' => (int) $currency->id,
                'order_number' => $number,
                'amount_minor' => $amount,
                'currency_iso_numeric' => Money::numeric($iso),
                'currency_iso' => $iso,
                'mode' => Settings::get('MODE', $shop),
                'account_key' => $account,
                'cart_fingerprint' => $fingerprint,
                'status' => 'registering',
            ]);
            try {
                $registration = $gateway->register($number, $amount, Money::numeric($iso), $return, Settings::get('LANGUAGE', $shop));
            } catch (GatewayException $error) {
                $status = $error->getCode() === GatewayException::REJECTED ? 'registration_failed' : 'registration_unknown';
                $this->transactions->update($id, ['status' => $status]);
                self::debug($shop, $status, $id);

                return ['status' => $status];
            }
            $this->transactions->update($id, [
                'gateway_order_id' => $registration['order_id'],
                'form_url' => $registration['form_url'],
                'status' => 'pending',
            ]);
            self::debug($shop, 'registered', $id);

            return ['status' => 'redirect', 'form_url' => $registration['form_url']];
        });
    }

    public function customerReturn(string $number, string $key, Context $context): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $number) || !$context->customer->isLogged(true)) {
            return ['status' => 'invalid'];
        }
        $attempt = $this->transactions->byNumber($number, (int) $context->shop->id);
        if (!$attempt || (int) $attempt['id_customer'] !== (int) $context->customer->id
            || !Key::matches($key, _COOKIE_KEY_, 'return', $number, (string) $attempt['id_shop'], (string) $attempt['id_cart'], (string) $attempt['id_customer'])) {
            return ['status' => 'invalid'];
        }
        // Checkout confirmation may already have cleared the current cart cookie.
        $cart = new Cart((int) $attempt['id_cart']);
        if (!Validate::isLoadedObject($cart) || (int) $cart->id_customer !== (int) $attempt['id_customer'] || (int) $cart->id_shop !== (int) $attempt['id_shop']) {
            return ['status' => 'invalid'];
        }

        return $this->refresh($attempt, $context->shop);
    }

    public function reconcile(Shop $shop, int $hours, int $limit): array
    {
        $counts = ['checked' => 0, 'paid' => 0, 'review' => 0, 'errors' => 0];
        foreach ($this->transactions->queue((int) $shop->id, $hours, $limit) as $attempt) {
            ++$counts['checked'];
            try {
                $result = $this->refresh($attempt, $shop);
                if ($result['status'] === 'paid') {
                    ++$counts['paid'];
                } elseif ($result['status'] === 'unavailable') {
                    ++$counts['errors'];
                } elseif (!in_array($result['status'], ['pending', 'declined', 'cancelled', 'refunded'], true)) {
                    ++$counts['review'];
                }
            } catch (\Throwable $error) {
                ++$counts['errors'];
                self::debug($shop, 'reconciliation_error', (int) $attempt['id_transaction']);
            }
        }

        return $counts;
    }

    public function refresh(array $attempt, Shop $shop, bool $observeLinked = false): array
    {
        if ((int) $shop->id !== (int) $attempt['id_shop']) {
            return ['status' => 'invalid'];
        }

        return $this->transactions->locked((int) $shop->id, (int) $attempt['id_cart'], function () use ($attempt, $shop, $observeLinked) {
            $fresh = $this->transactions->byId((int) $attempt['id_transaction']);

            return $fresh ? $this->refreshLocked($fresh, $shop, $observeLinked) : ['status' => 'invalid'];
        });
    }

    private function refreshLocked(array $attempt, Shop $shop, bool $observeLinked = false): array
    {
        $linked = (int) $attempt['id_order'];
        if ($linked && !$observeLinked) {
            return ['status' => 'paid', 'id_order' => $linked];
        }
        $id = (int) $attempt['id_transaction'];
        if (!$attempt['gateway_order_id']) {
            return ['status' => $attempt['status']];
        }
        if (!$observeLinked && in_array($attempt['status'], ['cancelled', 'refunded', 'declined'], true)) {
            return ['status' => $attempt['status']];
        }
        $this->transactions->update($id, ['checked_at' => gmdate('Y-m-d H:i:s')]);
        if (!hash_equals($attempt['account_key'], Settings::account($shop))) {
            self::debug($shop, 'account_changed', $id);

            return ['status' => 'blocked'];
        }

        try {
            $remote = $this->module->gateway($shop)->status($attempt['gateway_order_id']);
        } catch (GatewayException|\InvalidArgumentException $error) {
            self::debug($shop, 'status_lookup_failed', $id);

            return ['status' => 'unavailable'];
        }
        $status = $remote->evaluate((int) $attempt['amount_minor'], (int) $attempt['currency_iso_numeric'], $attempt['order_number']);
        $update = ['gateway_status' => $remote->code()];
        if ($linked) {
            $this->transactions->update($id, $update);

            return ['status' => $status, 'gateway_status' => $remote->code(), 'id_order' => $linked];
        }
        if ($status === 'paid') {
            $result = $this->placeOrder($attempt, $shop);
            $status = $result['status'];
            if (isset($result['id_order'])) {
                $update['id_order'] = $result['id_order'];
            }
        }
        $update['status'] = $status;
        if (in_array($status, ['paid', 'cancelled', 'refunded', 'declined'], true)) {
            $update['form_url'] = null;
        }
        $this->transactions->update($id, $update);
        self::debug($shop, $status, $id);

        return $update;
    }

    private function placeOrder(array $attempt, Shop $shop): array
    {
        $idCart = (int) $attempt['id_cart'];
        $existing = $this->transactions->existingOrder($idCart);
        if ($existing) {
            return $this->linkExisting($existing, $attempt);
        }

        $context = Context::getContext();
        $saved = clone $context;
        $previousType = Shop::getContext();
        $previousId = $previousType === Shop::CONTEXT_GROUP ? Shop::getContextShopGroupID() : Shop::getContextShopID();
        try {
            Shop::setContext(Shop::CONTEXT_SHOP, (int) $shop->id);
            ShopUrl::resetMainDomainCache();
            Cart::resetStaticCache();
            $context->shop = $shop;
            $context->link = new Link('https://', 'https://');
            $context->currentLocale = null;
            $cart = new Cart($idCart);
            $context->cart = $cart;
            $context->customer = new Customer((int) $cart->id_customer);
            $orderState = Settings::orderState($shop);
            if (!Validate::isLoadedObject($cart) || !Validate::isLoadedObject($context->customer)
                || (int) $cart->id_shop !== (int) $shop->id || (int) $cart->id_customer !== (int) $attempt['id_customer']
                || (int) $cart->id_currency !== (int) $attempt['id_currency']
                || !is_string($cart->secure_key) || !hash_equals($context->customer->secure_key, $cart->secure_key)
                || !$this->module->isEnabledForShopContext() || !Settings::isPaidState($orderState)) {
                return ['status' => 'cart_changed'];
            }
            $context->language = $cart->getAssociatedLanguage();
            $context->currency = new Currency((int) $cart->id_currency, null, (int) $shop->id);
            $address = new Address((int) $cart->id_address_delivery);
            $invoice = new Address((int) $cart->id_address_invoice);
            $context->country = new Country((int) $address->id_country, (int) $cart->id_lang);
            $cart->setTaxCalculationMethod();
            if (!Validate::isLoadedObject($address) || !Validate::isLoadedObject($invoice) || !$context->country->active
                || $context->currency->iso_code !== $attempt['currency_iso'] || !$cart->nbProducts() || !$cart->checkQuantities()
                || self::minor($cart, $attempt['currency_iso']) !== (int) $attempt['amount_minor']
                || !hash_equals($attempt['cart_fingerprint'], self::fingerprint($cart))) {
                return ['status' => 'cart_changed'];
            }
            foreach ($cart->getCartRules(CartRule::FILTER_ACTION_ALL, false) as $entry) {
                if ($entry['obj']->checkValidity($context, true, true)) {
                    return ['status' => 'cart_changed'];
                }
            }

            $wasActive = $this->module->active;
            try {
                // Module instances cache active status from the context in which they were loaded.
                $this->module->active = true;
                $this->module->validateOrder($idCart, $orderState, Money::major((int) $attempt['amount_minor'], $attempt['currency_iso']),
                    'ClicToPay', null, ['transaction_id' => $attempt['gateway_order_id']], (int) $cart->id_currency, true, $cart->secure_key, $shop);
            } finally {
                $this->module->active = $wasActive;
            }
        } finally {
            Shop::setContext($previousType, $previousId);
            ShopUrl::resetMainDomainCache();
            Cart::resetStaticCache();
            foreach (['shop', 'link', 'cart', 'customer', 'language', 'currency', 'country', 'currentLocale'] as $property) {
                $context->$property = $saved->$property;
            }
        }

        $existing = $this->transactions->existingOrder($idCart);

        return $existing ? $this->linkExisting($existing, $attempt) : ['status' => 'conflict'];
    }

    private function linkExisting(array $order, array $attempt): array
    {
        if ($order['module'] === 'clictopay' && (int) $order['id_shop'] === (int) $attempt['id_shop']
            && $this->transactions->hasPayment($order['reference'], $attempt['gateway_order_id'])
            && (new Order((int) $order['id_order']))->hasBeenPaid()) {
            return ['status' => 'paid', 'id_order' => (int) $order['id_order']];
        }

        return ['status' => 'conflict'];
    }

    private static function minor(Cart $cart, string $iso): int
    {
        // PrestaShop gives us a float; normalize its computation noise before ISO half-up rounding.
        return Money::minor(number_format((float) $cart->getOrderTotal(true, Cart::BOTH), 6, '.', ''), $iso);
    }

    private static function fingerprint(Cart $cart): string
    {
        $products = [];
        foreach ($cart->getProducts(true) as $product) {
            $products[] = [(int) $product['id_product'], (int) $product['id_product_attribute'], (int) ($product['id_customization'] ?? 0), (int) $product['cart_quantity'], (int) ($product['id_address_delivery'] ?? 0)];
        }
        sort($products);
        $rules = array_map('intval', array_column($cart->getCartRules(CartRule::FILTER_ACTION_ALL, false), 'id_cart_rule'));
        sort($rules);
        $delivery = $cart->getDeliveryOption(null, false, false);
        if (is_array($delivery)) {
            ksort($delivery);
        }

        return hash('sha256', serialize([$products, $rules, $delivery, (int) $cart->id_carrier,
            (int) $cart->id_address_delivery, (int) $cart->id_address_invoice, (bool) $cart->gift, (bool) $cart->recyclable]));
    }

    public static function debug(Shop $shop, string $event, int $id = 0): void
    {
        if (Settings::get('DEBUG', $shop) === '1') {
            // Only call with internal event names. Never log raw HTTP bodies, keys or even exception text.
            PrestaShopLogger::addLog('ClicToPay: '.$event.' (shop '.(int) $shop->id.', attempt '.$id.')', 1, null, null, null, true);
        }
    }
}
