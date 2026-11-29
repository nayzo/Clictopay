<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay\PrestaShop;

use Db;

final class Transactions
{
    private const TABLE = 'clictopay_transaction';
    private const UNRESOLVED = "'pending','mismatch','cart_changed','conflict'";

    public static function install(): bool
    {
        return Db::getInstance()->execute('CREATE TABLE IF NOT EXISTS '.self::table().' (
            `id_transaction` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_cart` INT UNSIGNED NOT NULL,
            `id_shop` INT UNSIGNED NOT NULL,
            `id_customer` INT UNSIGNED NOT NULL,
            `id_currency` INT UNSIGNED NOT NULL,
            `order_number` VARCHAR(32) NOT NULL,
            `gateway_order_id` VARCHAR(128) DEFAULT NULL,
            `form_url` TEXT DEFAULT NULL,
            `amount_minor` BIGINT UNSIGNED NOT NULL,
            `currency_iso_numeric` SMALLINT UNSIGNED NOT NULL,
            `currency_iso` CHAR(3) NOT NULL,
            `mode` VARCHAR(10) NOT NULL,
            `account_key` CHAR(64) NOT NULL,
            `cart_fingerprint` CHAR(64) NOT NULL,
            `status` VARCHAR(24) NOT NULL,
            `gateway_status` TINYINT UNSIGNED DEFAULT NULL,
            `id_order` INT UNSIGNED DEFAULT NULL,
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            `checked_at` DATETIME DEFAULT NULL,
            PRIMARY KEY (`id_transaction`),
            UNIQUE KEY `order_number` (`order_number`),
            UNIQUE KEY `id_order` (`id_order`),
            KEY `shop_cart` (`id_shop`, `id_cart`, `id_transaction`),
            KEY `reconcile` (`id_shop`, `status`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public static function uninstall(): bool
    {
        return Db::getInstance()->execute('DROP TABLE IF EXISTS '.self::table());
    }

    public function byNumber(string $number, int $shop): ?array
    {
        return $this->row("id_shop = $shop AND order_number = '".pSQL($number)."'");
    }

    public function byId(int $id): ?array
    {
        return $this->row('id_transaction = '.$id);
    }

    public function openForCart(int $cart, int $shop): ?array
    {
        return $this->row("id_shop = $shop AND id_cart = $cart AND status IN ('registering','registration_unknown',".self::UNRESOLVED.",'paid') ORDER BY id_transaction DESC");
    }

    public function byOrder(int $cart, int $shop): ?array
    {
        return $this->row("id_shop = $shop AND id_cart = $cart AND id_order IS NOT NULL ORDER BY id_transaction DESC");
    }

    public function insert(array $data): int
    {
        $db = Db::getInstance();
        if (!$db->insert(self::TABLE, self::escape($data + ['created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]))) {
            throw new \RuntimeException('Could not create payment attempt');
        }

        return (int) $db->Insert_ID();
    }

    public function update(int $id, array $data): void
    {
        if (!Db::getInstance()->update(self::TABLE, self::escape($data + ['updated_at' => gmdate('Y-m-d H:i:s')]), 'id_transaction = '.$id, 0, true)) {
            throw new \RuntimeException('Could not update payment attempt');
        }
    }

    public function queue(int $shop, int $hours, int $limit): array
    {
        $since = gmdate('Y-m-d H:i:s', time() - $hours * 3600);
        $rows = Db::getInstance()->executeS('SELECT * FROM '.self::table()
            ." WHERE id_shop = $shop AND status IN (".self::UNRESOLVED.") AND created_at >= '$since'"
            .' AND gateway_order_id IS NOT NULL ORDER BY checked_at, id_transaction LIMIT '.$limit, true, false);
        if (!is_array($rows)) {
            throw new \RuntimeException('Could not read reconciliation queue');
        }

        return $rows;
    }

    public function existingOrder(int $cart): ?array
    {
        $row = Db::getInstance()->getRow('SELECT id_order, id_shop, module, reference FROM `'
            ._DB_PREFIX_.'orders` WHERE id_cart = '.$cart.' ORDER BY id_order', false);

        return is_array($row) ? $row : null;
    }

    public function hasPayment(string $reference, string $gatewayId): bool
    {
        return (bool) Db::getInstance()->getValue('SELECT 1 FROM `'._DB_PREFIX_.'order_payment`'
            ." WHERE order_reference = '".pSQL($reference)."' AND transaction_id = '".pSQL($gatewayId)."'", false);
    }

    public function locked(int $shop, int $cart, callable $run)
    {
        // A session-level lock lets PrestaShop handle its own writes and hooks.
        $name = 'ctp:'.substr(hash('sha256', _DB_NAME_.':'._DB_PREFIX_.':'.$shop.':'.$cart), 0, 48);
        $db = Db::getInstance();
        if ((string) $db->getValue("SELECT GET_LOCK('$name', 2)", false) !== '1') {
            throw new \RuntimeException('Payment attempt is busy');
        }

        try {
            return $run();
        } finally {
            $db->getValue("SELECT RELEASE_LOCK('$name')", false);
        }
    }

    private function row(string $where): ?array
    {
        $row = Db::getInstance()->getRow('SELECT * FROM '.self::table().' WHERE '.$where, false);

        return is_array($row) ? $row : null;
    }

    private static function escape(array $data): array
    {
        return array_map(static function ($value) {
            return is_string($value) ? pSQL($value, true) : $value;
        }, $data);
    }

    private static function table(): string
    {
        return '`'._DB_PREFIX_.self::TABLE.'`';
    }
}
