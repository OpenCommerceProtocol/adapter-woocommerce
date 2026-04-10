=== Open Commerce Protocol for WooCommerce ===
Contributors: opencommerceprotocol
Tags: ai, agents, commerce, woocommerce, ocp
Requires at least: 6.0
Tested up to: 6.7
Stable tag: 1.0.0
Requires PHP: 8.0
License: Apache-2.0

Makes your WooCommerce store agent-discoverable and agent-transactable via the Open Commerce Protocol.

== Description ==

Open Commerce Protocol (OCP) makes your WooCommerce store visible and usable by AI agents
(Claude, ChatGPT, Gemini, and any other agent using MCP, WebMCP, UCP, or A2A).

= What this plugin does =

* Automatically generates `/.well-known/ocp.json` from your WooCommerce settings
* Automatically generates `/ocp.md` (natural language store description for AI agents)
* Automatically generates `/ocp/products.jsonl` (product feed, refreshed daily)
* Optionally loads the OCP runtime script on storefront pages
* Provides A2A agent card at `/.well-known/agent.json`
* Provides UCP bridge at `/.well-known/ucp`

= Security =

* Agents cannot complete purchases — all checkout flows require human confirmation
* Rate limiting configured at 60 requests/minute by default
* No sensitive data (order history, customer data) is exposed

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`
2. Activate the plugin in WordPress admin
3. Go to WooCommerce → OCP Settings to configure
4. Your store is now agent-discoverable!

Verify at: `https://yourstore.com/.well-known/ocp.json`

== Frequently Asked Questions ==

= Does this allow AI agents to make purchases? =
No. By default, `requires_human_checkout: true` is set. Agents can search products and build carts, but all purchases require human confirmation at checkout.

= How often is the product feed updated? =
Daily via WP-Cron, and immediately when a product is saved.

= Does this slow down my store? =
No. The product feed is cached and served efficiently. The OCP runtime script is optional and loaded asynchronously.

== Changelog ==

= 1.0.0 =
* Initial release
