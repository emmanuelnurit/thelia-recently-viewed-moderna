<?php

declare(strict_types=1);

namespace RecentlyViewedModerna\Controller;

use Propel\Runtime\Propel;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Thelia\Core\HttpFoundation\Session\Session;
use Thelia\Core\Security\SecurityContext;
use Thelia\Model\ProductQuery;

/**
 * API Controller for Recently Viewed Products
 *
 * Provides REST endpoints for:
 * - Tracking product views for authenticated customers
 * - Syncing recently viewed items between localStorage and database
 * - Listing recently viewed products
 */
class RecentlyViewedController
{
    private const MAX_ITEMS = 50;

    public function __construct(
        private readonly SecurityContext $securityContext
    ) {
    }

    /**
     * Sync recently viewed items from localStorage with database
     * Merges local items with server items and returns the combined list
     */
    public function sync(Request $request): JsonResponse
    {
        $customer = $this->securityContext->getCustomerUser();

        if (!$customer) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Not authenticated'
            ], 401);
        }

        $customerId = $customer->getId();
        $data = json_decode($request->getContent(), true);
        $localItems = $data['items'] ?? [];

        $con = Propel::getServiceContainer()->getWriteConnection('TheliaMain');

        try {
            $con->beginTransaction();

            // Get existing server items
            $serverItems = $this->getCustomerRecentlyViewedFromDb($customerId, $con);
            $serverProductIds = array_column($serverItems, 'id');

            // Add local items that aren't already on server
            foreach ($localItems as $item) {
                $productId = (int) ($item['id'] ?? 0);
                if ($productId > 0 && !in_array($productId, $serverProductIds)) {
                    // Verify product exists
                    $product = ProductQuery::create()->findPk($productId);
                    if ($product) {
                        $viewedAt = isset($item['viewedAt']) ? date('Y-m-d H:i:s', (int) ($item['viewedAt'] / 1000)) : date('Y-m-d H:i:s');
                        $this->insertOrUpdateRecentlyViewed($customerId, $productId, $viewedAt, $con);
                    }
                }
            }

            // Enforce max items limit
            $this->enforceMaxItems($customerId, $con);

            $con->commit();

            // Get merged items and format for frontend
            $mergedItems = $this->getCustomerRecentlyViewedFromDb($customerId, $con);

            return new JsonResponse([
                'success' => true,
                'items' => $mergedItems
            ]);
        } catch (\Exception $e) {
            $con->rollBack();
            return new JsonResponse([
                'success' => false,
                'error' => 'Sync failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Track a product view for authenticated customer
     */
    public function track(Request $request): JsonResponse
    {
        $customer = $this->securityContext->getCustomerUser();

        if (!$customer) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Not authenticated'
            ], 401);
        }

        $data = json_decode($request->getContent(), true);
        $productId = (int) ($data['product_id'] ?? 0);

        if ($productId <= 0) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Invalid product ID'
            ], 400);
        }

        // Verify product exists
        $product = ProductQuery::create()->findPk($productId);
        if (!$product) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Product not found'
            ], 404);
        }

        $con = Propel::getServiceContainer()->getWriteConnection('TheliaMain');

        try {
            $this->insertOrUpdateRecentlyViewed($customer->getId(), $productId, date('Y-m-d H:i:s'), $con);
            $this->enforceMaxItems($customer->getId(), $con);

            return new JsonResponse([
                'success' => true,
                'message' => 'Product view tracked'
            ]);
        } catch (\Exception $e) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Failed to track view: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get list of recently viewed products for authenticated customer
     */
    public function list(): JsonResponse
    {
        $customer = $this->securityContext->getCustomerUser();

        if (!$customer) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Not authenticated'
            ], 401);
        }

        $con = Propel::getServiceContainer()->getReadConnection('TheliaMain');
        $items = $this->getCustomerRecentlyViewedFromDb($customer->getId(), $con);

        return new JsonResponse([
            'success' => true,
            'items' => $items
        ]);
    }

    /**
     * Insert or update a recently viewed product record
     */
    private function insertOrUpdateRecentlyViewed(int $customerId, int $productId, string $viewedAt, $con): void
    {
        $sql = "INSERT INTO `customer_recently_viewed` (`customer_id`, `product_id`, `viewed_at`)
                VALUES (:customer_id, :product_id, :viewed_at)
                ON DUPLICATE KEY UPDATE `viewed_at` = :viewed_at_update";

        $stmt = $con->prepare($sql);
        $stmt->execute([
            ':customer_id' => $customerId,
            ':product_id' => $productId,
            ':viewed_at' => $viewedAt,
            ':viewed_at_update' => $viewedAt
        ]);
    }

    /**
     * Enforce maximum items limit per customer
     */
    private function enforceMaxItems(int $customerId, $con): void
    {
        // Count current items
        $countSql = "SELECT COUNT(*) as total FROM `customer_recently_viewed` WHERE `customer_id` = :customer_id";
        $countStmt = $con->prepare($countSql);
        $countStmt->execute([':customer_id' => $customerId]);
        $count = (int) $countStmt->fetchColumn();

        if ($count > self::MAX_ITEMS) {
            // Delete oldest items beyond limit
            $deleteCount = $count - self::MAX_ITEMS;
            $deleteSql = "DELETE FROM `customer_recently_viewed`
                          WHERE `customer_id` = :customer_id
                          ORDER BY `viewed_at` ASC
                          LIMIT :delete_count";
            $deleteStmt = $con->prepare($deleteSql);
            $deleteStmt->bindValue(':customer_id', $customerId, \PDO::PARAM_INT);
            $deleteStmt->bindValue(':delete_count', $deleteCount, \PDO::PARAM_INT);
            $deleteStmt->execute();
        }
    }

    /**
     * Get recently viewed products from database with full product data
     */
    private function getCustomerRecentlyViewedFromDb(int $customerId, $con): array
    {
        $sql = "SELECT rv.product_id, rv.viewed_at,
                       p.ref, pi.title, pi.chapo,
                       (SELECT file FROM product_image WHERE product_id = p.id ORDER BY position LIMIT 1) as image
                FROM `customer_recently_viewed` rv
                INNER JOIN `product` p ON rv.product_id = p.id
                LEFT JOIN `product_i18n` pi ON p.id = pi.id AND pi.locale = :locale
                WHERE rv.customer_id = :customer_id
                ORDER BY rv.viewed_at DESC
                LIMIT :limit";

        $stmt = $con->prepare($sql);
        $stmt->bindValue(':customer_id', $customerId, \PDO::PARAM_INT);
        $stmt->bindValue(':locale', $this->getLocale(), \PDO::PARAM_STR);
        $stmt->bindValue(':limit', self::MAX_ITEMS, \PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $items[] = [
                'id' => (string) $row['product_id'],
                'ref' => $row['ref'],
                'title' => $row['title'] ?? '',
                'description' => $row['chapo'] ?? '',
                'image' => $row['image'] ?? null,
                'viewedAt' => strtotime($row['viewed_at']) * 1000 // Convert to JS timestamp
            ];
        }

        return $items;
    }

    /**
     * Get current locale
     */
    private function getLocale(): string
    {
        // Try to get locale from session, fallback to default
        try {
            $session = Session::getSession();
            if ($session) {
                $lang = $session->getLang();
                if ($lang) {
                    return $lang->getLocale();
                }
            }
        } catch (\Exception $e) {
            // Ignore
        }

        return 'en_US';
    }
}
