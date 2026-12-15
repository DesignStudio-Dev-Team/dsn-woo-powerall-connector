<?php
namespace DSNWooPowerall;

/**
 * Short, readable history of what the connector did (price changes, syncs,
 * orders), shown to the shop owner on the Overview screen. Keeps the newest
 * MAX_ENTRIES events in one option.
 */
class Activity_Log {
    public const OPTION = 'dsn_woo_powerall_activity';
    private const MAX_ENTRIES = 200;

    /**
     * Add an event.
     *
     * @param string $type price|sync|order_sent|order_failed|order_partial
     * @param string $message Already translated, readable sentence
     * @param string $link Optional admin URL for the subject (product or order)
     * @return void
     */
    public static function add($type, $message, $link = '') {
        $entries = self::all();
        array_unshift($entries, array(
            'type' => (string) $type,
            'message' => (string) $message,
            'link' => (string) $link,
            'time' => time(),
        ));

        update_option(self::OPTION, array_slice($entries, 0, self::MAX_ENTRIES), false);
    }

    /**
     * Newest events first.
     *
     * @param int $limit 0 for all
     * @return array<int, array{type:string,message:string,link:string,time:int}>
     */
    public static function all($limit = 0) {
        $entries = get_option(self::OPTION, array());
        $entries = is_array($entries) ? $entries : array();

        return $limit > 0 ? array_slice($entries, 0, $limit) : $entries;
    }

    /**
     * Record a product price change, if the shown price actually changed.
     *
     * @param \WC_Product $product Saved product
     * @param string $regular_from
     * @param string $sale_from
     * @return void
     */
    public static function add_price_change($product, $regular_from, $sale_from) {
        $from = self::shown_price($regular_from, $sale_from);
        $to = self::shown_price((string) $product->get_regular_price('edit'), (string) $product->get_sale_price('edit'));
        if ($from === $to) {
            return;
        }

        $message = sprintf(
            /* translators: 1: product name, 2: old price, 3: new price */
            __('Price of %1$s changed from %2$s to %3$s', 'dsn-woo-powerall'),
            $product->get_name(),
            $from !== '' ? $from : __('no price', 'dsn-woo-powerall'),
            $to !== '' ? $to : __('no price', 'dsn-woo-powerall')
        );

        $edit_id = $product->get_parent_id() ?: $product->get_id();
        self::add('price', $message, (string) get_edit_post_link($edit_id, 'raw'));
    }

    /**
     * Price as a customer sees it: "€52.03 on sale (normally €56.00)" or "€56.00".
     *
     * @param string $regular
     * @param string $sale
     * @return string
     */
    private static function shown_price($regular, $sale) {
        $format = function ($price) {
            return html_entity_decode(wp_strip_all_tags(wc_price($price)), ENT_QUOTES, 'UTF-8');
        };

        if ($sale !== '' && $regular !== '' && floatval($sale) < floatval($regular)) {
            /* translators: 1: sale price, 2: regular price */
            return sprintf(__('%1$s on sale (normally %2$s)', 'dsn-woo-powerall'), $format($sale), $format($regular));
        }
        if ($sale !== '') {
            return $format($sale);
        }

        return $regular !== '' ? $format($regular) : '';
    }
}
