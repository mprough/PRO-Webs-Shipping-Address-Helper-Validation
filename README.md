# PRO-Webs Shipping Address Helper & Validation

Free Zen Cart plugin by Melanie Prough, [PRO-Webs, Inc.](https://pro-webs.net/). Version 1.0.0. [Source](https://github.com/mprough/PRO-Webs-Shipping-Address-Helper-Validation) | [Helpdesk](https://pro-webs.net/zen-cart-support-helpdesk.php)

Check the delivery address before shipping a physical order. Google Address Validation can accept the address, suggest a correction, flag a missing unit or ask the shopper to edit. The shopper can compare the two addresses. A selected correction applies to the order only. The customer's billing and saved addresses stay unchanged. Shipping quotes are refreshed and the shipping tax zone is updated when applicable. Validation cannot guarantee delivery.

## Install on staging

1. Back up the store and database. Use Zen Cart 2.1.x or 2.2.x with a PHP version supported by that release, PHP cURL, HTTPS and outbound access to Google APIs.
2. Copy the **zc_plugins** folder inside **files** to the store root, beside includes. Keep the ShippingAddressHelper/v1.0.0 directory intact. No core, template or OPC edits are needed.
3. In Admin > Modules > Plugin Manager, install and enable PRO-Webs Shipping Address Helper & Validation. Refresh admin. Grant Tools access only to trusted profiles.
4. Open Admin > Tools > Shipping Address Helper & Validation. Both Google features start off. There is no previous version to migrate.
5. Create a billing-enabled Google Cloud project. Enable [Address Validation API](https://developers.google.com/maps/documentation/address-validation/cloud-setup). For suggestions also enable [Places API (New)](https://developers.google.com/maps/documentation/places/web-service/cloud-setup). Restrict the server key to the store's outbound IP and those APIs. Save the key, then use Test saved key. This sends a public sample address and counts as a validation attempt.
6. Review [Google policies](https://developers.google.com/maps/documentation/address-validation/policies), [Places policies](https://developers.google.com/maps/documentation/places/web-service/policies) and the applicable terms. Publish customer-facing terms and privacy disclosures covering Google processing, including partial input when suggestions are enabled. Check country coverage and [Google pricing](https://developers.google.com/maps/billing-and-pricing/pricing). The plugin is free. Google charges may apply.
7. Select the shipping rules, enable validation and save. Test checkout before production.

## Settings and behavior

- Countries default to US. Enter two-letter country codes such as US,CA. Other destinations, virtual orders, billing forms, account registration and address book editing are skipped. If shipping equals billing the delivery address is checked once.
- Allow original addresses by default. Clear that option to require acceptance, a suggested correction or an edit in the supported checkout flow. A PO box block takes priority over overrides. The local check recognizes common English PO box formats. Google metadata can identify additional boxes. Missing-unit prompts, CASS for US and PR, and ZIP+4 suggestions are configurable. A missing or ambiguous state mapping can require manual editing.
- Results are reused during the checkout session while the destination and settings match. A changed destination triggers a new check. A service failure or monthly cap allows checkout by default. Disabling that fallback can stop orders during outages. Debug logging records HTTP and cURL codes only.
- Autocomplete is optional and independent. It uses Google Places suggestions and Place Details on the standard checkout shipping address form and the separate OPC shipping fields. Select the country first. Type four characters by default, then select a result to fill available address fields. Check the apartment or suite. Manual entry remains available. A shared billing form receives no suggestions.
- The store counts attempts by server calendar month, including errors. Defaults are 4,500 validations and 3,000 combined Places requests. A selection uses a details request. These are separate Google billing categories. Zero stops that service. Set Google Cloud quotas too, especially if multiple stores share a project.
- Admin > Customers > Orders shows the shipping check under delivery details when recorded, including overrides and available residential, business or PO box indicators. These indicators are informational.

## Test before going live

Try a valid address, typo, missing unit, PO box, original override, corrected ZIP and state, virtual cart and a country outside the list. Compare shipping, tax, final order, email and billing. Set the validation cap to zero and change the address to test fallback. Restore the cap. Test both registered and guest checkout if using One Page Checkout. Check the printed label with your shipping integration. Modules reading the saved address book directly can see the original. Express payment paths that skip normal checkout pages need separate testing.

Development checks used PHP 8.3, Zen Cart 2.1.0, 2.2.1 and 2.2.2 notifier and installer classes, simulated Google responses and MariaDB 10.11 offline SQL checks. Zen Cart 2.2.0 was not independently verified. OPC integration targets the 2.7.0 shipping fields and confirmation flow. Live Google calls, browser checkout, payment modules and a full store install still need staging verification.

## Data and removal

The installer adds PW_SAH_VERSION, the toolsPwSah menu entry and a prefixed pw_sah table for settings, the server key, counters and order check status. Protect database access and backups. Street, unit, city, region, postal code and country go to Google for validation. Name, email and telephone are omitted. Pending comparisons use the checkout session. The order stores the chosen delivery address. Disable in Plugin Manager to pause. Uninstall there to delete the plugin table, version marker and menu entry, then remove only its directory. Existing orders remain intact. Revoke unused keys.

## Support and change history

Version 1.0.0 introduces shipping checks, customer selection, optional autocomplete, usage controls and order status. Distributed under GPL-2.0 without warranty. Installation, configuration and customization are separate services. [Report bugs or security issues privately](https://prowebsinc.zohodesk.com/portal/en/newticket). Include Zen Cart, PHP, template and checkout versions. Remove keys and customer data from reports.
