# Open Commerce Protocol for WooCommerce

WordPress plugin that makes your WooCommerce store discoverable and shoppable by AI agents via the [Open Commerce Protocol](https://opencommerceprotocol.org).

## Requirements

- WordPress 6.0+
- PHP 8.0+
- WooCommerce 8.0+

## Installation

1. Download the plugin files to `/wp-content/plugins/open-commerce-protocol/`
2. Activate the plugin through the **Plugins** menu in WordPress
3. Go to **WooCommerce > OCP Settings** to configure

## What It Does

Once activated, the plugin automatically exposes the following OCP endpoints on your site:

| Endpoint | Description |
|----------|-------------|
| `/.well-known/ocp.json` | OCP manifest -- tells AI agents what your store supports |
| `/ocp.md` | Natural language store description optimized for AI agents |
| `/ocp/products.jsonl` | Full product catalog as a JSONL feed |
| `/.well-known/ucp` | Universal Checkout Provider bridge endpoint |
| `/.well-known/agent.json` | A2A (Agent-to-Agent) card for agent discovery |

## Configuration

All settings are available under **WooCommerce > OCP Settings** in the WordPress admin.

**Include Runtime Script** -- Load the OCP runtime JavaScript on storefront pages (shop, product, and category pages). This enables WebMCP and tool calling, allowing AI agents to interact with your store in real time.

**Enable Cart Tools** -- Allow agents to add items to the shopping cart. Agents cannot complete checkout -- human checkout is always required.

**Checkout Mode** -- Choose how agents handle checkout:
- **Redirect** -- Sends the user to the standard WooCommerce checkout page
- **None** -- Catalog discovery only, no checkout capability

**Store Description** -- Custom markdown description of your store for AI agents. Leave blank to auto-generate one from your store name, categories, and currency.

## Features

**Product Feed Generation** -- Automatically generates a JSONL feed of all published products, including name, price, availability, SKU, categories, images, and variants (for variable products). The feed is cached and regenerated daily via WP-Cron.

**Automatic Feed Invalidation** -- The product feed cache is cleared whenever a product is created, updated, or deleted, so agents always see up-to-date data.

**Agent Notes** -- Add AI-optimized product descriptions using the `_ocp_agent_notes` custom field on any product. If no custom notes are set, the plugin auto-generates notes from stock level, weight, dimensions, and tags.

**Variable Product Support** -- Variable products include up to 20 variants in the feed, each with their own price, stock status, SKU, and attributes.

**Bridge Endpoints** -- Serves UCP and A2A bridge endpoints so your store is compatible with multiple agent discovery protocols.

**Manual Feed Regeneration** -- Click "Regenerate Feed Now" in the settings page to rebuild the product feed on demand.

## License

Apache-2.0
