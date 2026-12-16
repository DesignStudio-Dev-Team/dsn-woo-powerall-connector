<?php
namespace DSNWooPowerall;

/**
 * Shop-owner screens: Overview, Products and Orders, plus the header and
 * navigation shared by every PowerAll admin screen.
 */
class Admin_Dashboard {
    public const PAGE_OVERVIEW = 'dsn-woo-powerall';
    public const PAGE_PRODUCTS = 'dsn-woo-powerall-products';
    public const PAGE_ORDERS = 'dsn-woo-powerall-orders';
    public const PAGE_SETTINGS = 'dsn-woo-powerall-settings';
    public const PAGE_TOOLS = 'dsn-woo-powerall-tools';
    public const PAGE_LOGS = 'dsn-woo-powerall-logs';

    private const DAILY_SYNC_HOOK = 'dsn_woo_powerall_daily_sync';
    private const DAILY_SYNC_LAST_STATUS_OPTION = 'dsn_woo_powerall_daily_sync_last_status';
    private const PAID_STATUSES = array('processing', 'completed');
    private const ORDER_DAYS = 60;
    private const PER_PAGE = 25;

    /**
     * Promotion price per Syndified console ID, read once per request.
     *
     * @var array<string, float|null>
     */
    private $stihl_promo_cache = array();

    /**
     * Admin URL of one of the plugin's screens.
     *
     * @param string $page One of the PAGE_* constants
     * @param array $args Extra query arguments
     * @return string
     */
    public static function url($page, array $args = array()) {
        return add_query_arg(array_merge(array('page' => $page), $args), admin_url('admin.php'));
    }

    /**
     * Title, navigation and notices at the top of every PowerAll screen.
     *
     * @param string $active Page constant of the current screen
     * @param string $title Screen title
     * @return void
     */
    public static function render_header($active, $title) {
        $main = array(
            self::PAGE_OVERVIEW => __('Overview', 'dsn-woo-powerall'),
            self::PAGE_PRODUCTS => __('Products', 'dsn-woo-powerall'),
            self::PAGE_ORDERS => __('Orders', 'dsn-woo-powerall'),
            self::PAGE_SETTINGS => __('Settings', 'dsn-woo-powerall'),
        );
        $advanced = array(
            self::PAGE_TOOLS => __('Advanced tools', 'dsn-woo-powerall'),
            self::PAGE_LOGS => __('Technical log', 'dsn-woo-powerall'),
        );
        ?>
        <div class="dsnp-header">
            <h1 class="dsnp-title"><span class="dashicons dashicons-update"></span> <?php echo esc_html($title); ?></h1>
            <nav class="dsnp-nav" aria-label="<?php esc_attr_e('PowerAll', 'dsn-woo-powerall'); ?>">
                <?php foreach ($main as $page => $label) : ?>
                    <a href="<?php echo esc_url(self::url($page)); ?>" class="dsnp-nav__item<?php echo $active === $page ? ' is-active' : ''; ?>"<?php echo $active === $page ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
                <span class="dsnp-nav__spacer"></span>
                <?php foreach ($advanced as $page => $label) : ?>
                    <a href="<?php echo esc_url(self::url($page)); ?>" class="dsnp-nav__item dsnp-nav__item--minor<?php echo $active === $page ? ' is-active' : ''; ?>"<?php echo $active === $page ? ' aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </nav>
            <hr class="wp-header-end">
        </div>
        <?php
    }

    /* ------------------------------------------------------------------ */
    /* Overview                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * @return void
     */
    public function render_overview_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $connected = get_option('dsn_woo_powerall_tenant_name') && get_option('dsn_woo_powerall_token');
        $sync = $this->get_last_sync();
        $next_sync = wp_next_scheduled(self::DAILY_SYNC_HOOK);
        $orders = $this->get_order_counts();
        $products = $this->get_product_counts();
        $issues = $this->get_issues($connected, $sync, $orders, $products);
        ?>
        <div class="wrap dsnp">
            <?php self::render_header(self::PAGE_OVERVIEW, __('PowerAll', 'dsn-woo-powerall')); ?>

            <?php if (!$connected) : ?>
                <div class="dsnp-status dsnp-status--bad">
                    <span class="dashicons dashicons-dismiss"></span>
                    <div>
                        <strong><?php esc_html_e('The shop is not connected to PowerAll', 'dsn-woo-powerall'); ?></strong>
                        <p><?php esc_html_e('Prices, stock and orders are not being exchanged with PowerAll.', 'dsn-woo-powerall'); ?>
                            <a href="<?php echo esc_url(self::url(self::PAGE_SETTINGS) . '#connection'); ?>"><?php esc_html_e('Enter the connection details', 'dsn-woo-powerall'); ?></a></p>
                    </div>
                </div>
            <?php elseif (empty($issues)) : ?>
                <div class="dsnp-status dsnp-status--good">
                    <span class="dashicons dashicons-yes-alt"></span>
                    <div>
                        <strong><?php esc_html_e('Everything is working', 'dsn-woo-powerall'); ?></strong>
                        <p><?php esc_html_e('Prices and stock are kept up to date from PowerAll, and paid orders are sent to PowerAll.', 'dsn-woo-powerall'); ?></p>
                    </div>
                </div>
            <?php else : ?>
                <div class="dsnp-status dsnp-status--warn">
                    <span class="dashicons dashicons-warning"></span>
                    <div>
                        <strong><?php
                            echo esc_html(sprintf(
                                /* translators: %d: number of issues */
                                _n('%d thing needs your attention', '%d things need your attention', count($issues), 'dsn-woo-powerall'),
                                count($issues)
                            ));
                        ?></strong>
                        <ul>
                            <?php foreach ($issues as $issue) : ?>
                                <li><?php echo esc_html($issue['text']); ?> <a href="<?php echo esc_url($issue['url']); ?>"><?php echo esc_html($issue['action']); ?></a></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <div class="dsnp-cards">
                <section class="dsnp-card">
                    <h2><?php esc_html_e('Product updates', 'dsn-woo-powerall'); ?></h2>
                    <p class="dsnp-card__lead"><?php esc_html_e('Prices and stock are copied from PowerAll every night.', 'dsn-woo-powerall'); ?></p>
                    <dl class="dsnp-facts">
                        <dt><?php esc_html_e('Last update', 'dsn-woo-powerall'); ?></dt>
                        <dd><?php echo $sync ? esc_html(self::when($sync['time'])) : esc_html__('Not run yet', 'dsn-woo-powerall'); ?></dd>
                        <?php if ($sync) : ?>
                            <dt><?php esc_html_e('Result', 'dsn-woo-powerall'); ?></dt>
                            <dd><?php
                                echo esc_html(sprintf(
                                    /* translators: 1: products checked, 2: products changed */
                                    __('%1$s products checked, %2$s changed', 'dsn-woo-powerall'),
                                    number_format_i18n($sync['processed']),
                                    number_format_i18n($sync['updated'])
                                ));
                            ?></dd>
                        <?php endif; ?>
                        <dt><?php esc_html_e('Next update', 'dsn-woo-powerall'); ?></dt>
                        <dd><?php
                            if (!$next_sync) {
                                esc_html_e('Not scheduled', 'dsn-woo-powerall');
                            } elseif ($next_sync < time() - HOUR_IN_SECONDS) {
                                echo '<span class="dsnp-text-warn">' . esc_html__('Overdue', 'dsn-woo-powerall') . '</span>';
                            } else {
                                echo esc_html(self::when($next_sync));
                            }
                        ?></dd>
                    </dl>
                    <p class="dsnp-card__actions">
                        <a class="button button-primary" href="<?php echo esc_url(self::url(self::PAGE_TOOLS, array('view' => 'sync-progress', 'start' => 1))); ?>"><?php esc_html_e('Update now', 'dsn-woo-powerall'); ?></a>
                    </p>
                </section>

                <section class="dsnp-card">
                    <h2><?php esc_html_e('Orders', 'dsn-woo-powerall'); ?></h2>
                    <p class="dsnp-card__lead"><?php esc_html_e('Paid web shop orders are sent to PowerAll automatically.', 'dsn-woo-powerall'); ?></p>
                    <dl class="dsnp-facts">
                        <dt><?php esc_html_e('Sent in the last 30 days', 'dsn-woo-powerall'); ?></dt>
                        <dd><?php echo esc_html(number_format_i18n($orders['sent'])); ?></dd>
                        <dt><?php esc_html_e('Need attention', 'dsn-woo-powerall'); ?></dt>
                        <dd class="<?php echo $orders['attention'] ? 'dsnp-text-warn' : ''; ?>"><?php echo esc_html(number_format_i18n($orders['attention'])); ?></dd>
                    </dl>
                    <p class="dsnp-card__actions">
                        <a class="button" href="<?php echo esc_url(self::url(self::PAGE_ORDERS)); ?>"><?php esc_html_e('View orders', 'dsn-woo-powerall'); ?></a>
                    </p>
                </section>

                <section class="dsnp-card">
                    <h2><?php esc_html_e('Products', 'dsn-woo-powerall'); ?></h2>
                    <p class="dsnp-card__lead"><?php esc_html_e('Products are linked to PowerAll by their product code (SKU).', 'dsn-woo-powerall'); ?></p>
                    <dl class="dsnp-facts">
                        <dt><?php esc_html_e('Linked to PowerAll', 'dsn-woo-powerall'); ?></dt>
                        <dd><?php echo esc_html(number_format_i18n($products['linked'])); ?></dd>
                        <dt><?php esc_html_e('For sale but not found in PowerAll', 'dsn-woo-powerall'); ?></dt>
                        <dd><?php echo esc_html(number_format_i18n($products['missing'])); ?></dd>
                        <dt><?php esc_html_e('Could not be updated', 'dsn-woo-powerall'); ?></dt>
                        <dd class="<?php echo $products['failed'] ? 'dsnp-text-warn' : ''; ?>"><?php echo esc_html(number_format_i18n($products['failed'])); ?></dd>
                    </dl>
                    <p class="dsnp-card__actions">
                        <a class="button" href="<?php echo esc_url(self::url(self::PAGE_PRODUCTS)); ?>"><?php esc_html_e('View products', 'dsn-woo-powerall'); ?></a>
                    </p>
                </section>

                <section class="dsnp-card">
                    <h2><?php esc_html_e('Prices', 'dsn-woo-powerall'); ?></h2>
                    <p class="dsnp-card__lead"><?php echo esc_html(self::describe_price_mode()); ?></p>
                    <p class="dsnp-card__actions">
                        <a class="button" href="<?php echo esc_url(self::url(self::PAGE_SETTINGS) . '#prices'); ?>"><?php esc_html_e('Change price settings', 'dsn-woo-powerall'); ?></a>
                    </p>
                </section>
            </div>

            <section class="dsnp-panel">
                <h2><?php esc_html_e('Recent activity', 'dsn-woo-powerall'); ?></h2>
                <?php $this->render_activity(Activity_Log::all(25)); ?>
            </section>
        </div>
        <?php
    }

    /**
     * One sentence describing where shop prices come from.
     *
     * @return string
     */
    public static function describe_price_mode() {
        if (!get_option('dsn_woo_powerall_use_sale_price', '1')) {
            return __('Prices are not taken from PowerAll. You set them yourself in WooCommerce.', 'dsn-woo-powerall');
        }
        if (Product_Sync::ignores_stihl_promotions()) {
            return __('You set prices in PowerAll. A PowerAll promotion price (actieprijs) comes first; products without one get the STIHL promotion while it runs.', 'dsn-woo-powerall');
        }

        return __('Prices come from PowerAll. STIHL promotions set the sale price of the products they apply to. Products not from Syndified get their sale price from the PowerAll actieprijs.', 'dsn-woo-powerall');
    }

    /**
     * @param array $entries Activity_Log entries
     * @return void
     */
    private function render_activity(array $entries) {
        if (empty($entries)) {
            echo '<p class="dsnp-muted">' . esc_html__('Nothing has happened yet. Price changes, product updates and orders sent to PowerAll will be listed here.', 'dsn-woo-powerall') . '</p>';
            return;
        }

        $icons = array(
            'price' => 'tag',
            'sync' => 'update',
            'order_sent' => 'yes-alt',
            'order_partial' => 'warning',
            'order_failed' => 'warning',
        );
        ?>
        <ul class="dsnp-activity">
            <?php foreach ($entries as $entry) :
                $type = $entry['type'] ?? '';
                $is_problem = in_array($type, array('order_failed', 'order_partial'), true);
                ?>
                <li class="<?php echo $is_problem ? 'is-problem' : ''; ?>">
                    <span class="dashicons dashicons-<?php echo esc_attr($icons[$type] ?? 'marker'); ?>"></span>
                    <span class="dsnp-activity__text">
                        <?php if (!empty($entry['link'])) : ?>
                            <a href="<?php echo esc_url($entry['link']); ?>"><?php echo esc_html($entry['message']); ?></a>
                        <?php else : ?>
                            <?php echo esc_html($entry['message']); ?>
                        <?php endif; ?>
                    </span>
                    <time class="dsnp-muted"><?php echo esc_html(self::ago((int) ($entry['time'] ?? 0))); ?></time>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php
    }

    /**
     * Most recently finished product sync, daily or manual.
     *
     * @return array{time:int,processed:int,updated:int,failed:int,status:string}|null
     */
    private function get_last_sync() {
        $latest = null;
        foreach (array(Product_Sync::CRON_SYNC_STATE_OPTION, Product_Sync::MANUAL_SYNC_STATE_OPTION) as $option) {
            $state = get_option($option, array());
            if (!is_array($state) || ($state['status'] ?? '') !== 'completed' || empty($state['completed_at'])) {
                continue;
            }

            $time = self::local_mysql_to_timestamp($state['completed_at']);
            if (!$latest || $time > $latest['time']) {
                $latest = array(
                    'time' => $time,
                    'processed' => (int) ($state['processed'] ?? 0),
                    'updated' => (int) ($state['updated'] ?? 0),
                    'failed' => (int) ($state['failed'] ?? 0),
                    'status' => 'completed',
                );
            }
        }

        return $latest;
    }

    /**
     * @return array{sent:int,attention:int}
     */
    private function get_order_counts() {
        $recent = wc_get_orders(array(
            'type' => 'shop_order',
            'limit' => -1,
            'return' => 'ids',
            'date_created' => '>' . (time() - 30 * DAY_IN_SECONDS),
        ));

        $sent = 0;
        foreach ($recent as $order_id) {
            $order = wc_get_order($order_id);
            if ($order && $order->get_meta('_powerall_order_id')) {
                $sent++;
            }
        }

        return array(
            'sent' => $sent,
            'attention' => count($this->get_orders_needing_attention()),
        );
    }

    /**
     * @return array{linked:int,missing:int,failed:int}
     */
    private function get_product_counts() {
        global $wpdb;

        $linked = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_status = 'publish'
            WHERE pm.meta_key = '_dsn_powerall_last_sync_at'"
        );
        $failed = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_status = 'publish'
            WHERE pm.meta_key = '_dsn_powerall_last_sync_result' AND pm.meta_value = 'failed'"
        );

        return array(
            'linked' => $linked,
            'missing' => count($this->get_missing_product_ids()),
            'failed' => $failed,
        );
    }

    /**
     * Things the shop owner should act on.
     *
     * @return array<int, array{text:string,action:string,url:string}>
     */
    private function get_issues($connected, $sync, array $orders, array $products) {
        if (!$connected) {
            return array();
        }

        $issues = array();

        if ($orders['attention'] > 0) {
            $issues[] = array(
                'text' => sprintf(
                    /* translators: %d: number of orders */
                    _n('%d paid order is not (completely) in PowerAll.', '%d paid orders are not (completely) in PowerAll.', $orders['attention'], 'dsn-woo-powerall'),
                    $orders['attention']
                ),
                'action' => __('View orders', 'dsn-woo-powerall'),
                'url' => self::url(self::PAGE_ORDERS),
            );
        }

        $daily = get_option(self::DAILY_SYNC_LAST_STATUS_OPTION, array());
        if (is_array($daily) && ($daily['status'] ?? '') === 'error') {
            $issues[] = array(
                'text' => __('The last nightly product update failed.', 'dsn-woo-powerall'),
                'action' => __('Try again now', 'dsn-woo-powerall'),
                'url' => self::url(self::PAGE_TOOLS, array('view' => 'sync-progress', 'start' => 1)),
            );
        } elseif (!$sync || $sync['time'] < time() - 36 * HOUR_IN_SECONDS) {
            $issues[] = array(
                'text' => __('Prices and stock have not been updated from PowerAll in the last day and a half.', 'dsn-woo-powerall'),
                'action' => __('Update now', 'dsn-woo-powerall'),
                'url' => self::url(self::PAGE_TOOLS, array('view' => 'sync-progress', 'start' => 1)),
            );
        }

        if ($products['failed'] > 0) {
            $issues[] = array(
                'text' => sprintf(
                    /* translators: %d: number of products */
                    _n('%d product could not be updated from PowerAll.', '%d products could not be updated from PowerAll.', $products['failed'], 'dsn-woo-powerall'),
                    $products['failed']
                ),
                'action' => __('View products', 'dsn-woo-powerall'),
                'url' => self::url(self::PAGE_PRODUCTS, array('show' => 'problems')),
            );
        }

        return $issues;
    }

    /* ------------------------------------------------------------------ */
    /* Products                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * @return void
     */
    public function render_products_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $views = array(
            'linked' => __('Linked to PowerAll', 'dsn-woo-powerall'),
            'on_sale' => __('On sale', 'dsn-woo-powerall'),
            'missing' => __('Not found in PowerAll', 'dsn-woo-powerall'),
            'problems' => __('Could not be updated', 'dsn-woo-powerall'),
        );
        $view = isset($_GET['show']) ? sanitize_key(wp_unslash($_GET['show'])) : 'linked';
        $view = isset($views[$view]) ? $view : 'linked';
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $paged = max(1, absint($_GET['paged'] ?? 1));

        $query = $this->query_products($view, $search, $paged);
        ?>
        <div class="wrap dsnp">
            <?php self::render_header(self::PAGE_PRODUCTS, __('Products', 'dsn-woo-powerall')); ?>

            <p class="dsnp-intro"><?php echo esc_html($this->describe_product_view($view)); ?></p>

            <div class="dsnp-toolbar">
                <ul class="subsubsub dsnp-views">
                    <?php foreach ($views as $key => $label) : ?>
                        <li><a href="<?php echo esc_url(self::url(self::PAGE_PRODUCTS, array('show' => $key))); ?>" class="<?php echo $view === $key ? 'current' : ''; ?>"><?php echo esc_html($label); ?></a></li>
                    <?php endforeach; ?>
                </ul>
                <form method="get" class="dsnp-search">
                    <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE_PRODUCTS); ?>">
                    <input type="hidden" name="show" value="<?php echo esc_attr($view); ?>">
                    <label class="screen-reader-text" for="dsnp-product-search"><?php esc_html_e('Search products', 'dsn-woo-powerall'); ?></label>
                    <input type="search" id="dsnp-product-search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Name or product code', 'dsn-woo-powerall'); ?>">
                    <button class="button"><?php esc_html_e('Search', 'dsn-woo-powerall'); ?></button>
                </form>
            </div>

            <table class="widefat striped dsnp-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Product', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Price in the shop', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Sale price comes from', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Stock', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Last update from PowerAll', 'dsn-woo-powerall'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($query['ids'])) : ?>
                        <tr><td colspan="5" class="dsnp-muted"><?php esc_html_e('No products found.', 'dsn-woo-powerall'); ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ($query['ids'] as $product_id) :
                        $product = wc_get_product($product_id);
                        if (!$product) {
                            continue;
                        }
                        $this->render_product_row($product, $view);
                    endforeach; ?>
                </tbody>
            </table>

            <?php $this->render_pagination($query['total'], $paged, array('page' => self::PAGE_PRODUCTS, 'show' => $view, 's' => $search)); ?>
        </div>
        <?php
    }

    /**
     * @param string $view
     * @return string
     */
    private function describe_product_view($view) {
        switch ($view) {
            case 'on_sale':
                return __('Products linked to PowerAll that currently have a sale price, and where that sale price comes from.', 'dsn-woo-powerall');
            case 'missing':
                return __('Products you sell in the shop whose product code (SKU) does not exist in PowerAll. Their price and stock are not updated, and they are left out when an order is sent to PowerAll. Fix this by giving the product its PowerAll product code as SKU. Products that are not in PowerAll on purpose, such as gift vouchers, can stay on this list. This list is refreshed during the nightly update.', 'dsn-woo-powerall');
            case 'problems':
                return __('Products that PowerAll knows about, but that could not be updated during the last product update. Open a product to see what went wrong.', 'dsn-woo-powerall');
            default:
                return __('Products whose price and stock are kept up to date from PowerAll.', 'dsn-woo-powerall');
        }
    }

    /**
     * @param string $view
     * @param string $search
     * @param int $paged
     * @return array{ids:int[],total:int}
     */
    private function query_products($view, $search, $paged) {
        $args = array(
            'post_type' => array('product', 'product_variation'),
            'post_status' => 'publish',
            'posts_per_page' => self::PER_PAGE,
            'paged' => $paged,
            'orderby' => 'title',
            'order' => 'ASC',
            'fields' => 'ids',
        );

        switch ($view) {
            case 'missing':
                $args['post__in'] = $this->get_missing_product_ids() ?: array(0);
                break;
            case 'problems':
                $args['meta_query'] = array(array('key' => '_dsn_powerall_last_sync_result', 'value' => 'failed'));
                break;
            case 'on_sale':
                $args['meta_query'] = array(
                    array('key' => '_dsn_powerall_last_sync_at', 'compare' => 'EXISTS'),
                    array('key' => '_sale_price', 'value' => '', 'compare' => '!='),
                );
                break;
            default:
                $args['meta_query'] = array(array('key' => '_dsn_powerall_last_sync_at', 'compare' => 'EXISTS'));
        }

        if ($search !== '') {
            $matches = $this->search_product_ids($search);
            $args['post__in'] = isset($args['post__in'])
                ? (array_values(array_intersect($args['post__in'], $matches)) ?: array(0))
                : ($matches ?: array(0));
        }

        $query = new \WP_Query($args);

        return array(
            'ids' => array_map('intval', $query->posts),
            'total' => (int) $query->found_posts,
        );
    }

    /**
     * Products and variations whose name or SKU contains the search text.
     *
     * @param string $search
     * @return int[]
     */
    private function search_product_ids($search) {
        global $wpdb;
        $like = '%' . $wpdb->esc_like($search) . '%';

        return array_map('intval', $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} sku ON sku.post_id = p.ID AND sku.meta_key = '_sku'
            WHERE p.post_type IN ('product', 'product_variation')
            AND (p.post_title LIKE %s OR sku.meta_value LIKE %s)
            LIMIT 500",
            $like,
            $like
        )));
    }

    /**
     * Products for sale that the last nightly check did not find in PowerAll.
     *
     * @return int[]
     */
    private function get_missing_product_ids() {
        $known = get_option(Missing_Products_Check::KNOWN_OPTION, array());

        return is_array($known) ? array_map('intval', array_keys($known)) : array();
    }

    /**
     * @param \WC_Product $product
     * @param string $view
     * @return void
     */
    private function render_product_row($product, $view) {
        $edit_id = $product->get_parent_id() ?: $product->get_id();
        $sku = (string) $product->get_sku();
        $regular = (string) $product->get_regular_price('edit');
        $sale = (string) $product->get_sale_price('edit');
        $result = (string) $product->get_meta('_dsn_powerall_last_sync_result');
        $synced_at = (int) $product->get_meta('_dsn_powerall_last_sync_at');
        ?>
        <tr>
            <td>
                <a class="dsnp-strong" href="<?php echo esc_url(get_edit_post_link($edit_id)); ?>"><?php echo esc_html($product->get_name()); ?></a>
                <div class="dsnp-muted"><?php
                    echo $sku !== ''
                        ? esc_html(sprintf(__('Product code: %s', 'dsn-woo-powerall'), $sku))
                        : esc_html__('No product code (SKU)', 'dsn-woo-powerall');
                ?></div>
            </td>
            <td><?php echo wp_kses_post($this->format_shop_price($regular, $sale)); ?></td>
            <td><?php echo esc_html($this->describe_sale_source($product, $sale)); ?></td>
            <td><?php echo esc_html($this->describe_stock($product)); ?></td>
            <td>
                <?php if ($view === 'missing') : ?>
                    <span class="dsnp-badge dsnp-badge--warn"><?php esc_html_e('Not found in PowerAll', 'dsn-woo-powerall'); ?></span>
                <?php elseif ($result === 'failed') : ?>
                    <span class="dsnp-badge dsnp-badge--bad"><?php esc_html_e('Problem', 'dsn-woo-powerall'); ?></span>
                    <div class="dsnp-muted"><?php echo esc_html((string) $product->get_meta('_dsn_powerall_last_sync_message')); ?></div>
                <?php elseif ($synced_at) : ?>
                    <?php echo esc_html(self::ago($synced_at)); ?>
                    <div class="dsnp-muted"><?php echo $result === 'updated' ? esc_html__('Price or stock changed', 'dsn-woo-powerall') : esc_html__('No changes', 'dsn-woo-powerall'); ?></div>
                <?php else : ?>
                    <span class="dsnp-muted"><?php esc_html_e('Never', 'dsn-woo-powerall'); ?></span>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    /**
     * @param string $regular
     * @param string $sale
     * @return string HTML
     */
    private function format_shop_price($regular, $sale) {
        if ($sale !== '' && $regular !== '' && floatval($sale) < floatval($regular)) {
            return '<del>' . wc_price($regular) . '</del> <ins>' . wc_price($sale) . '</ins>';
        }
        if ($regular !== '') {
            return wc_price($regular);
        }

        return '<span class="dsnp-muted">' . esc_html__('No price', 'dsn-woo-powerall') . '</span>';
    }

    /**
     * Where a product's sale price came from, in the owner's terms.
     *
     * @param \WC_Product $product
     * @param string $sale
     * @return string
     */
    private function describe_sale_source($product, $sale) {
        if ($sale === '') {
            return '—';
        }

        $stihl_price = $this->get_stihl_promo_price($product);
        if ($stihl_price !== null && abs($stihl_price - floatval($sale)) < 0.01) {
            $until = $product->get_date_on_sale_to('edit');
            return $until
                /* translators: %s: date */
                ? sprintf(__('STIHL promotion, until %s', 'dsn-woo-powerall'), wc_format_datetime($until))
                : __('STIHL promotion', 'dsn-woo-powerall');
        }

        $snapshot = json_decode((string) $product->get_meta('_dsn_powerall_last_sync_snapshot'), true);
        $from_powerall = is_array($snapshot)
            && is_numeric($snapshot['applied_price'] ?? null)
            && abs(floatval($snapshot['applied_price']) - floatval($sale)) < 0.01;
        if ($from_powerall && floatval($snapshot['promotional_price'] ?? 0) > 0) {
            return __('PowerAll promotion price (actieprijs)', 'dsn-woo-powerall');
        }
        if ($from_powerall) {
            return __('PowerAll price, lower than the normal price', 'dsn-woo-powerall');
        }

        return __('Set in WooCommerce', 'dsn-woo-powerall');
    }

    /**
     * STIHL promotion price Syndified has for this product, if any.
     *
     * @param \WC_Product $product
     * @return float|null
     */
    private function get_stihl_promo_price($product) {
        $console_id = (string) get_post_meta($product->get_parent_id() ?: $product->get_id(), 'console_id', true);
        if ($console_id === '') {
            return null;
        }

        if (!array_key_exists($console_id, $this->stihl_promo_cache)) {
            $price = null;
            $path = Product_Sync::find_syndified_json_path('Product', $console_id);
            if (is_readable($path)) {
                $json = json_decode((string) file_get_contents($path), true);
                if (is_array($json) && isset($json['spp']) && $json['spp'] !== '') {
                    $price = floatval($json['spp']);
                }
            }
            $this->stihl_promo_cache[$console_id] = $price;
        }

        return $this->stihl_promo_cache[$console_id];
    }

    /**
     * @param \WC_Product $product
     * @return string
     */
    private function describe_stock($product) {
        if (!$product->managing_stock()) {
            return $product->is_in_stock() ? __('In stock', 'dsn-woo-powerall') : __('Out of stock', 'dsn-woo-powerall');
        }

        $quantity = (float) $product->get_stock_quantity();

        return $quantity > 0
            /* translators: %s: quantity */
            ? sprintf(__('%s in stock', 'dsn-woo-powerall'), wc_stock_amount($quantity))
            : __('Out of stock', 'dsn-woo-powerall');
    }

    /* ------------------------------------------------------------------ */
    /* Orders                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Send one order to PowerAll from the Orders screen, then come back to it.
     * Runs on the screen's load hook, before any output.
     *
     * @return void
     */
    public function handle_order_actions() {
        if (!isset($_POST['dsnp_send_order']) || !current_user_can('manage_options')) {
            return;
        }

        $order_id = absint($_POST['dsnp_send_order']);
        check_admin_referer('dsnp_send_order_' . $order_id);

        $order = wc_get_order($order_id);
        $notice = 'send_failed';
        if ($order && !$order->get_meta('_powerall_order_id')) {
            $order_sync = new Order_Sync(new API_Handler(), new Sync_Notifier());
            $order_sync->handle_resend_order_action($order);
            $order = wc_get_order($order_id);
            $notice = $order && $order->get_meta('_powerall_order_id') ? 'sent' : 'send_failed';
        }

        wp_safe_redirect(add_query_arg(array('notice' => $notice, 'order' => $order_id), wp_get_referer() ?: self::url(self::PAGE_ORDERS)));
        exit;
    }

    /**
     * @return void
     */
    public function render_orders_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $attention = $this->get_orders_needing_attention();
        $default_view = empty($attention) ? 'all' : 'attention';
        $view = isset($_GET['show']) ? sanitize_key(wp_unslash($_GET['show'])) : $default_view;
        $view = in_array($view, array('attention', 'all'), true) ? $view : $default_view;
        $paged = max(1, absint($_GET['paged'] ?? 1));

        if ($view === 'attention') {
            $total = count($attention);
            $orders = array_slice($attention, ($paged - 1) * self::PER_PAGE, self::PER_PAGE);
        } else {
            $result = wc_get_orders(array(
                'type' => 'shop_order',
                'limit' => self::PER_PAGE,
                'paged' => $paged,
                'paginate' => true,
                'orderby' => 'date',
                'order' => 'DESC',
                'date_created' => '>' . (time() - self::ORDER_DAYS * DAY_IN_SECONDS),
            ));
            $total = (int) $result->total;
            $orders = $result->orders;
        }
        ?>
        <div class="wrap dsnp">
            <?php self::render_header(self::PAGE_ORDERS, __('Orders', 'dsn-woo-powerall')); ?>
            <?php $this->render_order_notice(); ?>

            <p class="dsnp-intro"><?php esc_html_e('Web shop orders are sent to PowerAll as soon as they are paid. Orders you create yourself in WooCommerce are not sent automatically.', 'dsn-woo-powerall'); ?></p>

            <ul class="subsubsub dsnp-views">
                <li><a href="<?php echo esc_url(self::url(self::PAGE_ORDERS, array('show' => 'attention'))); ?>" class="<?php echo $view === 'attention' ? 'current' : ''; ?>"><?php esc_html_e('Need attention', 'dsn-woo-powerall'); ?> <span class="count">(<?php echo esc_html(number_format_i18n(count($attention))); ?>)</span></a></li>
                <li><a href="<?php echo esc_url(self::url(self::PAGE_ORDERS, array('show' => 'all'))); ?>" class="<?php echo $view === 'all' ? 'current' : ''; ?>"><?php
                    /* translators: %d: number of days */
                    echo esc_html(sprintf(__('All orders of the last %d days', 'dsn-woo-powerall'), self::ORDER_DAYS));
                ?></a></li>
            </ul>

            <table class="widefat striped dsnp-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Order', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Customer', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Total', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('In PowerAll?', 'dsn-woo-powerall'); ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)) : ?>
                        <tr><td colspan="5" class="dsnp-muted"><?php
                            echo $view === 'attention'
                                ? esc_html__('All paid orders are in PowerAll. Nothing to do.', 'dsn-woo-powerall')
                                : esc_html__('No orders found.', 'dsn-woo-powerall');
                        ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ($orders as $order) {
                        $this->render_order_row($order, $view === 'attention');
                    } ?>
                </tbody>
            </table>

            <?php $this->render_pagination($total, $paged, array('page' => self::PAGE_ORDERS, 'show' => $view)); ?>
        </div>
        <?php
    }

    /**
     * @return void
     */
    private function render_order_notice() {
        $notice = isset($_GET['notice']) ? sanitize_key(wp_unslash($_GET['notice'])) : '';
        $order = isset($_GET['order']) ? wc_get_order(absint($_GET['order'])) : null;
        if (!$notice || !$order) {
            return;
        }

        if ($notice === 'sent') {
            /* translators: %s: order number */
            $message = sprintf(__('Order #%s was sent to PowerAll.', 'dsn-woo-powerall'), $order->get_order_number());
            echo '<div class="notice notice-success is-dismissible dsnp-notice"><p>' . esc_html($message) . '</p></div>';
            return;
        }

        /* translators: %s: order number */
        $message = sprintf(__('Order #%s could not be sent to PowerAll. See below for what went wrong.', 'dsn-woo-powerall'), $order->get_order_number());
        echo '<div class="notice notice-error is-dismissible dsnp-notice"><p>' . esc_html($message) . '</p></div>';
    }

    /**
     * @param \WC_Order $order
     * @param bool $explain Show what went wrong and what to do
     * @return void
     */
    private function render_order_row($order, $explain) {
        $state = $this->get_order_state($order);
        $name = trim($order->get_formatted_billing_full_name()) ?: $order->get_billing_email();
        ?>
        <tr>
            <td>
                <a class="dsnp-strong" href="<?php echo esc_url($order->get_edit_order_url()); ?>">#<?php echo esc_html($order->get_order_number()); ?></a>
                <div class="dsnp-muted"><?php echo esc_html($order->get_date_created() ? wc_format_datetime($order->get_date_created()) : ''); ?> · <?php echo esc_html(wc_get_order_status_name($order->get_status())); ?></div>
            </td>
            <td><?php echo esc_html($name); ?></td>
            <td><?php echo wp_kses_post($order->get_formatted_order_total()); ?></td>
            <td>
                <span class="dsnp-badge dsnp-badge--<?php echo esc_attr($state['tone']); ?>"><?php echo esc_html($state['label']); ?></span>
                <?php if ($explain && !empty($state['explanation'])) : ?>
                    <details class="dsnp-explain">
                        <summary><?php echo esc_html($state['explanation']['title']); ?></summary>
                        <p><?php echo esc_html($state['explanation']['meaning']); ?></p>
                        <?php if (!empty($state['explanation']['options'])) : ?>
                            <p><strong><?php esc_html_e('What you can do:', 'dsn-woo-powerall'); ?></strong></p>
                            <ul>
                                <?php foreach ($state['explanation']['options'] as $option) : ?>
                                    <li><?php echo esc_html($option); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </details>
                <?php endif; ?>
            </td>
            <td class="dsnp-actions">
                <?php if ($state['can_send']) : ?>
                    <form method="post">
                        <?php wp_nonce_field('dsnp_send_order_' . $order->get_id()); ?>
                        <button class="button" name="dsnp_send_order" value="<?php echo esc_attr($order->get_id()); ?>"><?php esc_html_e('Send to PowerAll', 'dsn-woo-powerall'); ?></button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php
    }

    /**
     * PowerAll status of an order, in the owner's terms.
     *
     * @param \WC_Order $order
     * @return array{label:string,tone:string,can_send:bool,explanation:?array}
     */
    private function get_order_state($order) {
        $in_powerall = (bool) $order->get_meta('_powerall_order_id');
        $partial = $order->get_meta(Sync_Notifier::PARTIAL_META);
        $notifier = new Sync_Notifier();

        if ($in_powerall && !empty($partial)) {
            return array(
                'label' => __('Partly in PowerAll', 'dsn-woo-powerall'),
                'tone' => 'warn',
                'can_send' => false,
                'explanation' => $this->explain_failure($notifier, $order),
            );
        }
        if ($in_powerall) {
            return array('label' => __('In PowerAll', 'dsn-woo-powerall'), 'tone' => 'good', 'can_send' => false, 'explanation' => null);
        }

        if (!$order->has_status(self::PAID_STATUSES)) {
            return array('label' => __('Not paid yet', 'dsn-woo-powerall'), 'tone' => 'neutral', 'can_send' => false, 'explanation' => null);
        }

        if (!in_array($order->get_created_via(), array('checkout', 'store-api'), true)) {
            return array('label' => __('Created by hand, not sent', 'dsn-woo-powerall'), 'tone' => 'neutral', 'can_send' => true, 'explanation' => null);
        }

        return array(
            'label' => __('Not in PowerAll', 'dsn-woo-powerall'),
            'tone' => 'bad',
            'can_send' => true,
            'explanation' => $this->explain_failure($notifier, $order),
        );
    }

    /**
     * @param Sync_Notifier $notifier
     * @param \WC_Order $order
     * @return array{title:string,meaning:string,options:string[]}
     */
    private function explain_failure($notifier, $order) {
        $failure = $notifier->get_failure($order);

        return $notifier->explain(
            (string) ($failure['code'] ?? ''),
            (string) ($failure['message'] ?? ''),
            (string) $order->get_order_number(),
            is_array($failure['data'] ?? null) ? $failure['data'] : array()
        );
    }

    /**
     * Paid web shop orders from the last ORDER_DAYS days that PowerAll does
     * not have, or has without some products.
     *
     * @return \WC_Order[]
     */
    private function get_orders_needing_attention() {
        $orders = (new Sync_Notifier())->find_unsynced_orders(time() - self::ORDER_DAYS * DAY_IN_SECONDS);

        return array_reverse($orders);
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * @param int $total
     * @param int $paged
     * @param array $args Query arguments to keep
     * @return void
     */
    private function render_pagination($total, $paged, array $args) {
        $pages = (int) ceil($total / self::PER_PAGE);
        if ($pages <= 1) {
            return;
        }

        $links = paginate_links(array(
            'base' => add_query_arg(array_merge($args, array('paged' => '%#%')), admin_url('admin.php')),
            'format' => '',
            'current' => $paged,
            'total' => $pages,
        ));
        echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post($links) . '</div></div>';
    }

    /**
     * "10 December 2026 03:12 (6 hours ago)" or "... (in 5 hours)".
     *
     * @param int $timestamp
     * @return string
     */
    public static function when($timestamp) {
        $date = wp_date(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
        $relative = $timestamp > time()
            /* translators: %s: time difference */
            ? sprintf(__('in %s', 'dsn-woo-powerall'), human_time_diff(time(), $timestamp))
            : self::ago($timestamp);

        return $date . ' (' . $relative . ')';
    }

    /**
     * @param int $timestamp
     * @return string
     */
    public static function ago($timestamp) {
        if (!$timestamp) {
            return '';
        }

        /* translators: %s: time difference, e.g. "3 hours" */
        return sprintf(__('%s ago', 'dsn-woo-powerall'), human_time_diff($timestamp, time()));
    }

    /**
     * @param string $mysql Local date-time as stored by current_time('mysql')
     * @return int
     */
    private static function local_mysql_to_timestamp($mysql) {
        $date = date_create_immutable($mysql, wp_timezone());

        return $date ? $date->getTimestamp() : 0;
    }
}
