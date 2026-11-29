<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay\PrestaShop;

use Clictopay;
use Module;
use Shop;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Validate;

final class ReconcileCommand extends Command
{
    protected function configure(): void
    {
        $this->setName('clictopay:reconcile')
            ->setDescription('Verify recent ClicToPay payments and place paid orders.')
            ->addOption('shop', null, InputOption::VALUE_REQUIRED, 'Shop ID; defaults to all active shops')
            ->addOption('hours', null, InputOption::VALUE_REQUIRED, 'Maximum payment age, 1 to 168 hours', '24')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum attempts per shop, 1 to 200', '50');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $hours = self::positiveInt($input->getOption('hours'), 168);
        $limit = self::positiveInt($input->getOption('limit'), 200);
        $shopId = self::positiveInt($input->getOption('shop'), 2147483647);
        if (!$hours || !$limit || ($input->getOption('shop') !== null && !$shopId)) {
            $output->writeln('<error>Invalid shop, hours or limit.</error>');

            return 2;
        }
        $module = Module::getInstanceByName('clictopay');
        if (!$module instanceof Clictopay || !$module->id) {
            $output->writeln('<error>ClicToPay is not installed.</error>');

            return 1;
        }
        $shops = $shopId ? [$shopId] : Shop::getShops(true, null, true);
        $exit = 0;
        foreach ($shops as $id) {
            $shop = new Shop((int) $id);
            if (!Validate::isLoadedObject($shop) || !$shop->active) {
                $output->writeln('<error>Shop not found or inactive.</error>');
                $exit = 1;
                continue;
            }
            try {
                $result = (new Payments($module))->reconcile($shop, $hours, $limit);
                $output->writeln(sprintf('Shop %d: checked=%d paid=%d review=%d errors=%d', $id, $result['checked'], $result['paid'], $result['review'], $result['errors']));
                if ($result['review'] || $result['errors']) {
                    $exit = 1;
                }
            } catch (\Throwable $error) {
                Payments::debug($shop, 'console_error');
                $output->writeln(sprintf('<error>Shop %d: reconciliation failed.</error>', $id));
                $exit = 1;
            }
        }

        return $exit;
    }

    private static function positiveInt($value, int $max): ?int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);

        return $number === false ? null : $number;
    }
}
