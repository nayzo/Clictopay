<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

use Nayzo\Clictopay\Gateway;
use Nayzo\Clictopay\Key;
use Nayzo\Clictopay\Money;
use Nayzo\Clictopay\PrestaShop\Payments;
use Nayzo\Clictopay\PrestaShop\Settings;
use Nayzo\Clictopay\PrestaShop\Transactions;
use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__.'/vendor/autoload.php';

class Clictopay extends PaymentModule
{
    private const HOOKS = ['paymentOptions', 'displayPaymentReturn', 'displayAdminOrder'];

    public function __construct()
    {
        $this->name = 'clictopay';
        $this->tab = 'payments_gateways';
        $this->version = '2.0.1';
        $this->author = 'Ala Eddine Khefifi';
        $this->ps_versions_compliancy = ['min' => '1.7.8.0', 'max' => '9.99.99'];
        $this->bootstrap = true;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';
        parent::__construct();
        $this->displayName = 'ClicToPay';
        $this->description = $this->l('Accept hosted card payments with ClicToPay.');
        $this->confirmUninstall = $this->l('Uninstalling deletes ClicToPay settings and transaction history. Continue?');
    }

    public function install()
    {
        if (!extension_loaded('curl') || !extension_loaded('openssl') || !parent::install()) {
            return false;
        }

        if (!$this->installPaymentHooks()) {
            $this->uninstall();

            return false;
        }

        return true;
    }

    public function installPaymentHooks(): bool
    {
        return Transactions::install() && $this->registerHook(self::HOOKS);
    }

    public function uninstall()
    {
        if (!parent::uninstall()) {
            return false;
        }
        $settingsRemoved = Settings::delete();
        $transactionsRemoved = Transactions::uninstall();

        return $settingsRemoved && $transactionsRemoved;
    }

    public function gateway(Shop $shop): Gateway
    {
        return Settings::gateway($shop);
    }

    public function canPay(Cart $cart, Context $context): bool
    {
        $shop = $context->shop;
        if (!$this->active || !Validate::isLoadedObject($cart) || !Validate::isLoadedObject($context->customer)
            || !$context->customer->isLogged(true) || (int) $cart->id_customer !== (int) $context->customer->id
            || (int) $cart->id_shop !== (int) $shop->id || !$cart->id_address_delivery || !$cart->id_address_invoice
            || !$cart->nbProducts() || $cart->orderExists() || !is_string($cart->secure_key)
            || !hash_equals($context->customer->secure_key, $cart->secure_key)
            || Settings::get('LOGIN', $shop) === '' || Settings::get('PASSWORD', $shop) === ''
            || !Settings::isPaidState(Settings::orderState($shop))
            || strpos($context->link->getBaseLink((int) $shop->id, true), 'https://') !== 0) {
            return false;
        }
        $currency = new Currency((int) $cart->id_currency, null, (int) $shop->id);
        if (!$currency->active || $currency->deleted || !isset(Money::CURRENCIES[$currency->iso_code])
            || !in_array($currency->iso_code, explode(',', Settings::get('CURRENCIES', $shop)), true)
            || !in_array((int) $cart->id_currency, array_map('intval', array_column((array) $this->getCurrency((int) $cart->id_currency), 'id_currency')), true)) {
            return false;
        }

        return (float) $cart->getOrderTotal(true, Cart::BOTH) > 0
            && in_array((int) $this->id, array_map('intval', array_column((array) Hook::getHookModuleExecList('paymentOptions'), 'id_module')), true);
    }

    public function checkoutToken(Cart $cart): string
    {
        return Key::sign(_COOKIE_KEY_, 'checkout', (string) $cart->id_shop, (string) $cart->id, (string) $cart->id_customer);
    }

    public function hookPaymentOptions(array $params): array
    {
        $cart = $params['cart'] ?? null;
        if (!$cart instanceof Cart || !$this->canPay($cart, $this->context)) {
            return [];
        }

        return [(new PaymentOption())
            ->setModuleName($this->name)
            ->setCallToActionText($this->l('Pay by card with ClicToPay'))
            ->setAction($this->context->link->getModuleLink($this->name, 'redirect', [], true))
            ->setLogo($this->context->link->getMediaLink($this->_path.'logos/clic.jpg'))
            ->setInputs([['type' => 'hidden', 'name' => 'clictopay_token', 'value' => $this->checkoutToken($cart)]])];
    }

    public function hookDisplayPaymentReturn(array $params): string
    {
        $order = $params['order'] ?? null;
        if (!$order instanceof Order || $order->module !== $this->name) {
            return '';
        }
        $attempt = (new Transactions())->byOrder((int) $order->id_cart, (int) $order->id_shop);

        return $attempt ? $this->display(__FILE__, 'views/templates/hook/confirmation.tpl') : '';
    }

    public function hookDisplayAdminOrder(array $params): string
    {
        $order = new Order((int) ($params['id_order'] ?? 0));
        if (!Validate::isLoadedObject($order) || $order->module !== $this->name || !$this->canAccessOrder($order, 'view')) {
            return '';
        }
        $attempt = (new Transactions())->byOrder((int) $order->id_cart, (int) $order->id_shop);
        if (!$attempt) {
            return '';
        }
        $this->context->smarty->assign([
            'ctp_number' => $attempt['order_number'],
            'ctp_gateway_status' => $attempt['gateway_status'] === null ? '' : $this->gatewayStatus((int) $attempt['gateway_status']),
            'ctp_checked_at' => $attempt['checked_at'],
            'ctp_can_check' => $this->canAccessOrder($order, 'edit') && $this->canConfigure(),
            'ctp_order_id' => (int) $order->id,
            'ctp_action' => $this->configurationLink(),
            'ctp_token' => $this->adminToken('check:'.(int) $order->id),
        ]);

        return $this->display(__FILE__, 'views/templates/hook/admin-order.tpl');
    }

    public function getContent(): string
    {
        if (!$this->canConfigure()) {
            return $this->displayError($this->l('You do not have permission to configure ClicToPay.'));
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['ctp_check_order'])) {
            return $this->checkAdminOrder();
        }
        if (Shop::isFeatureActive() && Shop::getContext() !== Shop::CONTEXT_SHOP) {
            return $this->displayWarning($this->l('Select a single shop to manage its ClicToPay settings.'));
        }
        $shop = $this->context->shop;
        if (!$this->context->employee->hasAuthOnShop((int) $shop->id)) {
            return $this->displayError($this->l('You do not have access to this shop.'));
        }
        $message = '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['ctp_submit'])) {
            if (!$this->validAdminToken('config:'.(int) $shop->id)) {
                $message = $this->displayError($this->l('Invalid security token. Reload the page and try again.'));
            } elseif ($_POST['ctp_submit'] === 'save') {
                $message = $this->saveSettings($shop);
            } elseif ($_POST['ctp_submit'] === 'test') {
                $message = $this->testConnection($shop);
            }
        }

        return $message.$this->settingsForm($shop);
    }

    private function saveSettings(Shop $shop): string
    {
        $mode = self::post('ctp_mode');
        $language = self::post('ctp_language');
        $login = trim(self::post('ctp_login'));
        $password = self::post('ctp_password');
        $currencies = $_POST['ctp_currencies'] ?? [];
        $state = (int) self::post('ctp_state');
        if (!in_array($mode, ['test', 'production'], true) || !in_array($language, ['fr', 'en'], true)
            || $login === '' || strlen($login) > 128 || !Validate::isCleanHtml($login) || strlen($password) > 512
            || !is_array($currencies) || !$currencies || !Settings::isPaidState($state)
            || ($password === '' && ($mode !== Settings::get('MODE', $shop) || $login !== Settings::get('LOGIN', $shop) || Settings::get('PASSWORD', $shop) === ''))) {
            return $this->displayError($this->l('Check the settings. Enter a password when configuring or changing the merchant account or environment.'));
        }
        foreach ($currencies as $iso) {
            if (!is_string($iso) || !isset(Money::CURRENCIES[$iso])) {
                return $this->displayError($this->l('Unsupported currency.'));
            }
        }

        try {
            $settings = [
                'MODE' => $mode, 'LOGIN' => $login, 'LANGUAGE' => $language,
                'CURRENCIES' => implode(',', array_unique($currencies)), 'ORDER_STATE' => (string) $state,
                'DEBUG' => self::post('ctp_debug') === '1' ? '1' : '0',
            ];
            if ($password !== '') {
                $settings['PASSWORD'] = Settings::seal($password, $shop);
            }
            Settings::saveAll($settings, $shop);
        } catch (Throwable $error) {
            return $this->displayError($this->l('ClicToPay settings could not be saved.'));
        }

        return $this->displayConfirmation($this->l('ClicToPay settings saved.'));
    }

    private function testConnection(Shop $shop): string
    {
        try {
            $result = $this->gateway($shop)->probe();
            if ($result === 'denied') {
                return $this->displayError($this->l('ClicToPay denied access. Check the saved credentials and environment.'));
            }
            if ($result === 'not_found') {
                return $this->displayConfirmation($this->l('ClicToPay reported that the test order does not exist. No charge was attempted.'));
            }

            return $this->displayWarning($this->l('ClicToPay responded, but the saved credentials could not be verified.'));
        } catch (Throwable $error) {
            Payments::debug($shop, 'connection_test_failed');

            return $this->displayError($this->l('Connection test failed. Check the saved settings and server connectivity.'));
        }
    }

    private function settingsForm(Shop $shop): string
    {
        $states = array_values(array_filter(OrderState::getOrderStates((int) $this->context->language->id), static function (array $state): bool {
            return (bool) $state['paid'] && (bool) $state['logable'];
        }));
        $currencies = [];
        foreach (Money::CURRENCIES as $iso => $definition) {
            $currencies[] = ['iso' => $iso, 'enabled' => in_array($iso, explode(',', Settings::get('CURRENCIES', $shop)), true)];
        }
        $this->context->smarty->assign([
            'ctp_action' => $this->configurationLink(), 'ctp_token' => $this->adminToken('config:'.(int) $shop->id),
            'ctp_mode' => Settings::get('MODE', $shop), 'ctp_login' => Settings::get('LOGIN', $shop),
            'ctp_language' => Settings::get('LANGUAGE', $shop), 'ctp_currencies' => $currencies,
            'ctp_states' => $states, 'ctp_state' => Settings::orderState($shop), 'ctp_debug' => Settings::get('DEBUG', $shop),
            'ctp_cron_url' => $this->context->link->getModuleLink($this->name, 'cron', [], true, null, (int) $shop->id),
            'ctp_cron_token' => Settings::cronToken($shop),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/settings.tpl');
    }

    private function checkAdminOrder(): string
    {
        $id = (int) self::post('ctp_check_order');
        $order = new Order($id);
        if (!$this->validAdminToken('check:'.$id) || !Validate::isLoadedObject($order)
            || $order->module !== $this->name || !$this->canAccessOrder($order, 'edit')) {
            return $this->displayError($this->l('You do not have permission to verify this payment.'));
        }
        $attempt = (new Transactions())->byOrder((int) $order->id_cart, (int) $order->id_shop);
        $message = $this->displayError($this->l('The gateway payment status could not be verified.'));
        try {
            if ($attempt) {
                $result = (new Payments($this))->refresh($attempt, new Shop((int) $order->id_shop), true);
                if (isset($result['gateway_status'])) {
                    $status = $this->gatewayStatus($result['gateway_status']);
                    $message = $result['status'] === 'mismatch' ? $this->displayWarning($this->l('The gateway payment details do not match this transaction.')) : $this->displayConfirmation($status);
                }
            }
        } catch (Throwable $error) {
            Payments::debug(new Shop((int) $order->id_shop), 'admin_lookup_failed');
        }
        $this->context->smarty->assign('ctp_back', $this->context->link->getAdminLink('AdminOrders', true, ['route' => 'admin_orders_view', 'orderId' => $id]));

        return $message.$this->display(__FILE__, 'views/templates/admin/order-back.tpl');
    }

    public function paymentMessage(string $status): string
    {
        switch ($status) {
            case 'pending': return $this->l('Your payment is not yet confirmed. If your bank shows a charge, do not pay again.');
            case 'declined': return $this->l('Your payment was declined. You can try again.');
            case 'cancelled': return $this->l('Your payment was cancelled. You can try again.');
            case 'refunded': return $this->l('The gateway reports that this payment was refunded.');
            case 'invalid': return $this->l('This payment link is invalid or does not belong to your current session.');
            case 'mismatch':
            case 'cart_changed':
            case 'conflict':
            case 'blocked':
            case 'registration_unknown':
            case 'registering': return $this->l('This payment requires verification. Contact the shop before paying again.');
            default: return $this->l('ClicToPay is temporarily unavailable. If you already attempted payment, check with the shop before paying again.');
        }
    }

    private function gatewayStatus(int $status): string
    {
        switch ($status) {
            case 0: return $this->l('Registered, unpaid');
            case 1: return $this->l('Pre-authorized');
            case 2: return $this->l('Authorized and paid');
            case 3: return $this->l('Cancelled');
            case 4: return $this->l('Refunded');
            case 5: return $this->l('Cardholder authentication in progress');
            case 6: return $this->l('Declined');
            default: return $this->l('Unknown gateway status');
        }
    }

    private function canConfigure(): bool
    {
        $employee = $this->context->employee;

        return $employee instanceof Employee && $employee->isLoggedBack() && $this->getPermission('configure', $employee);
    }

    private function canAccessOrder(Order $order, string $action): bool
    {
        $employee = $this->context->employee;

        return $employee instanceof Employee && $employee->isLoggedBack() && $employee->hasAuthOnShop((int) $order->id_shop)
            && !empty(Profile::getProfileAccess((int) $employee->id_profile, (int) Tab::getIdFromClassName('AdminOrders'))[$action]);
    }

    private function configurationLink(): string
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=')) {
            return $this->context->link->getAdminLink('AdminModules', true, ['route' => 'admin_module_configure_action', 'module_name' => $this->name]);
        }

        return $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);
    }

    private function adminToken(string $purpose): string
    {
        $cookie = $this->context->cookie;

        return Key::sign(_COOKIE_KEY_, 'admin', $purpose, (string) $this->context->employee->id, (string) $cookie->session_token);
    }

    private function validAdminToken(string $purpose): bool
    {
        return hash_equals($this->adminToken($purpose), self::post('ctp_token'));
    }

    private static function post(string $key): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
    }
}
