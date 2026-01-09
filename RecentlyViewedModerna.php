<?php

declare(strict_types=1);

namespace RecentlyViewedModerna;

use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use Thelia\Module\BaseModule;

/**
 * Recently Viewed Moderna Module
 *
 * Provides modern recently viewed products tracking with:
 * - localStorage for guests (handled in frontend JS)
 * - Database persistence for logged-in customers
 * - REST API for sync across devices
 */
class RecentlyViewedModerna extends BaseModule
{
    /** @var string Module translation domain */
    const DOMAIN_NAME = 'recentlyviewedmoderna';

    /** @var int Maximum recently viewed items per customer */
    const MAX_ITEMS_PER_CUSTOMER = 50;

    /**
     * Called when the module is activated.
     * Creates the database table for storing recently viewed products.
     */
    public function postActivation(ConnectionInterface $con = null): void
    {
        $con = $con ?: Propel::getServiceContainer()->getWriteConnection('TheliaMain');

        // Create customer_recently_viewed table if it doesn't exist
        $sql = "CREATE TABLE IF NOT EXISTS `customer_recently_viewed` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `customer_id` INT(11) NOT NULL,
            `product_id` INT(11) NOT NULL,
            `viewed_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `customer_product_unique` (`customer_id`, `product_id`),
            KEY `idx_customer_id` (`customer_id`),
            KEY `idx_product_id` (`product_id`),
            KEY `idx_viewed_at` (`viewed_at`),
            CONSTRAINT `fk_recently_viewed_customer`
                FOREIGN KEY (`customer_id`)
                REFERENCES `customer` (`id`)
                ON DELETE CASCADE
                ON UPDATE CASCADE,
            CONSTRAINT `fk_recently_viewed_product`
                FOREIGN KEY (`product_id`)
                REFERENCES `product` (`id`)
                ON DELETE CASCADE
                ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $con->exec($sql);
    }

    /**
     * Called when the module is deactivated.
     * Optionally clean up resources.
     */
    public function postDeactivation(ConnectionInterface $con = null): void
    {
        // Don't drop the table to preserve data
        // If you want to remove data on deactivation, uncomment:
        // $con = $con ?: Propel::getServiceContainer()->getWriteConnection('TheliaMain');
        // $con->exec("DROP TABLE IF EXISTS `customer_recently_viewed`");
    }
}
