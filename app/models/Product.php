<?php
require_once __DIR__ . '/../../config/db.php';

/** Database reads for the category and deals pages. Not called yet: the pages still use the browser demo catalog. */
final class Product
{
    /** Active products in the given categories; $discountedOnly is for the deals pages. */
    public static function inCategories(array $names, bool $discountedOnly = false): array
    {
        if (!$names) return [];
        $marks = implode(',', array_fill(0, count($names), '?'));
        return db_all(
            "SELECT p.product_id, p.product_name, p.description, p.price, p.discount_percentage, c.category_name,
                    (SELECT pi.image_url FROM product_variants pv JOIN product_images pi ON pi.variant_id = pv.variant_id
                      WHERE pv.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.display_order ASC LIMIT 1) AS image_url
               FROM products p JOIN categories c ON c.category_id = p.category_id
              WHERE p.is_active = 1 AND c.is_active = 1 AND c.category_name IN ($marks)"
              . ($discountedOnly ? ' AND p.discount_percentage > 0' : '') . '
              ORDER BY p.product_name',
            array_values($names)
        );
    }
}
