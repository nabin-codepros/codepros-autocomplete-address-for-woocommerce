=== Address Autocomplete for WooCommerce ===
Contributors: codeprosai
Tags:  woocommerce, address autocomplete, checkout, google places, autofill
Requires at least: 6.6
Tested up to: 7.1
Stable tag: 1.2.5
Requires PHP: 7.4
WC requires at least: 5.0
WC tested up to: 11.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Google Places address autocomplete for WooCommerce checkout. Billing autocomplete free; unlock shipping with Pro. Classic + block checkout.

== Description ==

Every extra field on your checkout is a chance for a customer to mistype, give up, or enter an address that creates problems later. **Address Autocomplete for WooCommerce** lets shoppers pick their address from Google Places suggestions as they type — then automatically fills in the city, postcode, and state for them.

The result: a faster checkout, fewer fat-finger typos in address fields, and less time your team spends deciphering what a customer actually meant to type.

Built for real stores. Works with both the classic WooCommerce checkout and the modern block (Gutenberg) checkout, on any WooCommerce-compatible theme.

#### Free vs Pro

**Billing address autocomplete is free, forever** — no account, no trial, no time limit. Install it and it works.

**Pro unlocks shipping address autocomplete** — so customers shipping to a different address get the same one-tap autofill. Pro also adds priority support, and the Agency plan adds unlimited sites and WordPress Multisite support.

See plans on the [CodePros pricing page](https://store.codepros.ai/codepros-autocomplete-address-for-woocommerce).

#### Why store owners use it

- **Faster checkout** — customers select an address instead of typing every field by hand
- **Fewer address-entry typos** — autofill puts the city, postcode, and state in the right fields automatically
- **Smoother experience** — one less point of friction between cart and confirmation
- **Respects your store setup** — suggestions only appear for the countries you sell to

#### Features

- **Google Places integration** — accurate address suggestions powered by the Google Places API
- **Classic + block checkout** — automatically detects your checkout type and loads the right implementation
- **Billing address autocomplete (free)** — enable autocomplete on billing fields at no cost
- **Shipping address autocomplete (Pro)** — unlock autocomplete on shipping fields with a Pro license
- **Auto-fill** — populates city, postcode, and state when an address is selected
- **Country-aware** — respects the country restrictions set in your WooCommerce settings, and updates suggestions when the customer changes country
- **Lightweight** — scripts load only on the checkout page, and only when an API key is set and at least one address type is enabled
- **Simple setup** — native WooCommerce settings tab; configure your API key and toggle features in minutes

#### How It Works

Add your Google Places API key and enable autocomplete for billing (free). As customers begin typing an address at checkout they'll see Google Places suggestions; selecting one fills in the city, postcode, and state automatically. The plugin detects whether your store uses the classic or block checkout and loads the appropriate implementation, and only ever loads its scripts on the checkout page. To extend the same experience to shipping addresses, activate a Pro license.

#### Requirements

- WooCommerce 5.0 or higher, installed and active
- A Google Places API key ([Google Cloud Console](https://console.cloud.google.com/))
- PHP 7.4 or higher
- WordPress 6.6 or higher

== External services ==

This plugin connects to the Google Maps/Places API to provide address autocomplete on the checkout form. When the feature is enabled and a customer types in an address field, the plugin sends the address query to Google's servers. Google may also collect the user's IP address and approximate location to return relevant suggestions. This service is provided by Google LLC. See the [Google Maps Platform Terms of Service](https://cloud.google.com/maps-platform/terms) and the [Google Privacy Policy](https://policies.google.com/privacy).

This plugin also connects to the CodePros License API (`https://api.store.codepros.ai`) to activate, validate, and deactivate Pro license keys. License requests may include the license key, the generated license key ID, the license key instance ID returned by activation, and the site name/identifier used for activation. The free version's billing autocomplete works without contacting the License API. No customer address data is sent to the CodePros License API.

Example usage in the plugin:
include/AutocompleteAddress.php – Loads the Google Maps JavaScript API with the Places library
include/LicenseManager.php – Validates Pro license keys against the CodePros License API

== Installation ==

#### Automatic Installation

1. Log in to your WordPress admin panel
2. Navigate to Plugins > Add New
3. Search for "Address Autocomplete for WooCommerce CodePros"
4. Click "Install Now" and then "Activate"

#### Manual Installation

1. Upload the plugin files to `/wp-content/plugins/codepros-autocomplete-address-for-woocommerce`, or install through the WordPress plugins screen
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Go to WooCommerce > Settings > Autocomplete Address to configure

#### Configuration

1. Obtain a Google Places API key from the [Google Cloud Console](https://console.cloud.google.com/)
  - Create or select a project
  - Enable the **Maps JavaScript API** and **Places API (New)**
  - Create an API key, and optionally restrict it to your domain. If you set API restrictions on the key, allow both Maps JavaScript API and Places API (New).
2. Navigate to WooCommerce > Settings > Autocomplete Address
3. Enter your Google Places API key
4. Enable autocomplete for billing (free). Shipping autocomplete unlocks with a Pro license.
5. Click "Save Changes"

== Frequently Asked Questions ==

= What's free and what's paid? =
Billing-address autocomplete is free forever — no trial, no account. Shipping-address autocomplete is a Pro feature: the shipping toggle is visible in settings and unlocks when you activate a Pro license. The Agency plan adds unlimited sites and WordPress Multisite support.

= Does this validate or verify addresses? =
No. The plugin provides address *autocomplete* using Google Places suggestions and auto-fills the city, postcode, and state when a customer selects a suggestion. It does not validate, verify, or correct addresses after entry.

= Do I need a Google API key? =
Yes. You need a valid Google Places API key, available free from the [Google Cloud Console](https://console.cloud.google.com/). Enable the Maps JavaScript API and Places API (New) for your project. This applies to both the free and Pro features.

= I have an older API key that only has the legacy Places API enabled. Will it still work? =
Yes. The plugin uses Places API (New) when your key supports it, and automatically falls back to the legacy Places API when it doesn't, so existing keys keep working with no changes. The "Verify" button next to the API key field tells you which API your key works with. We recommend enabling Places API (New) for your project when you can, since new Google Cloud projects can only enable the new API.

= Does it work with the WooCommerce block checkout? =
Yes. The plugin fully supports the WooCommerce Blocks (Gutenberg) checkout as well as the classic checkout, and detects which one your store uses automatically.

= Does it work with all WooCommerce themes? =
Yes. It uses standard WooCommerce checkout field IDs and hooks, so it works across WooCommerce-compatible themes.

= Can I use it for billing only? =
Yes — billing autocomplete is the free feature and works on its own. Shipping autocomplete is added with Pro.

= Does it respect my store's country restrictions? =
Yes. Suggestions only appear for countries enabled in your WooCommerce settings, and update when the customer changes country.

= Will it slow down my checkout? =
No. Scripts load only on the checkout page, in the footer, and only when an API key is set and at least one address type is enabled.

= Is there a cost for the Google Places API? =
Google Places uses usage-based pricing. See the [Google Places API pricing page](https://developers.google.com/maps/documentation/places/web-service/pricing). Google provides free credits for new accounts, which may be enough for small to medium stores.

= How do I upgrade to Pro? =
Get a license from the [CodePros pricing page](https://store.codepros.ai/codepros-autocomplete-address-for-woocommerce), then go to WooCommerce > Settings > Autocomplete Address, enter your key in the License Key field, and click "Activate". Shipping autocomplete unlocks once the key is verified.

= Do I need Pro to run on multiple sites? =
The free billing autocomplete can be used on any site. Pro licenses are per the plan you choose — single site, five sites, or the Agency plan for unlimited sites and WordPress Multisite. See the pricing page for details.

= Is my license key stored securely? =
Yes. License keys are encrypted with authenticated AES-256-GCM before storage, seeded with your WordPress authentication keys.

== Screenshots ==
1. Settings page — enable billing (free) and shipping (Pro), and activate a license
2. Address autocomplete suggestions on the WooCommerce checkout page
3. Configure Address Autocomplete for Multisite Network
4. Admin notice showing a Google Maps API key authentication failure

== Changelog ==

= 1.2.5 =
* New: Support for Google Places API (New) — API keys from new Google Cloud projects now work out of the box
* Improved: Existing API keys that only have the legacy Places API enabled keep working automatically, no changes needed
* Improved: The "Verify" button now checks Places API (New), then the legacy Places API, and tells you which one your key works with
* Improved: The API key is now partially masked on the settings page
* Improved: With Places API (New), address lookups request only the fields the checkout uses and start after 3 characters, reducing requests to Google
* Fixed: Changing the country or ticking "Ship to a different address" on the classic checkout no longer adds a duplicate autocomplete to the address field
* Fixed: Temporary connection or Google errors no longer switch off checkout autocomplete with a "key rejected" notice

= 1.2.4 =
* New: An optional, dismissible request to review the plugin on WordPress.org, shown on WooCommerce admin screens only after the plugin has been set up and active for at least 7 days

= 1.2.3 =
* New: "Get Pro" link on premium-only settings and in the inactive shipping autocomplete warning
* Improved: Clearer license notices and updated pricing page links

= 1.2.2 =
* Fixed: Address line 1 (block and classic checkout) was filled with the full formatted address (street, city, state, ZIP) instead of just the street, causing city/state/ZIP to appear twice on orders and shipping labels

= 1.2.1 =
* Improved: Updated plugin tags for discoverability

= 1.2 =
* Changed: Moved from a 7-day trial to a freemium model — billing address autocomplete is now free forever; shipping address autocomplete is a Pro feature
* New: Shipping toggle is visible in the free version with an upgrade prompt
* New: A stale "API key rejected" flag is now cleared on every subsite inheriting the network-default key when that default is updated
* Improved: Free billing autocomplete no longer requires contacting the license API
* Improved: The "Verify" API key button now checks the correct capability depending on whether it's used on the site settings tab or the Network Admin page
* Improved: The Google API key health check now runs weekly

= 1.1.4 =
Fixed: Address fields now display more smoothly during checkout initialization.

= 1.1.3 =
* Tested up to WordPress 7.0

= 1.1.2 =
* Improved: License activation lockout window reduced from 5 minutes to 1 minute

= 1.1 =
* Fixed: License activation, deactivation, and notice dismissal now use `manage_woocommerce` capability checks for correct WooCommerce admin access
* Improved: License activation now sends the site identifier to the CodePros License API
* Improved: License instance ID is stored from the activation API response and reused during deactivation, removing the secondary license-instance lookup
* Improved: Admin license notices are now displayed only on the Autocomplete Address settings tab instead of all admin pages
* Improved: License activation lockout window reduced from 1 hour to 5 minutes

= 1.0.0 =
* New: Full support for WooCommerce Blocks (Gutenberg) block-based checkout
* New: Built-in license management system with 7-day free trial
* New: Remote license validation via CodePros License API with daily background checks
* New: License status badge in the settings page (trial active/expired/licensed/invalid)
* New: Admin notices for license status (trial countdown, expiry warning, activation confirmation)
* New: AES-256-CBC encryption for secure license key storage in the database
* New: Rate limiting on license activation (5 attempts per hour) to prevent abuse
* New: Action Scheduler integration for daily license validation background task
* New: License activation/deactivation via AJAX with inline status messaging
* Improved: Script loading now gated behind license/trial status check
* Improved: Block checkout implementation uses MutationObserver for async DOM handling
* Improved: React-controlled input support in block checkout via native setter descriptors and wp.data store updates

== Upgrade Notice ==

= 1.2.5 =
Adds support for Google Places API (New). Existing API keys keep working.

= 1.2 =
Billing autocomplete is now free forever (no more trial). Shipping autocomplete becomes a Pro feature. Existing installs: billing keeps working with no license required.


