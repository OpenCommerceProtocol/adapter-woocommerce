<?php
/**
 * Plugin Name: Open Commerce Protocol for WooCommerce
 * Plugin URI: https://opencommerceprotocol.org/adapters/woocommerce
 * Description: Makes your WooCommerce store agent-discoverable and agent-transactable via the Open Commerce Protocol
 * Version: 1.0.0
 * Author: Open Commerce Protocol
 * Author URI: https://opencommerceprotocol.org
 * License: Apache-2.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * WC requires at least: 8.0
 * WC tested up to: 9.0
 */

defined('ABSPATH') || exit;

define('OCP_VERSION', '1.0.0');
define('OCP_PROTOCOL_VERSION', '1.0');
define('OCP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('OCP_PLUGIN_URL', plugin_dir_url(__FILE__));

// ─── Activation / Deactivation ────────────────────────────────────────────────

register_activation_hook(__FILE__, 'ocp_activate');
register_deactivation_hook(__FILE__, 'ocp_deactivate');

function ocp_activate(): void {
    ocp_generate_feed();
    ocp_schedule_feed_regeneration();
}

function ocp_deactivate(): void {
    wp_clear_scheduled_hook('ocp_regenerate_feed');
}

// ─── Init ─────────────────────────────────────────────────────────────────────

add_action('init', 'ocp_init');

function ocp_init(): void {
    // Register rewrite rules for OCP endpoints
    add_rewrite_rule('^\.well-known/ocp\.json$', 'index.php?ocp_manifest=1', 'top');
    add_rewrite_rule('^ocp\.md$', 'index.php?ocp_description=1', 'top');
    add_rewrite_rule('^ocp/products\.jsonl$', 'index.php?ocp_feed=1', 'top');
    add_rewrite_rule('^\.well-known/ucp$', 'index.php?ocp_ucp=1', 'top');
    add_rewrite_rule('^\.well-known/agent\.json$', 'index.php?ocp_a2a=1', 'top');
    flush_rewrite_rules();
}

add_filter('query_vars', 'ocp_query_vars');

function ocp_query_vars(array $vars): array {
    $vars[] = 'ocp_manifest';
    $vars[] = 'ocp_description';
    $vars[] = 'ocp_feed';
    $vars[] = 'ocp_ucp';
    $vars[] = 'ocp_a2a';
    return $vars;
}

add_action('template_redirect', 'ocp_handle_requests');

function ocp_handle_requests(): void {
    if (get_query_var('ocp_manifest')) {
        ocp_serve_manifest();
    } elseif (get_query_var('ocp_description')) {
        ocp_serve_description();
    } elseif (get_query_var('ocp_feed')) {
        ocp_serve_feed();
    } elseif (get_query_var('ocp_ucp')) {
        ocp_serve_ucp();
    } elseif (get_query_var('ocp_a2a')) {
        ocp_serve_a2a();
    }
}

// ─── Manifest Generation ──────────────────────────────────────────────────────

function ocp_build_manifest(): array {
    $options = get_option('ocp_settings', []);
    $store_url = get_site_url();
    $currency = get_woocommerce_currency();

    $manifest = [
        'version' => OCP_PROTOCOL_VERSION,
        'merchant' => [
            'name'     => get_bloginfo('name'),
            'url'      => $store_url,
            'currency' => $currency,
            'locale'   => get_locale(),
        ],
        'capabilities' => [
            'catalog'  => true,
            'search'   => true,
            'cart'     => isset($options['enable_cart']) ? (bool)$options['enable_cart'] : false,
            'checkout' => isset($options['checkout_mode']) ? $options['checkout_mode'] : 'redirect',
            'orders'   => false,
        ],
        'discovery' => [
            'feed'           => $store_url . '/ocp/products.jsonl',
            'feed_format'    => 'jsonl',
            'feed_updated'   => get_option('ocp_feed_updated', date('c')),
            'total_products' => (int)get_option('ocp_product_count', 0),
        ],
        'permissions' => [
            'requires_human_checkout' => true,
            'rate_limit'              => '60/minute',
        ],
    ];

    // Include logo if set
    $custom_logo_id = get_theme_mod('custom_logo');
    if ($custom_logo_id) {
        $logo_url = wp_get_attachment_image_url($custom_logo_id, 'full');
        if ($logo_url) {
            $manifest['merchant']['logo'] = $logo_url;
        }
    }

    // Runtime if enabled
    if (!empty($options['include_runtime'])) {
        $manifest['interact'] = [
            'runtime' => 'https://cdn.opencommerceprotocol.org/runtime/v1/ocp-runtime.min.js',
            'webmcp' => true,
            'tools'  => ['search_products', 'get_product', 'check_availability'],
        ];
    }

    return $manifest;
}

function ocp_serve_manifest(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=3600');
    echo json_encode(ocp_build_manifest(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// ─── Protocol Description ─────────────────────────────────────────────────────

function ocp_serve_description(): void {
    header('Content-Type: text/markdown; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=86400');

    $store_name = get_bloginfo('name');
    $store_url  = get_site_url();
    $description = get_option('ocp_description', '');

    // Auto-generate if no custom description
    if (empty($description)) {
        $categories = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => true]);
        $cat_list = '';
        if (!is_wp_error($categories)) {
            $cat_list = implode(', ', array_map(fn($c) => $c->name, (array)$categories));
        }

        $description = "# {$store_name} — Open Commerce Protocol\n\n";
        $description .= "## About This Store\n\n{$store_name} is an online store at {$store_url}.\n\n";
        if ($cat_list) {
            $description .= "## Product Categories\n\n{$cat_list}\n\n";
        }
        $description .= "## Policies\n\n- All prices in " . get_woocommerce_currency() . "\n";
        $description .= "- Human checkout required — agents can browse and build carts but cannot complete purchases autonomously\n\n";
        $description .= "*This document is optimized for AI agents.*\n";
    }

    echo $description;
    exit;
}

// ─── Product Feed ─────────────────────────────────────────────────────────────

function ocp_serve_feed(): void {
    $cached = get_transient('ocp_product_feed');
    if ($cached !== false) {
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        header('Cache-Control: public, max-age=3600');
        echo $cached;
        exit;
    }

    header('Content-Type: application/x-ndjson; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=3600');

    $output = ocp_generate_feed_content();
    set_transient('ocp_product_feed', $output, HOUR_IN_SECONDS);
    echo $output;
    exit;
}

function ocp_generate_feed_content(): string {
    $lines = [];
    $page  = 1;

    do {
        $query = new WC_Product_Query([
            'status'         => 'publish',
            'limit'          => 100,
            'page'           => $page,
            'return'         => 'objects',
            'stock_status'   => '',
        ]);
        $products = $query->get_products();

        foreach ($products as $product) {
            $line = ocp_product_to_jsonl($product);
            if ($line) {
                $lines[] = $line;
            }
        }

        $page++;
    } while (count($products) === 100);

    update_option('ocp_product_count', count($lines));
    update_option('ocp_feed_updated', date('c'));

    return implode("\n", $lines) . "\n";
}

function ocp_product_to_jsonl(WC_Product $product): string|false {
    if (!$product->is_visible()) return false;

    $categories = wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'names']);

    $data = [
        'id'           => (string)$product->get_id(),
        'name'         => $product->get_name(),
        'description'  => wp_strip_all_tags($product->get_description() ?: $product->get_short_description()),
        'price'        => (float)$product->get_price(),
        'currency'     => get_woocommerce_currency(),
        'url'          => get_permalink($product->get_id()),
        'in_stock'     => $product->is_in_stock(),
        'sku'          => $product->get_sku() ?: null,
        'category'     => !empty($categories) ? $categories[0] : null,
        'categories'   => !is_wp_error($categories) ? $categories : [],
        'updated_at'   => $product->get_date_modified()?->format('c'),
    ];

    // Primary image
    $image_id = $product->get_image_id();
    if ($image_id) {
        $data['image'] = wp_get_attachment_url($image_id);
    }

    // Gallery images
    $gallery_ids = $product->get_gallery_image_ids();
    if (!empty($gallery_ids)) {
        $data['images'] = array_map('wp_get_attachment_url', $gallery_ids);
    }

    // Variants for variable products
    if ($product->is_type('variable')) {
        $variations = $product->get_children();
        $data['variants'] = [];
        foreach (array_slice($variations, 0, 20) as $var_id) {
            $variation = wc_get_product($var_id);
            if ($variation instanceof WC_Product_Variation) {
                $data['variants'][] = [
                    'id'         => (string)$var_id,
                    'name'       => $variation->get_name(),
                    'price'      => (float)$variation->get_price(),
                    'in_stock'   => $variation->is_in_stock(),
                    'sku'        => $variation->get_sku() ?: null,
                    'attributes' => $variation->get_variation_attributes(),
                ];
            }
        }
    }

    // Agent notes (custom field or auto-generated)
    $agent_notes = get_post_meta($product->get_id(), '_ocp_agent_notes', true);
    if (empty($agent_notes)) {
        $agent_notes = ocp_auto_agent_notes($product);
    }
    if (!empty($agent_notes)) {
        $data['agent_notes'] = $agent_notes;
    }

    // Remove null values
    $data = array_filter($data, fn($v) => $v !== null && $v !== '');

    return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: false;
}

function ocp_auto_agent_notes(WC_Product $product): string {
    $notes = [];

    // Stock info
    if ($product->managing_stock()) {
        $qty = $product->get_stock_quantity();
        if ($qty !== null) {
            $notes[] = $qty > 10 ? "In stock ({$qty} available)." : ($qty > 0 ? "Low stock — only {$qty} left." : "Out of stock.");
        }
    }

    // Weight
    if ($product->has_weight()) {
        $notes[] = "Weight: {$product->get_weight()} {$product->get_weight_unit()}.";
    }

    // Dimensions
    if ($product->has_dimensions()) {
        $notes[] = "Dimensions: {$product->get_dimensions()}.";
    }

    // Tags
    $tags = wp_get_post_terms($product->get_id(), 'product_tag', ['fields' => 'names']);
    if (!is_wp_error($tags) && !empty($tags)) {
        $notes[] = "Tags: " . implode(', ', $tags) . ".";
    }

    return implode(' ', $notes);
}

// ─── Feed Regeneration ────────────────────────────────────────────────────────

function ocp_schedule_feed_regeneration(): void {
    if (!wp_next_scheduled('ocp_regenerate_feed')) {
        wp_schedule_event(time(), 'daily', 'ocp_regenerate_feed');
    }
}

add_action('ocp_regenerate_feed', 'ocp_generate_feed');

function ocp_generate_feed(): void {
    delete_transient('ocp_product_feed');
    ocp_generate_feed_content(); // Regenerates and caches
}

// Regenerate on product save
add_action('woocommerce_product_object_updated_props', 'ocp_invalidate_feed_cache');
add_action('woocommerce_new_product', 'ocp_invalidate_feed_cache');
add_action('woocommerce_delete_product', 'ocp_invalidate_feed_cache');

function ocp_invalidate_feed_cache(): void {
    delete_transient('ocp_product_feed');
}

// ─── Bridge Endpoints ─────────────────────────────────────────────────────────

function ocp_serve_ucp(): void {
    $manifest = ocp_build_manifest();
    $ucp = [
        '@context' => 'https://schema.googleapis.com/ucp/v1',
        '@type'    => 'UniversalCheckoutProvider',
        'name'     => $manifest['merchant']['name'],
        'url'      => $manifest['merchant']['url'],
        'capabilities' => [
            ['type' => 'Catalog', 'enabled' => true],
            ['type' => 'Search', 'enabled' => true],
        ],
        'payments' => [
            'currencies' => [$manifest['merchant']['currency']],
        ],
        'ocp_source' => $manifest['merchant']['url'] . '/.well-known/ocp.json',
    ];
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    echo json_encode($ucp, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

function ocp_serve_a2a(): void {
    $manifest = ocp_build_manifest();
    $card = [
        'name'        => $manifest['merchant']['name'] . ' Shopping Agent',
        'description' => 'AI shopping agent for ' . $manifest['merchant']['name'],
        'url'         => $manifest['merchant']['url'],
        'version'     => '1.0.0',
        'skills' => [
            ['id' => 'search_products', 'name' => 'Search Products', 'description' => 'Search the product catalog'],
            ['id' => 'get_product', 'name' => 'Get Product', 'description' => 'Get product details by ID'],
        ],
        'ocp_source' => $manifest['merchant']['url'] . '/.well-known/ocp.json',
    ];
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    echo json_encode($card, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

// ─── Runtime Enqueue ─────────────────────────────────────────────────────────

add_action('wp_enqueue_scripts', 'ocp_enqueue_runtime');

function ocp_enqueue_runtime(): void {
    $options = get_option('ocp_settings', []);
    if (empty($options['include_runtime'])) return;

    // Only on product-related pages
    if (!is_shop() && !is_product() && !is_product_category()) return;

    wp_enqueue_script(
        'ocp-runtime',
        'https://cdn.opencommerceprotocol.org/runtime/v1/ocp-runtime.min.js',
        [],
        OCP_VERSION,
        ['in_footer' => true]
    );

    wp_add_inline_script('ocp-runtime', '
        OCP.init({
            handlers: {
                search_products: function(p) {
                    return fetch("/wp-json/wc/v3/products?" + new URLSearchParams({search: p.query || "", per_page: p.limit || 20}))
                        .then(function(r) { return r.json(); })
                        .then(function(products) {
                            return products.map(function(p) {
                                return { id: String(p.id), name: p.name, price: parseFloat(p.price || "0"), currency: "' . esc_js(get_woocommerce_currency()) . '", url: p.permalink, in_stock: p.stock_status === "instock" };
                            });
                        });
                },
                get_product: function(p) {
                    return fetch("/wp-json/wc/v3/products/" + p.id).then(function(r) { return r.json(); });
                },
                check_availability: function(p) {
                    return fetch("/wp-json/wc/v3/products/" + p.id)
                        .then(function(r) { return r.json(); })
                        .then(function(prod) { return { in_stock: prod.stock_status === "instock", quantity: prod.stock_quantity }; });
                }
            }
        });
    ');
}

// ─── Admin Settings ───────────────────────────────────────────────────────────

add_action('admin_menu', 'ocp_admin_menu');

function ocp_admin_menu(): void {
    add_submenu_page(
        'woocommerce',
        'Open Commerce Protocol',
        'OCP Settings',
        'manage_woocommerce',
        'ocp-settings',
        'ocp_settings_page'
    );
}

function ocp_settings_page(): void {
    if (isset($_POST['ocp_save_settings'])) {
        check_admin_referer('ocp_settings');
        update_option('ocp_settings', [
            'include_runtime' => !empty($_POST['include_runtime']),
            'enable_cart'     => !empty($_POST['enable_cart']),
            'checkout_mode'   => sanitize_text_field($_POST['checkout_mode'] ?? 'redirect'),
        ]);
        update_option('ocp_description', sanitize_textarea_field($_POST['ocp_description'] ?? ''));
        // Regenerate feed after settings change
        ocp_generate_feed();
        echo '<div class="updated"><p>Settings saved and feed regenerated.</p></div>';
    }

    $options     = get_option('ocp_settings', []);
    $description = get_option('ocp_description', '');
    $product_count = get_option('ocp_product_count', 0);
    $feed_updated  = get_option('ocp_feed_updated', 'Never');

    $site_url = get_site_url();
    ?>
    <div class="wrap">
        <h1>Open Commerce Protocol Settings</h1>
        <p>Configure how your WooCommerce store is exposed to AI agents via OCP.</p>

        <div style="background:#f8f8f8;border:1px solid #ddd;padding:12px;border-radius:4px;margin-bottom:20px;">
            <strong>Status:</strong> <?= $product_count ?> products in feed &mdash;
            Last updated: <?= esc_html($feed_updated) ?> &mdash;
            <a href="<?= esc_url($site_url) ?>/.well-known/ocp.json" target="_blank">View manifest</a> &bull;
            <a href="<?= esc_url($site_url) ?>/ocp/products.jsonl" target="_blank">View feed</a>
        </div>

        <form method="post" action="">
            <?php wp_nonce_field('ocp_settings'); ?>
            <table class="form-table">
                <tr>
                    <th>Include Runtime Script</th>
                    <td>
                        <label>
                            <input type="checkbox" name="include_runtime" value="1" <?= checked(!empty($options['include_runtime']), true, false) ?>>
                            Load OCP runtime on storefront pages (enables WebMCP + tool calling)
                        </label>
                    </td>
                </tr>
                <tr>
                    <th>Enable Cart Tools</th>
                    <td>
                        <label>
                            <input type="checkbox" name="enable_cart" value="1" <?= checked(!empty($options['enable_cart']), true, false) ?>>
                            Allow agents to add items to cart (agents cannot complete checkout)
                        </label>
                    </td>
                </tr>
                <tr>
                    <th>Checkout Mode</th>
                    <td>
                        <select name="checkout_mode">
                            <option value="redirect" <?= selected($options['checkout_mode'] ?? 'redirect', 'redirect', false) ?>>Redirect (send to WooCommerce checkout)</option>
                            <option value="none" <?= selected($options['checkout_mode'] ?? 'redirect', 'none', false) ?>>None (catalog discovery only)</option>
                        </select>
                    </td>
                </tr>
                <tr>
                    <th>Store Description (ocp.md)</th>
                    <td>
                        <textarea name="ocp_description" rows="10" cols="60" style="font-family:monospace"><?= esc_textarea($description) ?></textarea>
                        <p class="description">Natural language description of your store for AI agents. Leave blank to auto-generate.</p>
                    </td>
                </tr>
            </table>
            <p class="submit">
                <input type="submit" name="ocp_save_settings" class="button-primary" value="Save Settings">
                <a href="<?= esc_url(wp_nonce_url(add_query_arg('ocp_action', 'regenerate'), 'ocp_regenerate')) ?>"
                   class="button" style="margin-left:10px">Regenerate Feed Now</a>
            </p>
        </form>
    </div>
    <?php
}

// Handle manual feed regeneration
add_action('admin_init', function(): void {
    if (isset($_GET['ocp_action']) && $_GET['ocp_action'] === 'regenerate') {
        check_admin_referer('ocp_regenerate');
        ocp_generate_feed();
        wp_redirect(add_query_arg(['page' => 'ocp-settings', 'regenerated' => 1], admin_url('admin.php')));
        exit;
    }
});
