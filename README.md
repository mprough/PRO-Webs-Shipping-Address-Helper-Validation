# PRO-Webs Shipping Address Helper & Validation

Free Zen Cart plugin by Melanie Prough, [PRO-Webs, Inc.](https://pro-webs.net/). Version 1.0.5. [Source](https://github.com/mprough/PRO-Webs-Shipping-Address-Helper-Validation) | [Helpdesk](https://pro-webs.net/zen-cart-support-helpdesk.php)

Check the delivery address before shipping a physical order. Google Address Validation can accept the address, suggest a correction, flag a missing unit or ask the shopper to edit. The shopper can compare the two addresses. A selected correction applies to the order only. The customer's billing and saved addresses stay unchanged. Shipping quotes are refreshed and the shipping tax zone is updated when applicable. Validation cannot guarantee delivery.

## Release 1.0.5

Address suggestions now fill the State/Province text field as well as zone dropdowns. When Places omits a unit, autocomplete retains the apartment or suite entered at the end of the street or in Address Line 2. Check the unit after changing buildings.

Customers see USPS warnings about vacant addresses, delivery status and unconfirmed units when Google returns those details. A standardized ZIP alone cannot establish delivery. Review the address with the customer before shipping if a warning persists.

Use the original [Zen Cart Plugins Library listing 3094](https://www.zen-cart.com/plugins/shipping-address-helper-validation-pro-webs) for updates. Upgrading repairs the stored listing ID and retains the server key, settings and usage counts.

Supported Zen Cart versions are 2.1.0, 2.1.1, 2.2.1, 2.2.2 and 2.2.3. Local tests covered PHP 8.0 through 8.6 across these builds. Use a PHP version supported by your Zen Cart release. The 2.2.0 test build was alpha and is excluded from the manifest.

One Page Checkout now keeps the recipient and company visible with a corrected shipping address. If a correction conflicts with the address returned by legacy PayPal Express (paypalwpp), checkout returns to the cart before payment. Match the address in PayPal or select another payment method. This check does not change any payment module or saved address.

Create Account retains the rolling session limit of ten new validations per minute. With a valid client IP and server key, registration also allows ten validations and 35 combined Places searches and details requests per IP per clock minute across sessions. The plugin stores a keyed digest for each bucket and removes expired buckets during later checks. Customers sharing an IP share these limits. Behind a proxy, configure the server to supply the real client IP in REMOTE_ADDR. Keep monthly limits and Google quotas in place. Confirming a cached suggestion costs no extra request.

### Upgrade-safe translations

Create the folder `zc_plugins/ShippingAddressHelper/languages/` beside the version folders. Copy `v1.0.5/languages/english.php` there as, for example, `french.php`. Match the Zen Cart language directory name. Translate the values as plain text and leave the keys intact. This one file covers the storefront, Tools menu, admin messages and order status. A pre-existing BOX_TOOLS_PW_SAH definition still takes precedence.

If upgrading, copy the previous translated PHP array there once before removing the old version. Merge any existing customizations first. Shared entries override version-specific translations. Missing entries fall back to the packaged wording. Review new keys after each upgrade. Keep the shared folder when removing obsolete version folders.

## Upgrade from versions 1.0.0 through 1.0.4

Back up the store and database. Upload the **files/zc_plugins** contents to the store's **zc_plugins** directory. Keep the current version in place during the upgrade. In Admin > Modules > Plugin Manager select the plugin and upgrade to v1.0.5. Do not uninstall first. Uninstalling removes the key, settings, counters and checkout history. Refresh admin and verify the displayed version and saved-key label.

Both Create Account switches start off. Enable them separately under Admin > Tools > Shipping Address Helper & Validation > Create Account. Existing checkout selections stay in place. The manual order check is available with a configured key.

## Install on staging

1. Back up the store and database. Use Zen Cart 2.1.x or 2.2.x with a PHP version supported by that release, PHP cURL, HTTPS and outbound access to Google APIs.
2. Copy the **zc_plugins** folder inside **files** to the store root, beside includes. Keep the ShippingAddressHelper/v1.0.5 directory intact. If installing from the source repository, use the v1.0.5 folder only. No core, template or OPC edits are needed.
3. In Admin > Modules > Plugin Manager, install and enable PRO-Webs Shipping Address Helper & Validation. Refresh admin. Grant Tools access only to trusted profiles.
4. Open Admin > Tools > Shipping Address Helper & Validation. Checkout and registration features start off.
5. Leave the features off while setting up the key. If you want address suggestions as well as validation, **you must enable both switches** in the shipping rules after the connection test.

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

- Countries default to US. Enter two-letter country codes such as US,CA. Checkout checks skip other destinations, virtual orders and billing-only fields. Registration has separate switches. Address book editing is unchanged. If shipping equals billing the delivery address is checked once.
- Allow original addresses by default. Clear that option to require acceptance, a suggested correction or an edit in the supported checkout flow. A PO box block takes priority over overrides. The local check recognizes common English PO box formats. Google metadata can identify additional boxes. Missing-unit prompts, CASS for US and PR, and ZIP+4 suggestions are configurable. A missing or ambiguous state mapping can require manual editing.
- Results are reused during the checkout session while the destination and settings match. A changed destination triggers a new check. A service failure or monthly cap allows checkout by default. Disabling that fallback can stop orders during outages. Debug logging records HTTP and cURL codes only.
- Autocomplete is optional and independent. It uses Google Places suggestions and Place Details on the standard checkout shipping address form and the OPC address used for delivery. Select the country first. Type four characters by default, then select a result to fill available address fields. Check the apartment or suite. Manual entry remains available. With OPC, suggestions appear in the billing fields when the billing address is also used for shipping. Uncheck that option to move suggestions to the separate shipping fields. Billing-only fields receive no suggestions.
- The store counts attempts by server calendar month, including errors. Defaults are 4,500 validations and 3,000 combined Places requests. A selection uses a details request. These are separate Google billing categories. Zero stops that service. Set Google Cloud quotas too, especially if multiple stores share a project.
- Admin > Customers > Orders shows the shipping check under delivery details when recorded, including overrides and available residential, business or PO box indicators. These indicators are informational.

## Create Account and combined login

Under **Create Account**, choose either or both options and save settings. Both options apply to standalone Create Account and the registration form shown on the standard combined Login page. Sign-in fields, checkout settings and subsequent address book edits remain separate. Custom combined forms must submit registration to Zen Cart's create_account page on the same origin.

- **Enable autocomplete during account creation** uses Places API (New) while a shopper types the street. Select the country first. This works even when checkout suggestions are off.
- **Enable address validation during account creation** checks the proposed primary address on submission. The customer can select a suggested correction, edit the address, or keep the original if overrides are allowed. On the review form, re-enter passwords if cleared and submit again. A changed address gets a new check. The chosen address becomes the new account's primary address. No password is sent to Google or stored by this plugin.

Registration uses the same countries, usage limits, service failure fallback, CASS, ZIP+4, unit and override settings. PO box blocking remains a shipping rule. If the outage fallback is off, an outage or exhausted validation limit can also stop registration. Update privacy disclosures before enabling these options on a public signup form.

Test while signed out with an empty cart. Try suggestions, then type the incorrect ZIP below manually and submit an otherwise valid signup. Select the correction and verify the saved primary address. Use a staging store and a test email because completing the form creates an account.

## Check an order before shipping

In **Admin > Customers > Orders**, open an order and click **Check shipping address** under the delivery address. This sends the order's saved shipping address to Google once per click. It works on older orders too. It needs a saved key, an enabled country and available validation quota. Save any unsaved order edits before clicking as the page reloads.

**At checkout** shows the original recorded result when available. **Shipping check** shows the fresh response for this page view. A manual check never replaces the address, edits the order, contacts the customer or changes the checkout record.

- **USPS delivery point confirmed** means Google returned a positive USPS delivery point confirmation with no flagged issues. Enable CASS for US and Puerto Rico when appropriate.
- **Google accepted the address** without USPS confirmation is a separate result. It does not establish USPS deliverability.
- **Review before shipping** flags potential issues such as a missing unit, an unmatched address, a vacant property or a suggested correction. Confirm details with the customer before shipping.
- **Unable to verify** means the check did not complete. Check the saved key, connection and monthly allowance.

No result guarantees that a particular carrier will deliver a package. On staging, open an existing order and verify the delivery address and checkout record stay unchanged after the check.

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

The table above covers version 1.0.0 with its patches. Later live checks on v1.0.4 included standalone registration, shipping corrections, order review and admin verification on Zen Cart 2.2.3, plus Square payment and handoff to PayPal on Zen Cart 2.1.0 with OPC. PayPal authorization and return were not completed. Tests of v1.0.5 used simulated provider responses. Development checks used PHP 8.3, Zen Cart 2.1.0, 2.2.1 and 2.2.2 notifier and installer classes, simulated Google responses and MariaDB 10.11 offline SQL checks. Only the alpha build was available for the 2.2.0 tests in version 1.0.2. The OPC integration was developed against 2.7.0. The exact OPC version on the live test store was not recorded.

## Troubleshooting

- **Autocomplete is missing during registration.** Under Create Account enable autocomplete separately. Check that the country is supported and Monthly suggestion requests is above zero. Monthly validation attempts controls address checks independently.
- **Two forms appear on Login.** Suggestions belong to registration only. Sign-in should never send address requests.
- **Customized review screen.** If your template overrides tpl_pw_sah_review.php, compare it with v1.0.5/review.php to include the delivery warning messages and button spacing.

- **Key still says required.** Paste the key and click Save settings before Test saved key. If PHP cURL is unavailable, ask your host to enable it for the store's PHP version.
- **Google HTTP 403, cURL 0.** The HTTP request completed but access was denied. Check the selected project, billing link, enabled APIs, key restrictions and both outbound IP versions. ACCESS_DENIED alone does not identify the cause. Keep restrictions in place and retest after saving.
- **No dropdown and Places shows zero.** First confirm **Enable shipping suggestions (requires Places API New)** remains checked after saving. Refresh checkout, select an eligible country and type at least four characters with default settings. Refresh admin to see the counter. If still zero, use View Page Source and search for `pw-sah-shipping` with Ctrl+F. This is a script ID, not a console command. Avoid sharing the page source or session token.
- **Places increases without suggestions.** Check Places API (New) in the same project and key restrictions, country settings, monthly limit and debug HTTP codes. A successful validation test alone cannot confirm Places access.

## Data and removal

The installer adds PW_SAH_VERSION, the toolsPwSah menu entry and a prefixed pw_sah table for settings, the server key, counters and order check status. Protect database access and backups. Street, unit, city, region, postal code and country go to Google for validation. Name, email and telephone are omitted. Pending comparisons use the checkout session. The order stores the chosen delivery address. Disable in Plugin Manager to pause. Uninstall there to delete the plugin table, version marker and menu entry, then remove only its directory. Existing orders remain intact. Revoke unused keys.

## Support and change history

For free support and bug reports, use the [Zen Cart support thread for Shipping Address Helper & Validation, #207584](https://www.zen-cart.com/threads/207584).

Version 1.0.5 adds autocomplete to combined login and registration, fixes state entry and unit preservation, displays USPS delivery concerns before submission and separates the retry and edit buttons.

Version 1.0.4 preserves recipient details, expands translations, limits registration across sessions, checks legacy Express address differences and updates the support link.

Version 1.0.3 fixes malformed registration input, limits repeated checks and displays corrected delivery details in One Page Checkout even when the shipping section is collapsed. The Tools menu respects translations. Deleting an order clears its check record. Uninstall removes the plugin's page permissions.

Version 1.0.2 applies the selected shipping address and tax zone during AJAX payment confirmation. It supports long Google place IDs, rejects malformed form values and makes Save settings the default action when pressing Enter. The manifest now includes Zen Cart 2.1.1 and plugin ID 3094.

Version 1.0.1 adds independent Create Account autocomplete and validation options and a manual shipping address check in Orders. It includes all three 1.0.0 patches.

Version 1.0.0 introduces shipping checks, customer selection, optional autocomplete, usage controls and order status. Distributed under GPL-2.0 without warranty. Installation, configuration and customization are separate services. [Report security issues privately](https://prowebsinc.zohodesk.com/portal/en/newticket). Include Zen Cart, PHP, template and checkout versions. Remove keys and customer data from reports.
