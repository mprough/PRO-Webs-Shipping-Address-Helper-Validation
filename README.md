# PRO-Webs Shipping Address Helper & Validation

Free Zen Cart plugin by Melanie Prough, [PRO-Webs, Inc.](https://pro-webs.net/). Version 1.0.0. [Source](https://github.com/mprough/PRO-Webs-Shipping-Address-Helper-Validation) | [Helpdesk](https://pro-webs.net/zen-cart-support-helpdesk.php)

Check the delivery address before shipping a physical order. Google Address Validation can accept the address, suggest a correction, flag a missing unit or ask the shopper to edit. The shopper can compare the two addresses. A selected correction applies to the order only. The customer's billing and saved addresses stay unchanged. Shipping quotes are refreshed and the shipping tax zone is updated when applicable. Validation cannot guarantee delivery.

## Install on staging

1. Back up the store and database. Use Zen Cart 2.1.x or 2.2.x with a PHP version supported by that release, PHP cURL, HTTPS and outbound access to Google APIs.
2. Copy the **zc_plugins** folder inside **files** to the store root, beside includes. Keep the ShippingAddressHelper/v1.0.0 directory intact. No core, template or OPC edits are needed.
3. In Admin > Modules > Plugin Manager, install and enable PRO-Webs Shipping Address Helper & Validation. Refresh admin. Grant Tools access only to trusted profiles.
4. Open Admin > Tools > Shipping Address Helper & Validation. Both Google features start off. There is no previous version to migrate.
5. Leave both features off while setting up the key. If you want address suggestions as well as validation, **you must enable both switches** in the shipping rules after the connection test.

## Set up Google Cloud

1. Open [Google Cloud Console](https://console.cloud.google.com/). Choose a project and note its project ID. Check it again after Maps onboarding and before creating credentials. Google may open a different project such as My First Project.
2. Confirm that [Billing](https://console.cloud.google.com/billing) is active and linked to that project. An active trial worked in testing. The trial credit and monthly Maps allowances are separate. To continue after the trial expires or its credit runs out, switch to a paid billing account before that happens. See [trial terms](https://cloud.google.com/free/docs/free-cloud-features).
3. In APIs & Services > Library, enable [Address Validation API](https://console.cloud.google.com/apis/library/addressvalidation.googleapis.com). For autocomplete also enable [Places API (New)](https://console.cloud.google.com/apis/library/places.googleapis.com). A **Manage** button means the API is already enabled. Places Aggregate API is unnecessary.
4. In [Credentials](https://console.cloud.google.com/apis/credentials), open the key created during onboarding or create a dedicated API key. Click the key name to edit it. This plugin uses a server key. No OAuth consent screen is needed.
5. Under **Application restrictions**, select **IP addresses**. Add the store server's public outbound addresses using the checks below. Website referrer restrictions do not apply to these server-side PHP calls.
6. Under **API restrictions**, keep only **Address Validation API** and, if using suggestions, **Places API (New)**. Onboarding can preselect many APIs. Save the restrictions and allow a few minutes for changes to take effect.

### Check IPv4 and IPv6

In a terminal on the store server, run these commands without an API key. The first shows public IPv4. The others show which local source address cURL chooses for each Google service.

```bash
curl -4 -fsS https://api.ipify.org
echo
curl -sS -o /dev/null -w 'Validation source IP: %{local_ip}\n' https://addressvalidation.googleapis.com/
curl -sS -o /dev/null -w 'Places source IP: %{local_ip}\n' https://places.googleapis.com/
```

A server can have a valid IPv4 address and still connect to Google over IPv6. In our test, allowing only IPv4 produced HTTP 403 with ACCESS_DENIED. Adding the server's public outbound IPv6 address alongside IPv4 resolved it. Keep both if the server uses both.

Local addresses can differ from what Google sees behind NAT, proxies or containers. Ask your host to confirm the stable public outbound IPs used by the store's PHP process if uncertain. Avoid entering a home IP, a CDN address or a private network address. See [Google's key security guidance](https://developers.google.com/maps/api-security-best-practices).

### Costs and privacy

The plugin is free. Google currently includes 5,000 monthly Address Validation Pro requests under global pricing. Google can charge for excess usage. Places Autocomplete and Place Details have their own billing rules. Check [current pricing](https://developers.google.com/maps/billing-and-pricing/pricing) and set appropriate project quotas. Store counters cannot enforce a billing-account-wide limit.

Before enabling customer requests, review [Address Validation policies](https://developers.google.com/maps/documentation/address-validation/policies), [Places policies](https://developers.google.com/maps/documentation/places/web-service/policies) and country coverage. Publish terms and privacy disclosures covering Google processing, including partial input when suggestions are enabled.

## Save and test the key

1. Copy the key privately into **Server API key** under Admin > Tools > Shipping Address Helper & Validation. Leave the removal checkbox clear.
2. Scroll to the bottom and click **Save settings**. The blank key field is normal after saving. Its label should say **saved, leave blank to keep**.
3. Click **Test saved key**. This tests the stored key with a public sample address and counts as one validation attempt. It does not test Places.
4. Look for **Google returned a validation verdict.** Then configure the shipping rules below and click **Save settings** again.

## Suggested settings for initial testing

These are starting points for a US store. Adjust them to your shipping policy.

| Shipping rule | Setting |
| --- | --- |
| Validate shipping addresses | On |
| Allow customers to keep an unverified address | On |
| Prompt for missing apartments or suites | On |
| Include ZIP+4 in US suggestions | On |
| Request USPS CASS processing for US and Puerto Rico | On for this US test |
| Block PO boxes even when overrides are allowed | Off unless your store prohibits PO boxes |
| Allow checkout on API failure or quota exhaustion | On |
| Check One Page Checkout shipping addresses | Only needed with One Page Checkout |
| Log HTTP and cURL status codes only | On while troubleshooting, then off |
| Enable shipping suggestions (requires Places API New) | **On for autocomplete** |

## Settings and behavior

- Countries default to US. Enter two-letter country codes such as US,CA. Other destinations, virtual orders, billing forms, account registration and address book editing are skipped. If shipping equals billing the delivery address is checked once.
- Allow original addresses by default. Clear that option to require acceptance, a suggested correction or an edit in the supported checkout flow. A PO box block takes priority over overrides. The local check recognizes common English PO box formats. Google metadata can identify additional boxes. Missing-unit prompts, CASS for US and PR, and ZIP+4 suggestions are configurable. A missing or ambiguous state mapping can require manual editing.
- Results are reused during the checkout session while the destination and settings match. A changed destination triggers a new check. A service failure or monthly cap allows checkout by default. Disabling that fallback can stop orders during outages. Debug logging records HTTP and cURL codes only.
- Autocomplete is optional and independent. It uses Google Places suggestions and Place Details on the standard checkout shipping address form and the OPC address used for delivery. Select the country first. Type four characters by default, then select a result to fill available address fields. Check the apartment or suite. Manual entry remains available. With OPC, suggestions appear in the billing fields when the billing address is also used for shipping. Uncheck that option to move suggestions to the separate shipping fields. Billing-only fields receive no suggestions.
- The store counts attempts by server calendar month, including errors. Defaults are 4,500 validations and 3,000 combined Places requests. A selection uses a details request. These are separate Google billing categories. Zero stops that service. Set Google Cloud quotas too, especially if multiple stores share a project.
- Admin > Customers > Orders shows the shipping check under delivery details when recorded, including overrides and available residential, business or PO box indicators. These indicators are informational.

## Test before going live

Use a physical item in a staging cart. In standard checkout, choose a new shipping address on `checkout_shipping_address`. Select United States first. For manual tests, type the address without choosing a dropdown suggestion. Stop before placing an order.

| Test | Enter | Expected result |
| --- | --- | --- |
| ZIP correction | 1600 Amphitheatre Parkway, Mountain View, CA 94040 | Compare the original with a suggestion using 94043. |
| Autocomplete | Type `1600 Amph` slowly, then select the Mountain View address. | Suggestions appear after the configured minimum. Check street, city, state and ZIP. |
| Missing unit | 1450 Brickell Avenue, Miami, FL 33131-4065. Leave the suite blank. | A prompt asks about an apartment, suite or unit. |
| PO box restriction | Temporarily enable the PO box block and save. Enter PO Box 123, Atlanta, GA 30301. | A street address is required. The original address override is unavailable. Restore the store's normal setting and save. |

### Tested checkout configurations

| Zen Cart | Checkout | Live testing |
| --- | --- | --- |
| 2.1.0 | One Page Checkout (OPC), guest checkout on BravoDuck | Shipping validation and autocomplete passed. Autocomplete worked with billing used for shipping and with a separate shipping address. |
| 2.2.3 | Standard checkout | ZIP correction, autocomplete, missing-unit prompts and PO box blocking passed. |

To repeat the OPC guest test, use a physical item and leave the option to use billing for shipping checked. Select a suggestion in the billing street field. Then uncheck the option and try the separate shipping field. Only the address being used for shipping should offer suggestions. Google results can change. See [Google's missing-unit example](https://developers.google.com/maps/documentation/address-validation/add-subpremises-address-example).

Also test original overrides, state changes, virtual carts and excluded countries. Verify shipping, tax, billing, order emails and shipping labels. To test fallback on staging, set the validation limit to zero, change the shipping address, then restore the limit. Integrations reading the saved address book can see the original. Test express payment flows and registered and guest One Page Checkout separately.

Development checks used PHP 8.3, Zen Cart 2.1.0, 2.2.1 and 2.2.2 notifier and installer classes, simulated Google responses and MariaDB 10.11 offline SQL checks. Zen Cart 2.2.0 was not independently verified. The OPC integration was developed against 2.7.0. The exact OPC version on the live test store was not recorded.

## Troubleshooting

- **Key still says required.** Paste the key and click Save settings before Test saved key. If PHP cURL is unavailable, ask your host to enable it for the store's PHP version.
- **Google HTTP 403, cURL 0.** The HTTP request completed but access was denied. Check the selected project, billing link, enabled APIs, key restrictions and both outbound IP versions. ACCESS_DENIED alone does not identify the cause. Keep restrictions in place and retest after saving.
- **No dropdown and Places shows zero.** First confirm **Enable shipping suggestions (requires Places API New)** remains checked after saving. Refresh checkout, select an eligible country and type at least four characters with default settings. Refresh admin to see the counter. If still zero, use View Page Source and search for `pw-sah-shipping` with Ctrl+F. This is a script ID, not a console command. Avoid sharing the page source or session token.
- **Places increases without suggestions.** Check Places API (New) in the same project and key restrictions, country settings, monthly limit and debug HTTP codes. A successful validation test alone cannot confirm Places access.

## Data and removal

The installer adds PW_SAH_VERSION, the toolsPwSah menu entry and a prefixed pw_sah table for settings, the server key, counters and order check status. Protect database access and backups. Street, unit, city, region, postal code and country go to Google for validation. Name, email and telephone are omitted. Pending comparisons use the checkout session. The order stores the chosen delivery address. Disable in Plugin Manager to pause. Uninstall there to delete the plugin table, version marker and menu entry, then remove only its directory. Existing orders remain intact. Revoke unused keys.

## Support and change history

Version 1.0.0 introduces shipping checks, customer selection, optional autocomplete, usage controls and order status. Distributed under GPL-2.0 without warranty. Installation, configuration and customization are separate services. [Report bugs or security issues privately](https://prowebsinc.zohodesk.com/portal/en/newticket). Include Zen Cart, PHP, template and checkout versions. Remove keys and customer data from reports.
