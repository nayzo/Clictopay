<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

require '/var/www/html/config/config.inc.php';

use Nayzo\Clictopay\Gateway;
use Nayzo\Clictopay\PrestaShop\Payments;
use Nayzo\Clictopay\PrestaShop\Settings;
use Nayzo\Clictopay\PrestaShop\Transactions;
use Nayzo\Clictopay\Transport;

function check($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$action = $argv[1];
$module = Module::getInstanceByName('clictopay');
check($module instanceof Clictopay, 'Module not discovered');
$db = Db::getInstance();
$table = _DB_PREFIX_.'clictopay_transaction';
$config = $db->getValue('SELECT value FROM `'._DB_PREFIX_."configuration` WHERE name = 'CLICTOPAY_SETTINGS'", false);
$tableExists = (bool) $db->getValue("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '".pSQL($table)."'", false);
if ($action === 'removed') {
    check(!$tableExists && !$config && !Module::isInstalled('clictopay'), 'Module uninstall left installed data');
    check(!$db->getValue('SELECT 1 FROM `'._DB_PREFIX_."configuration` WHERE name = 'CONF_CLICTOPAY_FIXED'", false), 'Module uninstall left default payment fees');
    printf("PrestaShop %s / PHP %s: uninstall verified\n", _PS_VERSION_, PHP_VERSION);
    exit;
}

check(Module::isInstalled('clictopay') && $tableExists && $config, 'Module installation or persisted settings missing');
check(strpos((string) base64_decode($config, true), 'FixtureOnly') === false, 'Merchant password stored as plaintext');
foreach (['paymentOptions', 'displayPaymentReturn', 'displayAdminOrder'] as $hook) {
    check($module->isRegisteredInHook($hook), 'Module hook not registered: '.$hook);
}
require _PS_MODULE_DIR_.'clictopay/upgrade/upgrade-2.0.0.php';
$legacyTable = _DB_PREFIX_.'clictopay';
check($db->execute('CREATE TABLE `'.$legacyTable.'` (id_clictopay INT NOT NULL)'), 'Could not stage legacy table');
check(upgrade_module_2_0_0($module), 'Legacy upgrade did not complete');
check(!$db->getValue("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '".pSQL($legacyTable)."'", false), 'Legacy table remained after upgrade');

class FixtureTransport implements Transport
{
    public $status = 2;
    public $amount;
    public $number;
    public $checks = 0;
    public $returnUrl;

    public function post(string $url, array $fields): string
    {
        if ($url === 'https://test.clictopay.com/payment/rest/register.do') {
            check($fields['currency'] === 840 && $fields['amount'] > 0, 'Unexpected payment amount or currency');
            $this->number = $fields['orderNumber'];
            $this->amount = $fields['amount'];
            $this->returnUrl = $fields['returnUrl'];

            return '{"orderId":"fixture-gateway-id","formUrl":"https://test.clictopay.com/pay"}';
        }
        check($url === 'https://test.clictopay.com/payment/rest/getOrderStatusExtended.do' && $fields['orderId'] === 'fixture-gateway-id', 'Lookup must use the stored gateway ID');
        ++$this->checks;

        return json_encode(['OrderStatus' => $this->status, 'amount' => $this->amount, 'Currency' => 840, 'orderNumber' => $this->number]);
    }
}

class FixtureModule extends Clictopay
{
    public $transport;

    public function gateway(Shop $shop): Gateway
    {
        return new Gateway('test', 'fixture', 'fixture', $this->transport);
    }
}

$shop = Context::getContext()->shop;
check(Settings::get('LOGIN', $shop) === 'fixture-login' && Settings::get('CURRENCIES', $shop) === 'TND,USD', 'Shop settings not loaded');
Settings::gateway($shop); // verifies that the saved password decrypts to a non-empty value
check(Settings::isPaidState(Settings::orderState($shop)), 'Paid order state not available');
$transactions = new Transactions();
check($transactions->queue((int) $shop->id, 24, 5) === [], 'New reconciliation queue was not empty');

$module = new FixtureModule();
$module->transport = new FixtureTransport();
$module->transport->number = $number = bin2hex(random_bytes(16));
$module->transport->amount = 999;
$id = $transactions->insert([
    'id_cart' => 987654321, 'id_shop' => (int) $shop->id, 'id_customer' => 1, 'id_currency' => 1,
    'order_number' => $number, 'gateway_order_id' => 'fixture-gateway-id', 'amount_minor' => 1000,
    'currency_iso_numeric' => 840, 'currency_iso' => 'USD', 'mode' => 'test', 'account_key' => Settings::account($shop),
    'cart_fingerprint' => str_repeat('0', 64), 'status' => 'pending',
]);
$payments = new Payments($module);
$result = $payments->reconcile($shop, 24, 5);
check($result === ['checked' => 1, 'paid' => 0, 'review' => 1, 'errors' => 0], 'Mismatched payment should be reported for review');
check($transactions->byId($id)['status'] === 'mismatch', 'Mismatched gateway status should persist');
$module->transport->status = 6;
$result = $payments->reconcile($shop, 24, 5);
check($result === ['checked' => 1, 'paid' => 0, 'review' => 0, 'errors' => 0], 'A declined payment must not place an order');
check($transactions->byId($id)['status'] === 'declined' && $module->transport->checks === 2, 'Unexpected number of gateway lookups');

printf("PrestaShop %s / PHP %s: hooks, settings, storage and mocked reconciliation verified\n", _PS_VERSION_, PHP_VERSION);

$context = Context::getContext();
require_once '/var/www/html/app/AppKernel.php';
$frontKernel = version_compare(_PS_VERSION_, '9.0.0', '>=') ? new FrontKernel('prod', false) : new AppKernel('prod', false);
$frontKernel->boot();
$context->container = $frontKernel->getContainer();
Shop::setContext(Shop::CONTEXT_SHOP, (int) $shop->id);
$_SERVER['HTTPS'] = 'on';
Configuration::updateValue('PS_SSL_ENABLED', 1);
Configuration::updateValue('PS_MAIL_METHOD', 3);
$context->link = new Link('https://', 'https://');
$context->cookie = new Cookie('ps');
$context->currency = new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
check($context->currency->iso_code === 'USD', 'Expected USD as default currency');

$customer = new Customer();
$customer->firstname = 'Test';
$customer->lastname = 'Customer';
$customer->email = 'buyer@example.test';
$customer->passwd = password_hash('LocalFixtureOnly123!', PASSWORD_BCRYPT);
check($customer->add(), 'Could not create a test customer');
$address = new Address();
$address->id_customer = (int) $customer->id;
$address->id_country = (int) Country::getByIso('US');
$address->id_state = (int) State::getIdByIso('NY', $address->id_country);
$address->alias = 'Test address';
$address->firstname = $customer->firstname;
$address->lastname = $customer->lastname;
$address->address1 = '123 Example Street';
$address->city = 'New York';
$address->postcode = '10001';
check($address->add(), 'Could not create a test address');

$product = new Product();
$product->name = [(int) $context->language->id => 'Payment fixture'];
$product->link_rewrite = [(int) $context->language->id => 'payment-fixture'];
$product->id_category_default = (int) Configuration::get('PS_HOME_CATEGORY');
$product->active = 1;
$product->price = 12.34;
$product->is_virtual = 1;
check($product->add(), 'Could not create a test product');
StockAvailable::setQuantity((int) $product->id, 0, 10, (int) $shop->id, false);

$cart = new Cart();
$cart->id_shop = (int) $shop->id;
$cart->id_shop_group = (int) $shop->id_shop_group;
$cart->id_customer = (int) $customer->id;
$cart->id_currency = (int) $context->currency->id;
$cart->id_lang = (int) $context->language->id;
$cart->id_address_delivery = $cart->id_address_invoice = (int) $address->id;
$cart->secure_key = $customer->secure_key;
check($cart->add(), 'Could not create a test cart');
$context->customer = $customer;
$context->cart = $cart;
$customer->logged = true;
$context->cookie->id_customer = (int) $customer->id;
$context->cookie->logged = true;
$context->cookie->passwd = $customer->passwd;
$session = new CustomerSession();
$session->id_customer = (int) $customer->id;
$context->cookie->registerSession($session);
check($cart->updateQty(1, (int) $product->id) === true, 'Could not add the test product to the cart');
check(count($module->hookPaymentOptions(['cart' => $cart])) === 1, 'Payment option not rendered: '.json_encode([
    'active' => $module->active, 'logged' => $customer->isLogged(true), 'currencies' => $module->getCurrency((int) $cart->id_currency),
    'link' => $context->link->getBaseLink((int) $shop->id, true), 'methods' => array_column((array) Module::getPaymentModules(), 'name'),
    'total' => $cart->getOrderTotal(true, Cart::BOTH), 'products' => $cart->nbProducts(),
]));

$module->transport->status = 2;
$start = $payments->start($cart, $context);
check($start === ['status' => 'redirect', 'form_url' => 'https://test.clictopay.com/pay'], 'Payment start did not register and redirect');
parse_str((string) parse_url($module->transport->returnUrl, PHP_URL_QUERY), $returned);
check($returned['attempt'] === $module->transport->number && strlen($returned['key']) === 64, 'Expected signed return link');
$orderCount = static function () use ($db, $cart): int {
    return (int) $db->getValue('SELECT COUNT(*) FROM `'._DB_PREFIX_.'orders` WHERE id_cart = '.(int) $cart->id, false);
};
check($payments->customerReturn($returned['attempt'], 'invalid', $context)['status'] === 'invalid' && $orderCount() === 0, 'Invalid return signed key changed the order');

$result = $payments->reconcile($shop, 24, 5);
check($result === ['checked' => 1, 'paid' => 1, 'review' => 0, 'errors' => 0], 'Reconciliation failed for the valid payment: '.json_encode($result));
$attempt = $transactions->byNumber($returned['attempt'], (int) $shop->id);
$order = new Order((int) $attempt['id_order']);
check($orderCount() === 1 && $order->hasBeenPaid(), 'Expected exactly one paid order');
check($transactions->hasPayment($order->reference, 'fixture-gateway-id'), 'Expected the paid order to store the gateway payment ID');
$checks = $module->transport->checks;
check($payments->customerReturn($returned['attempt'], $returned['key'], $context)['id_order'] === (int) $order->id, 'Valid return did not reuse the reconciled order');
check($orderCount() === 1 && $module->transport->checks === $checks, 'Repeated return triggered another order or API lookup');
$module->transport->status = 4;
$observed = $payments->refresh($attempt, $shop, true);
check($observed['status'] === 'refunded' && $orderCount() === 1, 'Manual status check should observe the refund without placing an order');
check((int) (new Order((int) $order->id))->current_state === Settings::orderState($shop), 'Manual status check changed the paid order');

printf("PrestaShop %s: checkout registration, paid order and return idempotency verified\n", _PS_VERSION_);
