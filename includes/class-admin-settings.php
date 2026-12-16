<?php
namespace DSNWooPowerall;

class Admin_Settings {
    private const DAILY_SYNC_HOOK = 'dsn_woo_powerall_daily_sync';
    private const DAILY_SYNC_LAST_STATUS_OPTION = 'dsn_woo_powerall_daily_sync_last_status';
    private const LOG_RETENTION_DAYS = 7;

    /**
     * Logger instance
     *
     * @var Logger
     */
    private $logger;

    /**
     * Admin page hook suffixes (captured from add_menu_page / add_submenu_page return values).
     * Used by the main plugin class to scope admin asset enqueues to this plugin's screens.
     *
     * @var string
     */
    public $settings_page_hook = '';
    public $tools_page_hook = '';
    public $logs_page_hook = '';
    public $overview_page_hook = '';
    public $products_page_hook = '';
    public $orders_page_hook = '';

    /**
     * Overview, Products and Orders screens.
     *
     * @var Admin_Dashboard
     */
    private $dashboard;

    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_init', array($this, 'register_settings'));
        add_action('update_option_' . Stock_Helper::EXCLUDED_WAREHOUSES_OPTION, array($this, 'recalculate_stock_after_exclusion_change'), 10, 2);
        add_action('in_admin_header', array($this, 'hide_other_notices'), PHP_INT_MAX);
        add_filter('admin_body_class', array($this, 'add_screen_body_class'));
        $this->logger = new Logger();
        $this->dashboard = new Admin_Dashboard();
    }

    /**
     * Whether the current admin screen is one of this plugin's.
     *
     * @return bool
     */
    private function is_plugin_screen() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;

        return $screen && in_array($screen->id, $this->get_page_hooks(), true);
    }

    /**
     * Keep the PowerAll screens clear of notices from WordPress and other
     * plugins. Runs after every plugin has registered its notices and before
     * WordPress prints them. The plugin's own messages are printed by the
     * screens themselves, so they still show.
     *
     * @return void
     */
    public function hide_other_notices() {
        if (!$this->is_plugin_screen()) {
            return;
        }

        foreach (array('admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices') as $hook) {
            remove_all_actions($hook);
        }
    }

    /**
     * Mark the PowerAll screens so the stylesheet can hide notices that other
     * plugins print without the notice hooks.
     *
     * @param string $classes
     * @return string
     */
    public function add_screen_body_class($classes) {
        return $this->is_plugin_screen() ? $classes . ' dsnp-screen' : $classes;
    }

    /**
     * All of this plugin's admin screen hook suffixes.
     *
     * @return string[]
     */
    public function get_page_hooks() {
        return array_values(array_filter(array(
            $this->overview_page_hook,
            $this->products_page_hook,
            $this->orders_page_hook,
            $this->settings_page_hook,
            $this->tools_page_hook,
            $this->logs_page_hook,
        )));
    }

    /**
     * Add admin menu.
     *
     * @return void
     */
    public function add_admin_menu() {
        $this->overview_page_hook = add_menu_page(
            __('PowerAll', 'dsn-woo-powerall'),
            __('PowerAll', 'dsn-woo-powerall'),
            'manage_options',
            Admin_Dashboard::PAGE_OVERVIEW,
            array($this->dashboard, 'render_overview_page'),
            'dashicons-update',
            56
        );

        add_submenu_page(
            Admin_Dashboard::PAGE_OVERVIEW,
            __('PowerAll overview', 'dsn-woo-powerall'),
            __('Overview', 'dsn-woo-powerall'),
            'manage_options',
            Admin_Dashboard::PAGE_OVERVIEW,
            array($this->dashboard, 'render_overview_page')
        );

        $this->products_page_hook = add_submenu_page(
            Admin_Dashboard::PAGE_OVERVIEW,
            __('PowerAll products', 'dsn-woo-powerall'),
            __('Products', 'dsn-woo-powerall'),
            'manage_options',
            Admin_Dashboard::PAGE_PRODUCTS,
            array($this->dashboard, 'render_products_page')
        );

        $this->orders_page_hook = add_submenu_page(
            Admin_Dashboard::PAGE_OVERVIEW,
            __('PowerAll orders', 'dsn-woo-powerall'),
            __('Orders', 'dsn-woo-powerall'),
            'manage_options',
            Admin_Dashboard::PAGE_ORDERS,
            array($this->dashboard, 'render_orders_page')
        );
        add_action('load-' . $this->orders_page_hook, array($this->dashboard, 'handle_order_actions'));

        $this->settings_page_hook = add_submenu_page(
            Admin_Dashboard::PAGE_OVERVIEW,
            __('PowerAll settings', 'dsn-woo-powerall'),
            __('Settings', 'dsn-woo-powerall'),
            'manage_options',
            Admin_Dashboard::PAGE_SETTINGS,
            array($this, 'render_settings_page')
        );

        $this->tools_page_hook = add_submenu_page(
            Admin_Dashboard::PAGE_OVERVIEW,
            __('PowerAll advanced tools', 'dsn-woo-powerall'),
            __('Advanced tools', 'dsn-woo-powerall'),
            'manage_options',
            Admin_Dashboard::PAGE_TOOLS,
            array($this, 'render_tools_page')
        );

        $this->logs_page_hook = add_submenu_page(
            Admin_Dashboard::PAGE_OVERVIEW,
            __('PowerAll technical log', 'dsn-woo-powerall'),
            __('Technical log', 'dsn-woo-powerall'),
            'manage_options',
            Admin_Dashboard::PAGE_LOGS,
            array($this, 'render_log_page')
        );
    }

    /**
     * Settings tabs: section ID => title and introduction.
     *
     * @return array<string, array{title:string,intro:string}>
     */
    private function get_settings_tabs() {
        return array(
            'prices' => array(
                'title' => __('Prices', 'dsn-woo-powerall'),
                'intro' => __('Choose where the prices in your shop come from.', 'dsn-woo-powerall'),
            ),
            'stock' => array(
                'title' => __('Stock', 'dsn-woo-powerall'),
                'intro' => __('Choose how the stock in your shop is calculated from PowerAll.', 'dsn-woo-powerall'),
            ),
            'display' => array(
                'title' => __('Product pages', 'dsn-woo-powerall'),
                'intro' => __('Choose whether customers see stock information on product pages.', 'dsn-woo-powerall'),
            ),
            'alerts' => array(
                'title' => __('Email alerts', 'dsn-woo-powerall'),
                'intro' => __('Choose who is told when something needs attention.', 'dsn-woo-powerall'),
            ),
            'connection' => array(
                'title' => __('Connection', 'dsn-woo-powerall'),
                'intro' => __('The details the shop uses to connect to PowerAll. You get these from PowerAll; you normally only enter them once.', 'dsn-woo-powerall'),
            ),
            'advanced' => array(
                'title' => __('Advanced', 'dsn-woo-powerall'),
                'intro' => __('Technical settings for the product update. Only change these if your developer asks you to.', 'dsn-woo-powerall'),
            ),
        );
    }

    /**
     * Register settings.
     *
     * @return void
     */
    public function register_settings() {
        register_setting('dsn_woo_powerall_settings', 'dsn_woo_powerall_tenant_name');
        register_setting('dsn_woo_powerall_settings', 'dsn_woo_powerall_token');
        register_setting('dsn_woo_powerall_settings', 'dsn_woo_powerall_use_sale_price');
        register_setting('dsn_woo_powerall_settings', Product_Sync::IGNORE_STIHL_PROMOS_OPTION, array(
            'sanitize_callback' => function ($value) {
                return $value === '1' ? '1' : '0';
            },
            'default' => '0',
        ));
        register_setting('dsn_woo_powerall_settings', Sync_Notifier::RECIPIENT_OPTION, array(
            'sanitize_callback' => array($this, 'sanitize_alert_emails'),
            'default' => Sync_Notifier::DEFAULT_RECIPIENT,
        ));
        register_setting('dsn_woo_powerall_settings', 'dsn_woo_powerall_stock_tracking_mode', array(
            'sanitize_callback' => array($this, 'sanitize_stock_tracking_mode'),
            'default' => Stock_Helper::DEFAULT_MODE,
        ));
        register_setting('dsn_woo_powerall_settings', Stock_Helper::EXCLUDED_WAREHOUSES_OPTION, array(
            'type' => 'array',
            'sanitize_callback' => array($this, 'sanitize_excluded_warehouses'),
            'default' => array(),
        ));
        register_setting('dsn_woo_powerall_settings', 'dsn_woo_powerall_frontend_stock_enabled');
        register_setting('dsn_woo_powerall_settings', 'dsn_woo_powerall_frontend_stock_display', array(
            'sanitize_callback' => array($this, 'sanitize_frontend_stock_display'),
            'default' => 'combined',
        ));
        register_setting('dsn_woo_powerall_settings', 'dsn_woo_powerall_frontend_stock_position', array(
            'sanitize_callback' => array($this, 'sanitize_frontend_stock_position'),
            'default' => 'disabled',
        ));
        register_setting('dsn_woo_powerall_settings', 'dsn_woo_powerall_sync_batch_size', array(
            'sanitize_callback' => array($this, 'sanitize_sync_batch_size'),
            'default' => Product_Sync::DEFAULT_BATCH_SIZE,
        ));
        register_setting('dsn_woo_powerall_settings', 'dsn_woo_powerall_sync_batch_delay', array(
            'sanitize_callback' => array($this, 'sanitize_sync_batch_delay'),
            'default' => Product_Sync::DEFAULT_BATCH_DELAY,
        ));

        foreach ($this->get_settings_tabs() as $section => $tab) {
            add_settings_section($section, $tab['title'], '__return_null', 'dsn-woo-powerall');
        }

        $fields = array(
            array('dsn_woo_powerall_use_sale_price', __('Prices from PowerAll', 'dsn-woo-powerall'), 'render_use_sale_price_field', 'prices'),
            array(Product_Sync::IGNORE_STIHL_PROMOS_OPTION, __('Who sets sale prices?', 'dsn-woo-powerall'), 'render_ignore_stihl_promotions_field', 'prices'),
            array('dsn_woo_powerall_stock_tracking_mode', __('Stock figure to use', 'dsn-woo-powerall'), 'render_stock_tracking_mode_field', 'stock'),
            array(Stock_Helper::EXCLUDED_WAREHOUSES_OPTION, __('Warehouses to leave out', 'dsn-woo-powerall'), 'render_warehouse_inclusion_field', 'stock'),
            array('dsn_woo_powerall_frontend_stock_enabled', __('Show stock', 'dsn-woo-powerall'), 'render_frontend_stock_enabled_field', 'display'),
            array('dsn_woo_powerall_frontend_stock_display', __('How to show it', 'dsn-woo-powerall'), 'render_frontend_stock_display_field', 'display'),
            array('dsn_woo_powerall_frontend_stock_position', __('Where to show it', 'dsn-woo-powerall'), 'render_frontend_stock_position_field', 'display'),
            array(Sync_Notifier::RECIPIENT_OPTION, __('Send alerts to', 'dsn-woo-powerall'), 'render_alert_email_field', 'alerts'),
            array('dsn_woo_powerall_tenant_name', __('PowerAll company name', 'dsn-woo-powerall'), 'render_tenant_name_field', 'connection'),
            array('dsn_woo_powerall_token', __('PowerAll access key', 'dsn-woo-powerall'), 'render_token_field', 'connection'),
            array('dsn_woo_powerall_sync_batch_size', __('Products per batch', 'dsn-woo-powerall'), 'render_sync_batch_size_field', 'advanced'),
            array('dsn_woo_powerall_sync_batch_delay', __('Pause between batches', 'dsn-woo-powerall'), 'render_sync_batch_delay_field', 'advanced'),
        );
        foreach ($fields as $field) {
            add_settings_field($field[0], $field[1], array($this, $field[2]), 'dsn-woo-powerall', $field[3], array('label_for' => $field[0]));
        }
    }

    /**
     * Render settings page.
     *
     * @return void
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (isset($_GET['settings-updated'])) {
            add_settings_error(
                'dsn_woo_powerall_messages',
                'dsn_woo_powerall_message',
                __('Settings Saved', 'dsn-woo-powerall'),
                'updated'
            );
        }

        $tabs = $this->get_settings_tabs();
        ?>
        <div class="wrap dsnp">
            <?php Admin_Dashboard::render_header(Admin_Dashboard::PAGE_SETTINGS, __('Settings', 'dsn-woo-powerall')); ?>
            <?php settings_errors('dsn_woo_powerall_messages'); ?>
            <form action="options.php" method="post" class="dsnp-settings">
                <?php settings_fields('dsn_woo_powerall_settings'); ?>
                <div class="dsnp-tabs" role="tablist">
                    <?php foreach ($tabs as $id => $tab) : ?>
                        <a href="#<?php echo esc_attr($id); ?>" class="dsnp-tabs__tab" role="tab" data-tab="<?php echo esc_attr($id); ?>"><?php echo esc_html($tab['title']); ?></a>
                    <?php endforeach; ?>
                </div>
                <?php foreach ($tabs as $id => $tab) : ?>
                    <section class="dsnp-tabpanel dsnp-panel" id="dsnp-tab-<?php echo esc_attr($id); ?>" data-tab="<?php echo esc_attr($id); ?>" role="tabpanel">
                        <h2><?php echo esc_html($tab['title']); ?></h2>
                        <p class="dsnp-intro"><?php echo esc_html($tab['intro']); ?></p>
                        <?php if ($id === 'connection') {
                            $this->render_connection_status();
                        } ?>
                        <table class="form-table" role="presentation">
                            <?php do_settings_fields('dsn-woo-powerall', $id); ?>
                        </table>
                    </section>
                <?php endforeach; ?>
                <?php submit_button(__('Save settings', 'dsn-woo-powerall')); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Whether connection details are filled in, with a link to test them.
     *
     * @return void
     */
    private function render_connection_status() {
        $connected = get_option('dsn_woo_powerall_tenant_name') && get_option('dsn_woo_powerall_token');
        ?>
        <p class="dsnp-badge dsnp-badge--<?php echo $connected ? 'good' : 'bad'; ?>">
            <?php echo $connected ? esc_html__('Connection details entered', 'dsn-woo-powerall') : esc_html__('Not connected', 'dsn-woo-powerall'); ?>
        </p>
        <?php if ($connected) : ?>
            <p><a href="<?php echo esc_url(Admin_Dashboard::url(Admin_Dashboard::PAGE_TOOLS)); ?>#test-connection"><?php esc_html_e('Test the connection', 'dsn-woo-powerall'); ?></a></p>
        <?php endif;
    }

    /**
     * Render the dedicated Tools page (manual sync, warehouse rescan, connection test, cleanup).
     *
     * @return void
     */
    public function render_tools_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (
            isset($_POST['dsn_woo_powerall_manual_sync']) &&
            check_admin_referer('dsn_woo_powerall_manual_sync', 'dsn_woo_powerall_sync_nonce')
        ) {
            wp_safe_redirect($this->get_sync_progress_url(true));
            exit;
        }

        $view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : '';

        $promo_restore = null;
        $promo_restore_applied = false;
        if (
            $this->is_fix_mode() &&
            !Product_Sync::ignores_stihl_promotions() &&
            (isset($_POST['dsn_woo_powerall_promo_preview']) || isset($_POST['dsn_woo_powerall_promo_apply'])) &&
            check_admin_referer('dsn_woo_powerall_promo_restore', 'dsn_woo_powerall_promo_restore_nonce')
        ) {
            $promo_restore_applied = isset($_POST['dsn_woo_powerall_promo_apply']);
            $restorer = new Promo_Restore();
            $promo_restore = $promo_restore_applied ? $restorer->apply() : $restorer->plan();
        }

        if (
            isset($_POST['dsn_woo_powerall_cleanup']) &&
            check_admin_referer('dsn_woo_powerall_cleanup_sale_prices', 'dsn_woo_powerall_cleanup_nonce')
        ) {
            require_once __DIR__ . '/class-product-sync.php';
            require_once __DIR__ . '/class-api-handler.php';
            $api_handler = new API_Handler();
            $product_sync = new Product_Sync($api_handler);
            $result = $product_sync->cleanup_remove_equal_sale_prices(100);
            if (is_array($result)) {
                $this->logger->info('Cleanup completed. Processed: ' . $result['processed'] . ' Updated: ' . $result['updated']);
                add_settings_error(
                    'dsn_woo_powerall_messages',
                    'dsn_woo_powerall_message',
                    sprintf(__('Cleanup completed. Processed: %d Updated: %d', 'dsn-woo-powerall'), $result['processed'], $result['updated']),
                    'updated'
                );
            } else {
                $this->logger->error('Cleanup failed or returned unexpected result.');
                add_settings_error(
                    'dsn_woo_powerall_messages',
                    'dsn_woo_powerall_message',
                    __('Cleanup failed. Check logs for details.', 'dsn-woo-powerall'),
                    'error'
                );
            }
        }

        if (
            isset($_POST['dsn_woo_powerall_scan_warehouses']) &&
            check_admin_referer('dsn_woo_powerall_scan_warehouses', 'dsn_woo_powerall_scan_warehouses_nonce')
        ) {
            $count = Stock_Helper::scan_known_warehouses();
            add_settings_error(
                'dsn_woo_powerall_messages',
                'dsn_woo_powerall_message',
                sprintf(
                    /* translators: %d: number of warehouse locations discovered */
                    __('Warehouse list refreshed. Found %d location(s).', 'dsn-woo-powerall'),
                    $count
                ),
                'updated'
            );
        }

        if (isset($_POST['run_tests']) && check_admin_referer('dsn_woo_powerall_run_tests')) {
            $test = new Test();
            $test->run_all_tests();
            add_settings_error(
                'dsn_woo_powerall_messages',
                'dsn_woo_powerall_message',
                __('Tests completed. Check the log for results.', 'dsn-woo-powerall'),
                'updated'
            );
        }

        $audit_report = null;
        if (
            isset($_POST['dsn_woo_powerall_audit_matches']) &&
            check_admin_referer('dsn_woo_powerall_audit_matches', 'dsn_woo_powerall_audit_matches_nonce')
        ) {
            $audit_report = $this->run_sku_match_audit();
            if (is_wp_error($audit_report)) {
                add_settings_error(
                    'dsn_woo_powerall_messages',
                    'dsn_woo_powerall_message',
                    $audit_report->get_error_message(),
                    'error'
                );
                $audit_report = null;
            } else {
                add_settings_error(
                    'dsn_woo_powerall_messages',
                    'dsn_woo_powerall_message',
                    sprintf(
                        /* translators: 1: matched count, 2: total Powerall records */
                        __('SKU audit complete. %1$d of %2$d Powerall records matched a WooCommerce product.', 'dsn-woo-powerall'),
                        $audit_report['matched_count'],
                        $audit_report['total']
                    ),
                    'updated'
                );
            }
        }

        if (
            isset($_POST['dsn_woo_powerall_reverse_audit_matches']) &&
            check_admin_referer('dsn_woo_powerall_reverse_audit_matches', 'dsn_woo_powerall_reverse_audit_matches_nonce')
        ) {
            $this->run_reverse_sku_match_audit();
        }

        settings_errors('dsn_woo_powerall_messages');

        if ($view === 'sync-progress') {
            $this->render_sync_progress_page();
            return;
        }

        ?>
        <div class="wrap dsnp">
            <?php Admin_Dashboard::render_header(Admin_Dashboard::PAGE_TOOLS, __('Advanced tools', 'dsn-woo-powerall')); ?>
            <p class="dsnp-intro"><?php esc_html_e('Tools for checking and repairing the connection with PowerAll. You do not need these for everyday use.', 'dsn-woo-powerall'); ?></p>

            <?php if ($this->is_fix_mode()) : ?>
                <?php $this->render_promo_restore_section($promo_restore, $promo_restore_applied); ?>
                <hr>
            <?php endif; ?>

            <h2><?php esc_html_e('Manual Sync', 'dsn-woo-powerall'); ?></h2>
            <p><?php esc_html_e('Open the progress screen to start a manual product sync. The sync runs in smaller batches so you can watch progress and reduce timeout risk on slower hosting.', 'dsn-woo-powerall'); ?></p>
            <form method="post" action="">
                <?php wp_nonce_field('dsn_woo_powerall_manual_sync', 'dsn_woo_powerall_sync_nonce'); ?>
                <input type="submit" name="dsn_woo_powerall_manual_sync" class="button button-primary" value="<?php esc_attr_e('Open Product Sync Progress', 'dsn-woo-powerall'); ?>">
                <a href="<?php echo esc_url($this->get_sync_progress_url(false)); ?>" class="button"><?php esc_html_e('View Current Progress', 'dsn-woo-powerall'); ?></a>
            </form>

            <hr>

            <h2><?php esc_html_e('Refresh Warehouse List', 'dsn-woo-powerall'); ?></h2>
            <p><?php esc_html_e('Rescan existing product data to rebuild the list of warehouse locations available in the settings. The list is also updated automatically during each sync.', 'dsn-woo-powerall'); ?></p>
            <form method="post" action="">
                <?php wp_nonce_field('dsn_woo_powerall_scan_warehouses', 'dsn_woo_powerall_scan_warehouses_nonce'); ?>
                <input type="submit" name="dsn_woo_powerall_scan_warehouses" class="button button-secondary" value="<?php esc_attr_e('Refresh warehouse list', 'dsn-woo-powerall'); ?>">
            </form>

            <hr>

            <h2 id="test-connection"><?php esc_html_e('Test Connection', 'dsn-woo-powerall'); ?></h2>
            <p><?php esc_html_e('Run tests to verify the connection with Powerall CRM.', 'dsn-woo-powerall'); ?></p>
            <form method="post" action="">
                <?php wp_nonce_field('dsn_woo_powerall_run_tests'); ?>
                <input type="submit" name="run_tests" class="button button-secondary" value="<?php esc_attr_e('Run Tests', 'dsn-woo-powerall'); ?>">
            </form>

            <hr>

            <h2><?php esc_html_e('Cleanup', 'dsn-woo-powerall'); ?></h2>
            <p><?php esc_html_e('Remove sale prices that are the same as the normal price, or differ from it by only 1 or 2 cents because of VAT rounding. Real sales are not touched. Covers every product and every language.', 'dsn-woo-powerall'); ?></p>
            <form method="post" action="">
                <?php wp_nonce_field('dsn_woo_powerall_cleanup_sale_prices', 'dsn_woo_powerall_cleanup_nonce'); ?>
                <input type="submit" name="dsn_woo_powerall_cleanup" class="button button-secondary" value="<?php esc_attr_e('Cleanup sale prices', 'dsn-woo-powerall'); ?>">
            </form>

            <hr>

            <h2><?php esc_html_e('Audit SKU Matches (Powerall → WooCommerce)', 'dsn-woo-powerall'); ?></h2>
            <p><?php esc_html_e('Fetch every product from Powerall and report which records fail to match a WooCommerce SKU. Match priority: ProductCode → EanCode.', 'dsn-woo-powerall'); ?></p>
            <form method="post" action="">
                <?php wp_nonce_field('dsn_woo_powerall_audit_matches', 'dsn_woo_powerall_audit_matches_nonce'); ?>
                <input type="submit" name="dsn_woo_powerall_audit_matches" class="button button-secondary" value="<?php esc_attr_e('Run SKU audit', 'dsn-woo-powerall'); ?>">
            </form>

            <?php if (is_array($audit_report)) : ?>
                <?php $this->render_audit_report($audit_report); ?>
            <?php endif; ?>

            <hr>

            <h2><?php esc_html_e('Audit Reverse SKU Matches (WooCommerce → Powerall)', 'dsn-woo-powerall'); ?></h2>
            <p><?php esc_html_e('Scan every WooCommerce product and report which records fail to match a Powerall product by SKU.', 'dsn-woo-powerall'); ?></p>
            <form method="post" action="">
                <?php wp_nonce_field('dsn_woo_powerall_reverse_audit_matches', 'dsn_woo_powerall_reverse_audit_matches_nonce'); ?>
                <input type="submit" name="dsn_woo_powerall_reverse_audit_matches" class="button button-secondary" value="<?php esc_attr_e('Run reverse SKU audit', 'dsn-woo-powerall'); ?>">
            </form>
        </div>
        <?php
    }

    /**
     * Whether the Tools page was opened with ?fix=true, which shows one-off repair tools.
     *
     * @return bool
     */
    private function is_fix_mode() {
        return isset($_GET['fix']) && sanitize_key(wp_unslash($_GET['fix'])) === 'true';
    }

    /**
     * One-off repair: restore Syndified promotion prices the product sync cleared.
     *
     * @param array|null $result Promo_Restore plan or apply result, if one was run
     * @param bool $applied Whether $result comes from apply()
     * @return void
     */
    private function render_promo_restore_section($result, $applied) {
        $format_price = function ($price) {
            return $price === '' ? '–' : wp_strip_all_tags(wc_price($price));
        };
        $format_date = function ($timestamp) {
            return $timestamp ? wp_date('Y-m-d H:i', $timestamp) : '–';
        };
        ?>
        <h2><?php esc_html_e('Restore Syndified Promotion Prices', 'dsn-woo-powerall'); ?></h2>
        <?php if (Product_Sync::ignores_stihl_promotions()) : ?>
            <p><?php esc_html_e('Not needed: with sale prices set "Me, in PowerAll", the product update applies STIHL promotions itself to products without a PowerAll promotion price.', 'dsn-woo-powerall'); ?></p>
            <?php return; ?>
        <?php endif; ?>
        <p><?php esc_html_e('Before version 1.2.16 the product sync could not find Syndified\'s product data, so it replaced promotion prices with the normal Powerall price and left the promotion dates behind. This puts back every promotion that is still running or starts later, using the promotion price and dates saved by Syndified, and clears sale dates left on products that have no sale price.', 'dsn-woo-powerall'); ?></p>
        <p><?php esc_html_e('Preview first: it lists what would change without changing anything.', 'dsn-woo-powerall'); ?></p>
        <form method="post" action="">
            <?php wp_nonce_field('dsn_woo_powerall_promo_restore', 'dsn_woo_powerall_promo_restore_nonce'); ?>
            <input type="submit" name="dsn_woo_powerall_promo_preview" class="button button-secondary" value="<?php esc_attr_e('Preview', 'dsn-woo-powerall'); ?>">
            <input type="submit" name="dsn_woo_powerall_promo_apply" class="button button-primary" value="<?php esc_attr_e('Restore promotion prices', 'dsn-woo-powerall'); ?>"
                   onclick="return confirm('<?php echo esc_js(__('Restore the promotion prices and clear leftover sale dates now?', 'dsn-woo-powerall')); ?>');">
        </form>

        <?php if (!is_array($result)) {
            return;
        } ?>

        <div class="notice <?php echo $applied ? (empty($result['errors']) ? 'notice-success' : 'notice-warning') : 'notice-info'; ?> inline dsnp-notice" style="margin-top:16px">
            <p><strong>
                <?php
                echo esc_html(sprintf(
                    $applied
                        /* translators: 1: restored count, 2: cleared count */
                        ? __('Done: %1$d promotion prices restored and leftover sale dates cleared on %2$d products.', 'dsn-woo-powerall')
                        /* translators: 1: restore count, 2: clear count */
                        : __('Preview: %1$d promotion prices would be restored and leftover sale dates cleared on %2$d products. Nothing has been changed yet.', 'dsn-woo-powerall'),
                    $applied ? $result['restored'] : count($result['restore']),
                    $applied ? $result['cleared'] : count($result['clear_dates'])
                ));
                ?>
            </strong></p>
            <p>
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: checked, 2: already correct, 3: ended, 4: no promotion, 5: no data */
                    __('Syndified products checked: %1$d. Already correct: %2$d. Promotion ended: %3$d. No promotion: %4$d. No Syndified data found: %5$d.', 'dsn-woo-powerall'),
                    $result['counts']['checked'],
                    $result['counts']['already_correct'],
                    $result['counts']['ended'],
                    $result['counts']['no_promotion'],
                    $result['counts']['no_json']
                ));
                ?>
            </p>
        </div>

        <?php if (!empty($result['errors'])) : ?>
            <h3><?php esc_html_e('Errors', 'dsn-woo-powerall'); ?></h3>
            <ul>
                <?php foreach ($result['errors'] as $error) : ?>
                    <li><?php echo esc_html($error); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php
        $tables = array(
            array('items' => $result['restore'], 'reason' => false, 'title' => $applied ? __('Promotion prices restored', 'dsn-woo-powerall') : __('Promotion prices to restore', 'dsn-woo-powerall')),
            array('items' => $result['clear_dates'], 'reason' => false, 'title' => $applied ? __('Leftover sale dates cleared', 'dsn-woo-powerall') : __('Leftover sale dates to clear', 'dsn-woo-powerall')),
            array('items' => $result['skipped'], 'reason' => true, 'title' => __('Skipped', 'dsn-woo-powerall')),
        );
        foreach ($tables as $table) :
            if (empty($table['items'])) {
                continue;
            }
            ?>
            <h3><?php echo esc_html($table['title'] . ' (' . count($table['items']) . ')'); ?></h3>
            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Product', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('SKU', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Regular price', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Sale price now', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Promotion price', 'dsn-woo-powerall'); ?></th>
                        <th><?php esc_html_e('Promotion dates', 'dsn-woo-powerall'); ?></th>
                        <?php if ($table['reason']) : ?>
                            <th><?php esc_html_e('Reason', 'dsn-woo-powerall'); ?></th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($table['items'] as $item) : ?>
                        <tr>
                            <td><a href="<?php echo esc_url(admin_url('post.php?post=' . (int) $item['edit_id'] . '&action=edit')); ?>"><?php echo esc_html($item['name']); ?></a></td>
                            <td><?php echo esc_html($item['sku']); ?></td>
                            <td><?php echo esc_html($format_price($item['regular'])); ?></td>
                            <td><?php echo esc_html($format_price($item['current_sale'])); ?></td>
                            <td><?php echo esc_html($format_price($item['new_sale'])); ?></td>
                            <td><?php echo esc_html($format_date($item['start']) . ' → ' . $format_date($item['end'])); ?></td>
                            <?php if ($table['reason']) : ?>
                                <td><?php echo esc_html($item['reason']); ?></td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>
        <?php
    }

    /**
     * Fetch every product from Powerall and compare against WooCommerce SKUs.
     * Returns a report array, or WP_Error on API failure.
     *
     * @return array{total:int, matched_count:int, matched_by_product_code:int, matched_by_ean_code:int, unmatched:array, duplicates:array}|\WP_Error
     */
    private function run_sku_match_audit() {
        require_once __DIR__ . '/class-api-handler.php';
        $api_handler = new API_Handler();
        $products    = $api_handler->get_products();

        if (is_wp_error($products)) {
            return $products;
        }
        if (!is_array($products)) {
            return new \WP_Error('invalid_response', __('Powerall returned an unexpected response.', 'dsn-woo-powerall'));
        }

        $flattened_products = array();
        foreach ($products as $item) {
            if (is_array($item) && !isset($item['ProductCode'])) {
                if (is_array($item)) {
                    foreach ($item as $product) {
                        if (is_array($product) && isset($product['ProductCode'])) {
                            $flattened_products[] = $product;
                        }
                    }
                }
            } elseif (is_array($item) && isset($item['ProductCode'])) {
                $flattened_products[] = $item;
            }
        }

        if (empty($flattened_products)) {
            $flattened_products = $products;
        }

        $report = array(
            'total'                   => count($flattened_products),
            'matched_count'           => 0,
            'matched_by_product_code' => 0,
            'matched_by_ean_code'     => 0,
            'missing_both_codes'      => 0,
            'unmatched'               => array(),
            'duplicates'              => array(),
        );

        foreach ($flattened_products as $record) {
            if (!is_array($record)) {
                continue;
            }

            $product_code = isset($record['ProductCode']) ? trim((string) $record['ProductCode']) : '';
            $ean_code     = isset($record['EanCode']) ? trim((string) $record['EanCode']) : '';
            $name         = isset($record['Description1']) ? (string) $record['Description1'] : '';

            if ($product_code === '' && $ean_code === '') {
                $report['missing_both_codes']++;
                $report['unmatched'][] = array(
                    'product_code' => '',
                    'ean_code'     => '',
                    'name'         => $name,
                    'reason'       => __('Powerall record has no ProductCode and no EanCode', 'dsn-woo-powerall'),
                );
                continue;
            }

            $matched_by = '';
            $product_id = 0;

            if ($product_code !== '') {
                $id = $this->lookup_woo_id_by_sku($product_code);
                if ($id > 0) {
                    $matched_by = 'ProductCode';
                    $product_id = $id;
                    $report['matched_by_product_code']++;
                }
            }

            if (!$product_id && $ean_code !== '' && $ean_code !== $product_code) {
                $id = $this->lookup_woo_id_by_sku($ean_code);
                if ($id > 0) {
                    $matched_by = 'EanCode';
                    $product_id = $id;
                    $report['matched_by_ean_code']++;
                }
            }

            if ($product_id) {
                $report['matched_count']++;
                continue;
            }

            $report['unmatched'][] = array(
                'product_code' => $product_code,
                'ean_code'     => $ean_code,
                'name'         => $name,
                'reason'       => __('No WooCommerce product with a matching SKU', 'dsn-woo-powerall'),
            );
        }

        return $report;
    }

    /**
     * Thin wrapper around wc_get_product_id_by_sku with a postmeta fallback so
     * the audit works even if WooCommerce helpers aren't loaded yet.
     *
     * @param string $sku
     * @return int
     */
    private function lookup_woo_id_by_sku($sku) {
        $sku = trim((string) $sku);
        if ($sku === '') {
            return 0;
        }

        if (function_exists('wc_get_product_id_by_sku')) {
            $id = (int) wc_get_product_id_by_sku($sku);
            if ($id > 0) {
                return $id;
            }
        }

        global $wpdb;
        $row = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value = %s LIMIT 1",
            $sku
        ));

        return $row ? (int) $row : 0;
    }

    /**
     * Check each WooCommerce product to see if it has a matching Powerall product.
     * Returns nothing directly; logs results and sends email (commented out).
     *
     * @return void
     */
    private function run_reverse_sku_match_audit() {
        require_once __DIR__ . '/class-api-handler.php';
        require_once __DIR__ . '/class-reverse-audit-logger.php';

        $audit_logger = new Reverse_Audit_Logger();
        $api_handler = new API_Handler();

        $audit_logger->log('=== Reverse SKU Audit Started ===');
        $audit_logger->log('Fetching all Powerall products...');

        $powerall_products = $api_handler->get_products();

        if (is_wp_error($powerall_products)) {
            $error_msg = $powerall_products->get_error_message();
            $audit_logger->log('ERROR: Failed to fetch Powerall products: ' . $error_msg);
            add_settings_error(
                'dsn_woo_powerall_messages',
                'dsn_woo_powerall_message',
                $error_msg,
                'error'
            );
            return;
        }

        if (!is_array($powerall_products)) {
            $error_msg = __('Powerall returned an unexpected response.', 'dsn-woo-powerall');
            $audit_logger->log('ERROR: ' . $error_msg);
            add_settings_error(
                'dsn_woo_powerall_messages',
                'dsn_woo_powerall_message',
                $error_msg,
                'error'
            );
            return;
        }

        $flattened_products = array();
        foreach ($powerall_products as $item) {
            if (is_array($item) && !isset($item['ProductCode'])) {
                if (is_array($item)) {
                    foreach ($item as $product) {
                        if (is_array($product) && isset($product['ProductCode'])) {
                            $flattened_products[] = $product;
                        }
                    }
                }
            } elseif (is_array($item) && isset($item['ProductCode'])) {
                $flattened_products[] = $item;
            }
        }

        if (empty($flattened_products)) {
            $flattened_products = $powerall_products;
        }

        $audit_logger->log('Processing ' . count($flattened_products) . ' products');

        $powerall_skus = array();
        $sample_product = null;
        foreach ($flattened_products as $record) {
            if (!is_array($record)) {
                continue;
            }
            if ($sample_product === null) {
                $sample_product = $record;
                $audit_logger->log('Sample product: ProductCode=' . ($record['ProductCode'] ?? 'N/A') . ', EanCode=' . ($record['EanCode'] ?? 'N/A'));
            }

            $product_code = isset($record['ProductCode']) ? trim((string) $record['ProductCode']) : '';
            $ean_code = isset($record['EanCode']) ? trim((string) $record['EanCode']) : '';

            if ($product_code !== '') {
                $powerall_skus[$product_code] = true;
            }
            if ($ean_code !== '' && $ean_code !== $product_code) {
                $powerall_skus[$ean_code] = true;
            }
        }

        $audit_logger->log('Found ' . count($powerall_skus) . ' unique SKUs in Powerall');
        $audit_logger->log('Full sample product: ' . json_encode($sample_product));

        global $wpdb;
        $woo_products = $wpdb->get_results(
            "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'"
        );

        $audit_logger->log('Found ' . count($woo_products) . ' WooCommerce products');

        $report = array(
            'total' => count($woo_products),
            'matched' => 0,
            'unmatched' => array(),
        );

        foreach ($woo_products as $woo_product) {
            $product_id = (int) $woo_product->ID;
            $sku = (string) get_post_meta($product_id, '_sku', true);

            if (empty($sku)) {
                $report['unmatched'][] = array(
                    'product_id' => $product_id,
                    'product_name' => $woo_product->post_title,
                    'sku' => '',
                    'reason' => __('WooCommerce product has no SKU', 'dsn-woo-powerall'),
                );
                continue;
            }

            if (isset($powerall_skus[$sku])) {
                $report['matched']++;
            } else {
                $report['unmatched'][] = array(
                    'product_id' => $product_id,
                    'product_name' => $woo_product->post_title,
                    'sku' => $sku,
                    'reason' => __('No Powerall product with matching ProductCode or EanCode', 'dsn-woo-powerall'),
                );
            }
        }

        $audit_logger->log('Audit complete: ' . $report['matched'] . ' matched, ' . count($report['unmatched']) . ' unmatched');
        $audit_logger->log('=== Reverse SKU Audit Ended ===');
        $audit_logger->log('');

        $html_file = $this->generate_reverse_audit_html_report($report);

        $this->send_reverse_audit_email($report, $audit_logger);

        $message = sprintf(
            /* translators: 1: matched count, 2: total WooCommerce products */
            __('Reverse SKU audit complete. %1$d of %2$d WooCommerce products matched a Powerall product. Results logged to reverse audit log.', 'dsn-woo-powerall'),
            $report['matched'],
            $report['total']
        );

        if ($html_file) {
            $audit_logger->log('HTML report generated: ' . $html_file);
            $message .= ' ' . sprintf(
                __('<a href="%s" target="_blank">View HTML Report</a>', 'dsn-woo-powerall'),
                esc_url($html_file)
            );
        }

        add_settings_error(
            'dsn_woo_powerall_messages',
            'dsn_woo_powerall_message',
            $message,
            'updated'
        );
    }

    /**
     * Send reverse audit email to site owner (commented out).
     *
     * @param array $report The audit report
     * @param Reverse_Audit_Logger $audit_logger The audit logger
     * @return void
     */
    private function send_reverse_audit_email($report, $audit_logger) {
        $unmatched_count = count($report['unmatched']);
        $matched_count = $report['matched'];
        $total = $report['total'];

        $subject = sprintf(
            __('[%s] Reverse SKU Audit Report: %d of %d WooCommerce products matched', 'dsn-woo-powerall'),
            get_bloginfo('name'),
            $matched_count,
            $total
        );

        $message = sprintf(
            __("Reverse SKU Audit Report\n\n" .
            "Total WooCommerce Products: %d\n" .
            "Matched to Powerall: %d\n" .
            "Unmatched: %d\n\n" .
            "Unmatched Products:\n", 'dsn-woo-powerall'),
            $total,
            $matched_count,
            $unmatched_count
        );

        foreach ($report['unmatched'] as $product) {
            $message .= sprintf(
                "- %s (SKU: %s) - %s\n",
                $product['product_name'],
                $product['sku'] ?: '(empty)',
                $product['reason']
            );
        }

        $message .= "\n" . __('Full details are available in the reverse audit log file.', 'dsn-woo-powerall');

        $admin_email = get_option('admin_email');

        // Email commented out - uncomment when ready to send
        // wp_mail($admin_email, $subject, $message);
        // $audit_logger->log('Email sent to: ' . $admin_email);
    }

    /**
     * Generate HTML report for unmatched products.
     *
     * @param array $report The audit report
     * @return string|false URL to the HTML file or false on error
     */
    private function generate_reverse_audit_html_report($report) {
        $upload_dir = wp_upload_dir();
        $html_file = $upload_dir['basedir'] . '/dsn-woo-powerall-reverse-audit-report.html';

        $unmatched_count = count($report['unmatched']);
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reverse SKU Audit Report - Unmatched Products</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            background-color: #f1f1f1;
            padding: 20px;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 5px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        h1 {
            margin-bottom: 10px;
            color: #333;
        }
        .summary {
            background: #f9f9f9;
            padding: 15px;
            margin-bottom: 30px;
            border-left: 4px solid #0073aa;
            border-radius: 3px;
        }
        .summary p {
            margin: 8px 0;
            color: #666;
        }
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        .product-card {
            border: 1px solid #ddd;
            border-radius: 5px;
            overflow: hidden;
            transition: box-shadow 0.3s ease;
        }
        .product-card:hover {
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        .product-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
            background-color: #f5f5f5;
        }
        .product-info {
            padding: 15px;
        }
        .product-name {
            font-weight: 600;
            font-size: 16px;
            margin-bottom: 8px;
            color: #333;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .product-sku {
            font-size: 13px;
            color: #999;
            margin-bottom: 10px;
        }
        .product-reason {
            font-size: 12px;
            color: #d9534f;
            margin-bottom: 12px;
            line-height: 1.4;
        }
        .edit-button {
            display: inline-block;
            background-color: #0073aa;
            color: white;
            padding: 8px 12px;
            text-decoration: none;
            border-radius: 3px;
            font-size: 13px;
            transition: background-color 0.2s;
        }
        .edit-button:hover {
            background-color: #005a87;
            color: white;
        }
        .no-image {
            width: 100%;
            height: 200px;
            background-color: #f5f5f5;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #999;
            font-size: 14px;
        }
        .footer {
            margin-top: 30px;
            text-align: center;
            color: #999;
            font-size: 12px;
            border-top: 1px solid #ddd;
            padding-top: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Reverse SKU Audit Report</h1>
        <div class="summary">
            <p><strong>Total Products Scanned:</strong> ' . absint($report['total']) . '</p>
            <p><strong>Matched with Powerall:</strong> ' . absint($report['matched']) . '</p>
            <p><strong>Unmatched Products:</strong> <strong style="color: #d9534f;">' . absint($unmatched_count) . '</strong></p>
            <p><strong>Report Generated:</strong> ' . wp_date('Y-m-d H:i:s') . '</p>
        </div>';

        if (empty($report['unmatched'])) {
            $html .= '<p style="padding: 20px; background: #dff0d8; border: 1px solid #d6e9c6; border-radius: 3px; color: #3c763d;">
                All WooCommerce products have matching Powerall records!
            </p>';
        } else {
            $html .= '<div class="products-grid">';

            foreach ($report['unmatched'] as $product) {
                $product_id = $product['product_id'];
                $woo_product = wc_get_product($product_id);

                if (!$woo_product) {
                    continue;
                }

                $image_url = '';
                $image = $woo_product->get_image_id();
                if ($image) {
                    $image_url = wp_get_attachment_url($image);
                }

                $edit_url = get_edit_post_link($product_id, 'raw');

                $html .= '<div class="product-card">
                    ' . ($image_url ? '<img src="' . esc_attr($image_url) . '" alt="' . esc_attr($product['product_name']) . '" class="product-image">' : '<div class="no-image">No Image</div>') . '
                    <div class="product-info">
                        <div class="product-name">' . esc_html($product['product_name']) . '</div>
                        ' . ($product['sku'] ? '<div class="product-sku">SKU: ' . esc_html($product['sku']) . '</div>' : '<div class="product-sku">SKU: (empty)</div>') . '
                        <div class="product-reason">' . esc_html($product['reason']) . '</div>
                        ' . ($edit_url ? '<a href="' . esc_url($edit_url) . '" class="edit-button" target="_blank">Edit Product</a>' : '') . '
                    </div>
                </div>';
            }

            $html .= '</div>';
        }

        $html .= '
        <div class="footer">
            <p>Generated by DSN Woo To Powerall Connector</p>
        </div>
    </div>
</body>
</html>';

        if (file_put_contents($html_file, $html) === false) {
            return false;
        }

        return $upload_dir['baseurl'] . '/dsn-woo-powerall-reverse-audit-report.html';
    }

    /**
     * Render the SKU match audit report beneath the Tools form.
     *
     * @param array $report
     * @return void
     */
    private function render_audit_report(array $report): void {
        $preview = array_slice($report['unmatched'], 0, 100);
        $extra   = max(0, count($report['unmatched']) - count($preview));
        ?>
        <div style="margin-top: 20px; background: #fff; padding: 16px; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
            <h3 style="margin-top: 0;"><?php esc_html_e('Audit results', 'dsn-woo-powerall'); ?></h3>
            <ul style="margin: 0 0 12px 18px;">
                <li><?php printf(esc_html__('Total Powerall records: %d', 'dsn-woo-powerall'), (int) $report['total']); ?></li>
                <li><?php printf(esc_html__('Matched via ProductCode: %d', 'dsn-woo-powerall'), (int) $report['matched_by_product_code']); ?></li>
                <li><?php printf(esc_html__('Matched via EanCode: %d', 'dsn-woo-powerall'), (int) $report['matched_by_ean_code']); ?></li>
                <li><?php printf(esc_html__('Missing both codes: %d', 'dsn-woo-powerall'), (int) $report['missing_both_codes']); ?></li>
                <li><strong><?php printf(esc_html__('Unmatched: %d', 'dsn-woo-powerall'), (int) count($report['unmatched'])); ?></strong></li>
            </ul>

            <?php if (empty($preview)) : ?>
                <p><em><?php esc_html_e('Every Powerall record found a matching WooCommerce SKU.', 'dsn-woo-powerall'); ?></em></p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('ProductCode', 'dsn-woo-powerall'); ?></th>
                            <th><?php esc_html_e('EanCode', 'dsn-woo-powerall'); ?></th>
                            <th><?php esc_html_e('Name', 'dsn-woo-powerall'); ?></th>
                            <th><?php esc_html_e('Reason', 'dsn-woo-powerall'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($preview as $row) : ?>
                            <tr>
                                <td><code><?php echo esc_html($row['product_code'] !== '' ? $row['product_code'] : '—'); ?></code></td>
                                <td><code><?php echo esc_html($row['ean_code'] !== '' ? $row['ean_code'] : '—'); ?></code></td>
                                <td><?php echo esc_html($row['name']); ?></td>
                                <td><?php echo esc_html($row['reason']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ($extra > 0) : ?>
                    <p><em><?php printf(esc_html__('Showing first %1$d of %2$d unmatched records. Remaining %3$d hidden — see plugin log for full detail.', 'dsn-woo-powerall'), count($preview), (int) count($report['unmatched']), $extra); ?></em></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Render the dedicated Log Viewer page.
     *
     * @return void
     */
    public function render_log_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $this->handle_daily_sync_cron_action();

        if (isset($_POST['clear_log']) && check_admin_referer('dsn_woo_powerall_clear_log')) {
            $this->logger->clear_log();
            delete_transient('dsn_github_latest_release_DesignStudio-Dev-Team_dsn-woo-powerall-connector');

            add_settings_error(
                'dsn_woo_powerall_messages',
                'dsn_woo_powerall_message',
                __('Log cleared and update cache reset successfully.', 'dsn-woo-powerall'),
                'updated'
            );
        }

        $this->prune_log_file_to_recent_days();
        $log_days = $this->get_recent_log_days();
        $selected_log_day = isset($_GET['log_day']) ? sanitize_text_field(wp_unslash($_GET['log_day'])) : $log_days[0]['date'];
        if (!in_array($selected_log_day, wp_list_pluck($log_days, 'date'), true)) {
            $selected_log_day = $log_days[0]['date'];
        }

        settings_errors('dsn_woo_powerall_messages');
        ?>
        <div class="wrap dsnp">
            <?php Admin_Dashboard::render_header(Admin_Dashboard::PAGE_LOGS, __('Technical log', 'dsn-woo-powerall')); ?>
            <p class="dsnp-intro"><?php esc_html_e('Every request to and answer from PowerAll, for your developer. For a readable summary, see Recent activity on the Overview.', 'dsn-woo-powerall'); ?></p>

            <?php $this->render_daily_sync_cron_status(); ?>

            <form method="post" action="">
                <?php wp_nonce_field('dsn_woo_powerall_clear_log'); ?>
                <input type="submit" name="clear_log" class="button" value="<?php esc_attr_e('Clear Log', 'dsn-woo-powerall'); ?>">
            </form>

            <div class="log-viewer" style="margin-top: 20px; background: #fff; padding: 20px; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
                <?php $this->render_log_day_tabs($log_days, $selected_log_day); ?>
                <pre style="white-space: pre-wrap; word-wrap: break-word; max-height: 600px; overflow-y: auto; margin-top: 16px;"><?php echo esc_html($this->get_log_contents($selected_log_day)); ?></pre>
            </div>
        </div>
        <?php
    }

    /**
     * Render daily product sync cron diagnostics.
     *
     * @return void
     */
    private function render_daily_sync_cron_status() {
        $hook = self::DAILY_SYNC_HOOK;
        $next_run = wp_next_scheduled($hook);
        $schedule = $next_run ? (wp_get_schedule($hook) ?: __('Unknown', 'dsn-woo-powerall')) : __('Not scheduled', 'dsn-woo-powerall');
        $last_status = get_option(self::DAILY_SYNC_LAST_STATUS_OPTION, array());
        $status = isset($last_status['status']) ? (string) $last_status['status'] : __('Never recorded', 'dsn-woo-powerall');
        $message = isset($last_status['message']) ? (string) $last_status['message'] : __('No cron run has been recorded yet.', 'dsn-woo-powerall');
        $completed_at = isset($last_status['completed_at']) && $last_status['completed_at'] !== '' ? (string) $last_status['completed_at'] : __('Never recorded', 'dsn-woo-powerall');
        $duration = isset($last_status['duration_seconds']) ? absint($last_status['duration_seconds']) : 0;
        $wp_cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
        $trigger_status = $wp_cron_disabled
            ? __('External server cron required', 'dsn-woo-powerall')
            : __('WordPress visitor-triggered cron enabled', 'dsn-woo-powerall');
        ?>
        <div style="margin: 16px 0 20px; background: #fff; padding: 16px 20px; border: 1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04);">
            <h2 style="margin-top: 0;"><?php esc_html_e('Daily Sync Cron Status', 'dsn-woo-powerall'); ?></h2>
            <table class="widefat striped" style="max-width: 900px;">
                <tbody>
                    <tr>
                        <th scope="row"><?php esc_html_e('Hook', 'dsn-woo-powerall'); ?></th>
                        <td><code><?php echo esc_html($hook); ?></code></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Schedule', 'dsn-woo-powerall'); ?></th>
                        <td><?php echo esc_html($schedule); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Next Run', 'dsn-woo-powerall'); ?></th>
                        <td>
                            <?php if ($next_run) : ?>
                                <span
                                    id="dsn-daily-sync-next-run"
                                    data-timestamp="<?php echo esc_attr($next_run); ?>"
                                    data-fallback="<?php echo esc_attr(wp_date('Y-m-d H:i:s T', $next_run)); ?>"
                                >
                                    <?php echo esc_html(wp_date('Y-m-d H:i:s T', $next_run)); ?>
                                </span>
                            <?php else : ?>
                                <?php esc_html_e('Not scheduled', 'dsn-woo-powerall'); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Last Status', 'dsn-woo-powerall'); ?></th>
                        <td><?php echo esc_html($status); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Last Completed', 'dsn-woo-powerall'); ?></th>
                        <td><?php echo esc_html($completed_at); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Last Duration', 'dsn-woo-powerall'); ?></th>
                        <td><?php echo esc_html(sprintf(_n('%d second', '%d seconds', $duration, 'dsn-woo-powerall'), $duration)); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Cron Trigger Mode', 'dsn-woo-powerall'); ?></th>
                        <td><?php echo esc_html($trigger_status); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Last Message', 'dsn-woo-powerall'); ?></th>
                        <td><?php echo esc_html($message); ?></td>
                    </tr>
                </tbody>
            </table>
            <form method="post" action="" style="margin-top: 12px;">
                <?php wp_nonce_field('dsn_woo_powerall_daily_sync_cron_action'); ?>
                <input type="hidden" name="dsn_woo_powerall_cron_action" value="repair_daily_sync">
                <input type="submit" class="button button-primary" value="<?php esc_attr_e('Enable / Repair Daily Sync Cron', 'dsn-woo-powerall'); ?>">
            </form>
            <?php if ($wp_cron_disabled) : ?>
                <p class="description"><?php esc_html_e('The plugin daily sync can still be scheduled. This site has WordPress visitor-triggered cron disabled, so the scheduled event depends on a server cron calling wp-cron.php.', 'dsn-woo-powerall'); ?></p>
            <?php endif; ?>
        </div>
        <?php if ($next_run) : ?>
            <script>
                (function() {
                    var nextRun = document.getElementById('dsn-daily-sync-next-run');
                    if (!nextRun || !nextRun.dataset.timestamp) {
                        return;
                    }

                    var timestamp = parseInt(nextRun.dataset.timestamp, 10);
                    if (!timestamp) {
                        return;
                    }

                    var date = new Date(timestamp * 1000);
                    var timeZone = '';

                    try {
                        timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
                        nextRun.textContent = date.toLocaleString(undefined, {
                            year: 'numeric',
                            month: 'short',
                            day: 'numeric',
                            hour: 'numeric',
                            minute: '2-digit',
                            second: '2-digit',
                            timeZoneName: 'short'
                        }) + (timeZone ? ' (' + timeZone + ')' : '');
                    } catch (error) {
                        nextRun.textContent = nextRun.dataset.fallback;
                    }
                })();
            </script>
        <?php endif; ?>
        <?php
    }

    /**
     * Handle daily sync cron repair action.
     *
     * @return void
     */
    private function handle_daily_sync_cron_action() {
        if (!isset($_POST['dsn_woo_powerall_cron_action'])) {
            return;
        }

        if (!check_admin_referer('dsn_woo_powerall_daily_sync_cron_action')) {
            return;
        }

        if (sanitize_key(wp_unslash($_POST['dsn_woo_powerall_cron_action'])) !== 'repair_daily_sync') {
            return;
        }

        $hook = self::DAILY_SYNC_HOOK;
        $current_schedule = wp_get_schedule($hook);

        if ($current_schedule && $current_schedule !== 'daily') {
            wp_clear_scheduled_hook($hook);
            $current_schedule = false;
        }

        if (!$current_schedule) {
            $scheduled = wp_schedule_event(time() + MINUTE_IN_SECONDS, 'daily', $hook);

            if (!$scheduled) {
                $this->logger->error('Daily product sync cron repair failed: WordPress did not schedule the event.');
                add_settings_error(
                    'dsn_woo_powerall_messages',
                    'dsn_woo_powerall_daily_sync_cron_error',
                    __('Daily sync cron could not be scheduled. Check the log for details.', 'dsn-woo-powerall'),
                    'error'
                );
                return;
            }
        }

        $next_run = wp_next_scheduled($hook);
        $this->logger->info(sprintf(
            'Daily product sync cron repair requested from admin. Schedule: %s | Next run: %s UTC | WP cron disabled: %s',
            wp_get_schedule($hook) ?: 'unknown',
            $next_run ? gmdate('Y-m-d H:i:s', $next_run) : 'not scheduled',
            (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) ? 'yes' : 'no'
        ));

        add_settings_error(
            'dsn_woo_powerall_messages',
            'dsn_woo_powerall_daily_sync_cron_repaired',
            __('Daily sync cron is scheduled. If this site uses server cron, make sure the server is calling wp-cron.php.', 'dsn-woo-powerall'),
            'updated'
        );
    }

    /**
     * Get the Log Viewer page URL.
     *
     * @return string
     */
    private function get_log_page_url() {
        return add_query_arg(array('page' => 'dsn-woo-powerall-logs'), admin_url('admin.php'));
    }


    /**
     * @return void
     */
    public function render_tenant_name_field() {
        ?>
        <input type="text" id="dsn_woo_powerall_tenant_name" name="dsn_woo_powerall_tenant_name"
               value="<?php echo esc_attr(get_option('dsn_woo_powerall_tenant_name')); ?>" class="regular-text" autocomplete="off">
        <p class="description"><?php esc_html_e('Your company\'s name in PowerAll (the "tenant"), exactly as PowerAll gave it to you.', 'dsn-woo-powerall'); ?></p>
        <?php
    }

    /**
     * @return void
     */
    public function render_token_field() {
        ?>
        <input type="password" id="dsn_woo_powerall_token" name="dsn_woo_powerall_token"
               value="<?php echo esc_attr(get_option('dsn_woo_powerall_token')); ?>" class="regular-text" autocomplete="new-password">
        <p class="description"><?php esc_html_e('The access key (API token) PowerAll created for your web shop. It is hidden for safety.', 'dsn-woo-powerall'); ?></p>
        <?php
    }


    /**
     * @return void
     */
    public function render_use_sale_price_field() {
        ?>
        <label>
            <input type="checkbox" id="dsn_woo_powerall_use_sale_price" name="dsn_woo_powerall_use_sale_price" value="1"
                   <?php checked(1, get_option('dsn_woo_powerall_use_sale_price', '1')); ?>>
            <?php esc_html_e('Update shop prices from PowerAll every night', 'dsn-woo-powerall'); ?>
        </label>
        <p class="description"><?php esc_html_e('Turn this off only if you want to set every price yourself in WooCommerce. Stock is always updated.', 'dsn-woo-powerall'); ?></p>
        <?php
    }

    /**
     * @return void
     */
    public function render_ignore_stihl_promotions_field() {
        $option = Product_Sync::IGNORE_STIHL_PROMOS_OPTION;
        $value = get_option($option, '0') === '1' ? '1' : '0';
        $choices = array(
            '0' => array(
                'title' => __('STIHL promotions', 'dsn-woo-powerall'),
                'text' => __('When STIHL runs a promotion, the shop shows the STIHL promotion price until the promotion ends. PowerAll does not change the price of those products while the promotion runs. All other prices come from PowerAll. Products that do not come from Syndified always work as in "Me, in PowerAll".', 'dsn-woo-powerall'),
            ),
            '1' => array(
                'title' => __('Me, in PowerAll', 'dsn-woo-powerall'),
                'text' => __('The normal price is the advice price (adviesprijs) in PowerAll, or the sales price (verkoopprijs) if there is no advice price. To put a product on sale, enter a promotion price (actieprijs) in PowerAll that is lower than the normal price; set it back to 0 to end the sale. Products without an actieprijs get the STIHL promotion price while a STIHL promotion runs.', 'dsn-woo-powerall'),
            ),
        );
        ?>
        <fieldset class="dsnp-choices" id="<?php echo esc_attr($option); ?>">
            <legend class="screen-reader-text"><?php esc_html_e('Who sets sale prices?', 'dsn-woo-powerall'); ?></legend>
            <?php foreach ($choices as $choice => $info) : ?>
                <label class="dsnp-choice">
                    <input type="radio" name="<?php echo esc_attr($option); ?>" value="<?php echo esc_attr($choice); ?>" <?php checked($value, (string) $choice); ?>>
                    <span>
                        <strong><?php echo esc_html($info['title']); ?></strong>
                        <span class="dsnp-choice__text"><?php echo esc_html($info['text']); ?></span>
                    </span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <p class="description"><?php esc_html_e('Prices in the shop change at the next product update: every night, or straight away with "Update now" on the Overview.', 'dsn-woo-powerall'); ?></p>
        <?php
    }

    /**
     * @return void
     */
    public function render_alert_email_field() {
        ?>
        <input type="text" class="regular-text" id="<?php echo esc_attr(Sync_Notifier::RECIPIENT_OPTION); ?>" name="<?php echo esc_attr(Sync_Notifier::RECIPIENT_OPTION); ?>"
               value="<?php echo esc_attr(get_option(Sync_Notifier::RECIPIENT_OPTION, Sync_Notifier::DEFAULT_RECIPIENT)); ?>"
               placeholder="<?php echo esc_attr(Sync_Notifier::DEFAULT_RECIPIENT); ?>">
        <p class="description"><?php
            echo esc_html(sprintf(
                /* translators: %s: default email address */
                __('These addresses get an email when a paid order does not reach PowerAll, and a daily summary when prices changed or the product update had problems. Separate several addresses with commas. If empty, emails go to %s.', 'dsn-woo-powerall'),
                Sync_Notifier::DEFAULT_RECIPIENT
            ));
        ?></p>
        <?php
    }

    /**
     * Keep only valid addresses from a comma-separated list.
     *
     * @param mixed $value Submitted value
     * @return string
     */
    public function sanitize_alert_emails($value) {
        $entries = array_filter(array_map('trim', explode(',', (string) $value)));
        $valid = array_filter(array_map('sanitize_email', $entries), 'is_email');

        if (count($valid) < count($entries)) {
            add_settings_error(
                'dsn_woo_powerall_messages',
                'invalid_alert_email',
                __('Some alert email addresses were not valid and have been removed.', 'dsn-woo-powerall')
            );
        }

        return implode(', ', $valid);
    }

    /**
     * @return void
     */
    public function render_stock_tracking_mode_field() {
        $stock_mode = Stock_Helper::get_selected_mode();
        ?>
        <select id="dsn_woo_powerall_stock_tracking_mode" name="dsn_woo_powerall_stock_tracking_mode">
            <?php foreach (Stock_Helper::get_available_modes() as $mode_key => $label) : ?>
                <option value="<?php echo esc_attr($mode_key); ?>" <?php selected($stock_mode, $mode_key); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <p class="description"><?php esc_html_e('Which stock number from PowerAll the shop uses, added up over all warehouses. If you are not sure, keep "Free stock".', 'dsn-woo-powerall'); ?></p>
        <?php
    }

    /**
     * @return void
     */
    public function render_sync_batch_size_field() {
        ?>
        <input type="number" id="dsn_woo_powerall_sync_batch_size" name="dsn_woo_powerall_sync_batch_size"
               value="<?php echo esc_attr(Product_Sync::get_batch_size()); ?>" class="small-text" min="1" max="200" step="1">
        <p class="description"><?php esc_html_e('How many products are updated in one go. Lower this if the update stops halfway on slow hosting.', 'dsn-woo-powerall'); ?></p>
        <?php
    }

    /**
     * @return void
     */
    public function render_sync_batch_delay_field() {
        ?>
        <input type="number" id="dsn_woo_powerall_sync_batch_delay" name="dsn_woo_powerall_sync_batch_delay"
               value="<?php echo esc_attr(Product_Sync::get_batch_delay_seconds()); ?>" class="small-text" min="0" max="30" step="1">
        <?php esc_html_e('seconds', 'dsn-woo-powerall'); ?>
        <p class="description"><?php esc_html_e('Rest between batches, to keep the website fast while products are updated.', 'dsn-woo-powerall'); ?></p>
        <?php
    }

    /**
     * @return void
     */
    public function render_frontend_stock_enabled_field() {
        ?>
        <label>
            <input type="checkbox" id="dsn_woo_powerall_frontend_stock_enabled" name="dsn_woo_powerall_frontend_stock_enabled" value="1"
                   <?php checked(1, get_option('dsn_woo_powerall_frontend_stock_enabled', '')); ?>>
            <?php esc_html_e('Show customers the PowerAll stock on product pages', 'dsn-woo-powerall'); ?>
        </label>
        <p class="description"><?php esc_html_e('The two settings below choose how and where it is shown.', 'dsn-woo-powerall'); ?></p>
        <?php
    }

    /**
     * @return void
     */
    public function render_frontend_stock_display_field() {
        $mode = get_option('dsn_woo_powerall_frontend_stock_display', 'combined');
        ?>
        <select id="dsn_woo_powerall_frontend_stock_display" name="dsn_woo_powerall_frontend_stock_display">
            <option value="combined" <?php selected($mode, 'combined'); ?>><?php esc_html_e('One total for all warehouses', 'dsn-woo-powerall'); ?></option>
            <option value="per_warehouse" <?php selected($mode, 'per_warehouse'); ?>><?php esc_html_e('Per warehouse, with the warehouse names', 'dsn-woo-powerall'); ?></option>
        </select>
        <p class="description"><?php esc_html_e('With more than 3 warehouses, customers see the first 3 and a "Show more" link.', 'dsn-woo-powerall'); ?></p>
        <?php
    }

    /**
     * @return void
     */
    public function render_frontend_stock_position_field() {
        $position = get_option('dsn_woo_powerall_frontend_stock_position', 'disabled');
        $options  = array(
            'below_title'        => __('Below the product title', 'dsn-woo-powerall'),
            'after_price'        => __('Below the price', 'dsn-woo-powerall'),
            'before_add_to_cart' => __('Above the "Add to cart" button', 'dsn-woo-powerall'),
            'disabled'           => __('Only where the [dsn_powerall_stock] shortcode is placed', 'dsn-woo-powerall'),
        );
        ?>
        <select id="dsn_woo_powerall_frontend_stock_position" name="dsn_woo_powerall_frontend_stock_position">
            <?php foreach ($options as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($position, $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    /**
     * Render the searchable multi-select (pill) for warehouse locations to ignore.
     *
     * @return void
     */
    public function render_warehouse_inclusion_field() {
        $known       = Stock_Helper::get_known_warehouses();
        $excluded    = Stock_Helper::get_excluded_warehouses();
        $option      = Stock_Helper::EXCLUDED_WAREHOUSES_OPTION;
        $placeholder = __('Search locations to ignore…', 'dsn-woo-powerall');
        ?>
        <input type="hidden" name="<?php echo esc_attr($option); ?>[__present]" value="1">
        <?php if (empty($known)) : ?>
            <p><em><?php esc_html_e('No warehouses found yet. They appear here after the first product update.', 'dsn-woo-powerall'); ?></em></p>
        <?php else : ?>
            <div class="dsn-picker" id="dsn-excluded-warehouses-picker">
                <select id="dsn-excluded-warehouses"
                        class="dsn-picker__native"
                        name="<?php echo esc_attr($option); ?>[excluded][]"
                        multiple="multiple"
                        data-placeholder="<?php echo esc_attr($placeholder); ?>">
                    <?php foreach ($known as $name) : ?>
                        <option value="<?php echo esc_attr($name); ?>" <?php selected(in_array($name, $excluded, true)); ?>>
                            <?php echo esc_html($name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <p class="description">
            <?php esc_html_e('Stock in these warehouses is not counted in the shop and not shown to customers. New warehouses appear here after the next product update.', 'dsn-woo-powerall'); ?>
        </p>
        <?php
    }

    /**
     * Sanitize the excluded-warehouses submission.
     * Only names that match a currently-known warehouse are accepted.
     *
     * @param mixed $value
     * @return array<int, string>
     */
    public function sanitize_excluded_warehouses($value) {
        // When no form sentinel is present (e.g. REST or programmatic update with
        // a plain array), accept a flat array of warehouse name strings directly.
        if (is_array($value) && !isset($value['__present'])) {
            // If every element is a string it is already a flat exclusion list.
            $all_strings = array_reduce($value, function ($carry, $item) {
                return $carry && is_string($item);
            }, true);
            if ($all_strings) {
                return array_values(array_unique(array_filter(array_map('trim', $value), function ($v) {
                    return $v !== '';
                })));
            }
            // Not a flat list and no sentinel — keep previous value.
            return Stock_Helper::get_excluded_warehouses();
        }

        if (!is_array($value)) {
            return Stock_Helper::get_excluded_warehouses();
        }

        // Standard form POST: $value = ['__present' => '1', 'excluded' => [...]]
        $excluded = isset($value['excluded']) && is_array($value['excluded'])
            ? array_values(array_unique(array_filter(array_map(function ($v) {
                return trim((string) $v);
            }, $value['excluded']), function ($v) {
                return $v !== '';
            })))
            : array();

        $this->logger->info('Saving excluded warehouses: ' . wp_json_encode($excluded));

        return $excluded;
    }

    /**
     * Sanitize frontend stock display mode.
     *
     * @param string $value
     * @return string
     */
    public function sanitize_frontend_stock_display($value) {
        return in_array($value, array('combined', 'per_warehouse'), true) ? $value : 'combined';
    }

    /**
     * Sanitize auto display position.
     *
     * @param string $value
     * @return string
     */
    public function sanitize_frontend_stock_position($value) {
        $valid = array('disabled', 'below_title', 'after_price', 'before_add_to_cart');
        return in_array($value, $valid, true) ? $value : 'disabled';
    }

    /**
     * Sanitize stock tracking mode.
     *
     * @param string $value
     * @return string
     */
    public function sanitize_stock_tracking_mode($value) {
        return Stock_Helper::normalize_mode($value);
    }

    /**
     * Sanitize sync batch size.
     *
     * @param mixed $value
     * @return int
     */
    public function sanitize_sync_batch_size($value) {
        $value = absint($value);

        return min(200, max(1, $value ?: Product_Sync::DEFAULT_BATCH_SIZE));
    }

    /**
     * Sanitize sync batch delay.
     *
     * @param mixed $value
     * @return int
     */
    public function sanitize_sync_batch_delay($value) {
        $value = absint($value);

        return min(30, max(0, $value));
    }

    /**
     * Render the dedicated sync progress page.
     *
     * @return void
     */
    private function render_sync_progress_page() {
        $auto_start = isset($_GET['start']) ? '1' : '0';
        ?>
        <div class="wrap dsnp">
            <?php Admin_Dashboard::render_header(Admin_Dashboard::PAGE_TOOLS, __('Update products from PowerAll', 'dsn-woo-powerall')); ?>
            <p><?php echo esc_html(sprintf(__('Products are processed in batches of %1$d with a %2$d second pause between batches to reduce timeout risk.', 'dsn-woo-powerall'), Product_Sync::get_batch_size(), Product_Sync::get_batch_delay_seconds())); ?></p>

            <div id="dsn-woo-powerall-sync-app" data-auto-start="<?php echo esc_attr($auto_start); ?>" style="max-width: 920px;">
                <div style="background:#fff; border:1px solid #ccd0d4; box-shadow: 0 1px 1px rgba(0,0,0,.04); padding:24px;">
                    <p>
                        <button type="button" class="button button-primary" id="dsn-woo-powerall-start-sync"><?php esc_html_e('Start Sync', 'dsn-woo-powerall'); ?></button>
                    </p>

                    <div style="background:#f0f0f1; width:100%; height:18px; border-radius:4px; overflow:hidden;">
                        <div class="dsn-sync-progress-bar" style="width:0%; height:100%; background:#2271b1;"></div>
                    </div>

                    <p class="dsn-sync-status" style="margin:12px 0 0;"><?php esc_html_e('Idle', 'dsn-woo-powerall'); ?></p>
                    <p class="dsn-sync-last-message" style="margin:8px 0 0; color:#50575e;"><?php esc_html_e('Manual sync has not been started yet.', 'dsn-woo-powerall'); ?></p>

                    <table class="widefat striped" style="margin-top:20px;">
                        <tbody>
                            <tr>
                                <td><strong><?php esc_html_e('Run ID', 'dsn-woo-powerall'); ?></strong></td>
                                <td class="dsn-sync-run-id">-</td>
                            </tr>
                            <tr>
                                <td><strong><?php esc_html_e('Batch', 'dsn-woo-powerall'); ?></strong></td>
                                <td><span class="dsn-sync-current-batch">0</span> / <span class="dsn-sync-total-batches">0</span></td>
                            </tr>
                            <tr>
                                <td><strong><?php esc_html_e('Products', 'dsn-woo-powerall'); ?></strong></td>
                                <td>
                                    <span class="dsn-sync-processed">0</span> / <span class="dsn-sync-total">0</span>
                                    <?php esc_html_e('processed', 'dsn-woo-powerall'); ?>
                                </td>
                            </tr>
                            <tr>
                                <td><strong><?php esc_html_e('Results', 'dsn-woo-powerall'); ?></strong></td>
                                <td>
                                    <?php esc_html_e('Updated:', 'dsn-woo-powerall'); ?> <span class="dsn-sync-updated">0</span>
                                    |
                                    <?php esc_html_e('Unchanged:', 'dsn-woo-powerall'); ?> <span class="dsn-sync-synced">0</span>
                                    |
                                    <?php esc_html_e('Skipped:', 'dsn-woo-powerall'); ?> <span class="dsn-sync-skipped">0</span>
                                    |
                                    <?php esc_html_e('Failed:', 'dsn-woo-powerall'); ?> <span class="dsn-sync-failed">0</span>
                                </td>
                            </tr>
                            <tr>
                                <td><strong><?php esc_html_e('Batch Size / Delay', 'dsn-woo-powerall'); ?></strong></td>
                                <td><span class="dsn-sync-batch-size"><?php echo esc_html(Product_Sync::get_batch_size()); ?></span> / <span class="dsn-sync-delay"><?php echo esc_html(Product_Sync::get_batch_delay_seconds()); ?></span>s</td>
                            </tr>
                            <tr>
                                <td><strong><?php esc_html_e('Last Product', 'dsn-woo-powerall'); ?></strong></td>
                                <td class="dsn-sync-last-product">-</td>
                            </tr>
                            <tr>
                                <td><strong><?php esc_html_e('Started / Completed', 'dsn-woo-powerall'); ?></strong></td>
                                <td><span class="dsn-sync-started-at">-</span> / <span class="dsn-sync-completed-at">-</span></td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="dsn-sync-errors" style="display:none; margin-top:20px;">
                        <h2 style="margin:0 0 8px;"><?php esc_html_e('Recent Errors', 'dsn-woo-powerall'); ?></h2>
                        <ul style="margin:0; padding-left:18px;"></ul>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render tabs for the recent log days.
     *
     * @param array<int, array{date: string, label: string}> $log_days
     * @param string $selected_day
     * @return void
     */
    private function render_log_day_tabs(array $log_days, $selected_day) {
        ?>
        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Log days', 'dsn-woo-powerall'); ?>">
            <?php foreach ($log_days as $day) : ?>
                <?php
                $is_active = $day['date'] === $selected_day;
                $url = add_query_arg(
                    array(
                        'page' => 'dsn-woo-powerall-logs',
                        'log_day' => $day['date'],
                    ),
                    admin_url('admin.php')
                );
                ?>
                <a class="nav-tab <?php echo $is_active ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url($url); ?>">
                    <?php echo esc_html($day['label']); ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
    }

    /**
     * Get the recent log days shown as tabs.
     *
     * @return array<int, array{date: string, label: string}>
     */
    private function get_recent_log_days() {
        $days = array();
        $now = current_time('timestamp');

        for ($i = 0; $i < self::LOG_RETENTION_DAYS; $i++) {
            $timestamp = $now - ($i * DAY_IN_SECONDS);
            $date = wp_date('Y-m-d', $timestamp);
            $days[] = array(
                'date' => $date,
                'label' => $i === 0 ? __('Today', 'dsn-woo-powerall') : wp_date('M j', $timestamp),
            );
        }

        return $days;
    }

    /**
     * Get the contents of the log file for a selected day, newest first.
     *
     * @param string $selected_day
     * @return string
     */
    private function get_log_contents($selected_day) {
        $log_file = $this->logger->get_log_file_path();

        if (!file_exists($log_file)) {
            return __('No log entries found.', 'dsn-woo-powerall');
        }

        $contents = file_get_contents($log_file);
        if ($contents === false) {
            return __('Unable to read the log file.', 'dsn-woo-powerall');
        }

        $entries = $this->split_log_entries($contents);
        if (empty($entries)) {
            return __('No log entries found.', 'dsn-woo-powerall');
        }

        $entries_for_day = array_filter($entries, function ($entry) use ($selected_day) {
            return $this->get_log_entry_date($entry) === $selected_day;
        });

        if (empty($entries_for_day)) {
            return sprintf(
                /* translators: %s: log date */
                __('No log entries found for %s.', 'dsn-woo-powerall'),
                $selected_day
            );
        }

        return implode("\n", array_reverse(array_map('trim', $entries_for_day)));
    }

    /**
     * Keep only the configured number of recent days in the log file.
     *
     * @return void
     */
    private function prune_log_file_to_recent_days() {
        $log_file = $this->logger->get_log_file_path();

        if (!file_exists($log_file)) {
            return;
        }

        $contents = file_get_contents($log_file);
        if ($contents === false || trim($contents) === '') {
            return;
        }

        $entries = $this->split_log_entries($contents);
        if (empty($entries)) {
            return;
        }

        $recent_days = wp_list_pluck($this->get_recent_log_days(), 'date');
        $retained_entries = array_filter($entries, function ($entry) use ($recent_days) {
            return in_array($this->get_log_entry_date($entry), $recent_days, true);
        });

        if (count($retained_entries) === count($entries)) {
            return;
        }

        file_put_contents($log_file, implode("\n", array_map('trim', $retained_entries)) . "\n");
    }

    /**
     * Split raw log contents into timestamped entries.
     *
     * @param string $contents
     * @return array<int, string>
     */
    private function split_log_entries($contents) {
        $entries = preg_split('/(?=^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] \[[A-Z]+\])/m', trim($contents), -1, PREG_SPLIT_NO_EMPTY);

        return is_array($entries) ? $entries : array();
    }

    /**
     * Get the date portion from a log entry timestamp.
     *
     * @param string $entry
     * @return string
     */
    private function get_log_entry_date($entry) {
        if (preg_match('/^\[(\d{4}-\d{2}-\d{2}) /', $entry, $matches)) {
            return $matches[1];
        }

        return '';
    }

    /**
     * Get the main settings page URL.
     *
     * @return string
     */
    private function get_settings_page_url() {
        return Admin_Dashboard::url(Admin_Dashboard::PAGE_SETTINGS);
    }

    /**
     * Get the sync progress page URL.
     *
     * @param bool $auto_start
     * @return string
     */
    private function get_sync_progress_url($auto_start = false) {
        $args = array(
            'page' => 'dsn-woo-powerall-tools',
            'view' => 'sync-progress',
        );

        if ($auto_start) {
            $args['start'] = 1;
        }

        return add_query_arg($args, admin_url('admin.php'));
    }

    /**
     * Get the Tools page URL.
     *
     * @return string
     */
    private function get_tools_page_url() {
        return add_query_arg(array('page' => 'dsn-woo-powerall-tools'), admin_url('admin.php'));
    }

    /**
     * Recalculate WooCommerce stock for every product that has Powerall warehouse
     * data whenever the excluded-warehouses list is changed.
     *
     * Fires on `update_option_{option}` so it runs automatically after the
     * settings page save.
     *
     * @param array $old_value Previous exclusion list.
     * @param array $new_value Updated exclusion list.
     * @return void
     */
    public function recalculate_stock_after_exclusion_change($old_value, $new_value) {
        // Normalize both to arrays for a reliable comparison.
        $old = is_array($old_value) ? $old_value : array();
        $new = is_array($new_value) ? $new_value : array();

        sort($old);
        sort($new);

        if ($old === $new) {
            return;
        }

        $this->logger->info('Excluded warehouses changed — recalculating product stock.');

        global $wpdb;

        $rows = $wpdb->get_results(
            "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_powerall_stock_warehouses'"
        );

        if (empty($rows)) {
            $this->logger->info('No products with warehouse data found. Nothing to recalculate.');
            return;
        }

        $updated = 0;

        foreach ($rows as $row) {
            $product_id = (int) $row->post_id;
            $warehouses = json_decode($row->meta_value, true);

            if (!is_array($warehouses) || empty($warehouses)) {
                continue;
            }

            $new_stock = Stock_Helper::format_stock_quantity(
                Stock_Helper::calculate_total_stock($warehouses)
            );
            $new_stock_status = floatval($new_stock) > 0 ? 'instock' : 'outofstock';

            // Use the WooCommerce product API so the inventory tab, HPOS,
            // and all WC caches are properly updated.
            $product = wc_get_product($product_id);
            if (!$product) {
                continue;
            }

            $product->set_manage_stock(true);
            $product->set_stock_quantity($new_stock);
            $product->set_stock_status($new_stock_status);
            $product->save();

            // Sync stock to WPML translations if present.
            $trid = apply_filters('wpml_element_trid', null, $product_id, 'post_product');
            if ($trid) {
                $translations = apply_filters('wpml_get_element_translations', null, $trid, 'post_product');
                if (is_array($translations)) {
                    foreach ($translations as $translation) {
                        $translated_id = (int) ($translation->element_id ?? 0);
                        if (!$translated_id || $translated_id === $product_id) {
                            continue;
                        }
                        $translated_product = wc_get_product($translated_id);
                        if (!$translated_product) {
                            continue;
                        }
                        $translated_product->set_manage_stock(true);
                        $translated_product->set_stock_quantity($new_stock);
                        $translated_product->set_stock_status($new_stock_status);
                        $translated_product->save();
                    }
                }
            }

            $updated++;
        }

        $this->logger->info(sprintf('Stock recalculation complete. Updated %d product(s).', $updated));
    }
}
