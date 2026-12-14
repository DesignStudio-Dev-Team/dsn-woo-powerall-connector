<?php
namespace DSNWooPowerall;

/**
 * Reads the STIHL promotion Syndified saved for a product, the same way
 * Syndified applies it (Content\Product: stihl_sale_price): promotion price
 * spp, UTC start spsa and end spea, only when the brand has product
 * promotions switched on.
 */
class Stihl_Promotion {
    /**
     * Brand console ID => whether Syndified applies its product promotions.
     *
     * @var array<int, bool>
     */
    private static $brand_promotions = array();

    /**
     * The STIHL promotion that is running or still to come for a product.
     *
     * Variations are skipped: Syndified's promotion belongs to the whole
     * product, and it never applies it to variations either.
     *
     * @param \WC_Product $product
     * @return array{price: float, start: ?int, end: ?int}|null
     */
    public static function find($product) {
        if ($product->is_type(array('variation', 'variable'))) {
            return null;
        }

        $console_id = (string) get_post_meta($product->get_id(), 'console_id', true);
        if ($console_id === '') {
            return null;
        }

        $json = self::read_json(Product_Sync::find_syndified_json_path('Product', $console_id));
        // Syndified uses isset(), so a null spp means no promotion.
        if ($json === null || !isset($json['spp']) || !is_numeric($json['spp']) || floatval($json['spp']) <= 0) {
            return null;
        }

        if (!self::brand_promotions_enabled((int) ($json['brand_id'] ?? 0))) {
            return null;
        }

        $end = self::parse_utc($json['spea'] ?? null);
        if ($end && $end < time()) {
            return null;
        }

        return array(
            'price' => round(floatval($json['spp']), 2),
            'start' => self::parse_utc($json['spsa'] ?? null),
            'end' => $end,
        );
    }

    /**
     * @param int $brand_id
     * @return bool
     */
    private static function brand_promotions_enabled($brand_id) {
        if (!isset(self::$brand_promotions[$brand_id])) {
            $brand = $brand_id ? self::read_json(Product_Sync::find_syndified_json_path('Brand', $brand_id)) : null;
            self::$brand_promotions[$brand_id] = !empty($brand['enable_product_promotions']);
        }

        return self::$brand_promotions[$brand_id];
    }

    /**
     * @param string $path
     * @return array|null
     */
    private static function read_json($path) {
        if (!is_readable($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    /**
     * @param mixed $value UTC date-time string
     * @return int|null
     */
    private static function parse_utc($value) {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return (new \DateTime($value, new \DateTimeZone('UTC')))->getTimestamp();
        } catch (\Exception $e) {
            return null;
        }
    }
}
