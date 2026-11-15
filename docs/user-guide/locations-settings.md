---
title: Locations & Settings
parent: User Guide
nav_order: 1
---

# Locations & Settings
{: .no_toc }

How to add locations to terms, import them in bulk, and configure the plugin. To display locations on your site, see [Shortcodes & Blocks](shortcodes-blocks.html).

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## The Location taxonomy

As the Crow Flies comes with a taxonomy of its own, **Locations**, for places such as offices, stores or venues. It works like tags: tag a post with a Location term, such as **Main Office**, and the post appears in that term's archive at `/location/main-office/` (after your permalink base, if it has one: `/blog/location/main-office/` on a network's main site). Each Location term can have one or more locations (addresses or coordinates), like a term of any other enabled taxonomy, so the shortcodes and blocks can find Location terms near a visitor.

You don't need it to use As the Crow Flies: locations can be added to the terms of any taxonomy you enable — tags, categories, or a taxonomy of your own, such as Stores — and everything else in this guide works the same for them. If your site already has a taxonomy for its places, enable that one instead and turn Location off.

- **Where to find it.** **Posts&nbsp;→ Locations** lists the Location terms. In the block editor, a **Locations** panel in the post sidebar adds them, like the Tags panel.
- **On a new install it is on**, for posts. Turn it off, or use it for pages or other content too, under **Settings&nbsp;→ As the Crow Flies&nbsp;→ General**, in **Enabled Taxonomies** (see [General](#general)).
- **On your site's pages.** Location terms don't show on posts unless your theme shows them. In a block theme, add a **Post Terms** block to the post template and set it to **Locations**.
- **Turning it off** removes the taxonomy from the site, so `/location/…` addresses stop working, but its terms, their posts and their locations stay, and come back when you turn it on again.
- **For developers.** The archive URL base can be changed with the [`atcf_location_rewrite_slug`](../developer-reference/actions-filters.html#filters) filter, and the post types with `atcf_location_post_types`. The taxonomy's name is `atcf_location`, its REST base is `location` (`/wp-json/wp/v2/location`), and `WP_Query` takes it as `atcf_location` in a `tax_query`.

![The post editor with the Locations panel open below Tags: the post is tagged with the Location terms Monterey Bay and Provincetown](../assets/images/screenshots/post-editor-locations.png)

## Adding locations

Start by enabling a taxonomy at **Settings&nbsp;→ As the Crow Flies&nbsp;→ General**, under **Enabled Taxonomies**. Its term edit screens then show a **Locations** panel (with a **Same location as** list when other terms have a location at the same address), its term lists can show a **Locations** column, and it appears in the block settings. The column is hidden by default, so turn it on from **Screen Options**.

**Who can add locations.** Changing a term's locations takes the `manage_term_locations` capability and the right to edit the term. Activation gives the capability to the Administrator and Editor roles, and deactivation removes it. A role without it sees the Locations column's counts, without the links to the Locations screens. Acting on all of a taxonomy's locations at once (the global CSV import and export, and clearing or deleting them all on **Terms&nbsp;→ Term Locations**) also takes the right to manage that taxonomy's terms. To let another role add locations, give it `manage_term_locations` along with the right to edit the terms.

![The Tags list with the Locations column circled, showing how many locations each tag has](../assets/images/screenshots/tags-list-locations.png)

### For one term

Edit the term and click **Add locations&nbsp;→** to open its Locations page. Each location has these fields:

| Field | Notes |
|-------|-------|
| **Label** | Optional name for the location. |
| **Address line 1** and **Address line 2** | The street address. Line 2 is optional, for a suite, apartment or floor. |
| **City**, **State**, **Zip** | Once other countries are enabled, the labels become **City / Locality**, **Region** and **Postal**. |
| **CC** | ISO country code, such as `US`, `CA` or `GB`. Shown once other countries are enabled. |
| **Latitude** and **Longitude** | Optional. When blank, US addresses are converted to coordinates automatically. If that fails, the postal code's center is used. |

![A tag's Locations page: the Add Location form, the tag's two locations, one of them with another tag at the same address in the Also here column, and the CSV import](../assets/images/screenshots/term-locations.png)

A term can have any number of locations. Distance results use whichever one is nearest. If you try to leave the page while adding or editing a location with unsaved changes, the browser asks you to confirm first.

### For all terms

**Terms&nbsp;→ Term Locations** lists the locations of every term in one table, across all taxonomies with locations enabled. It's the place to review locations site-wide: to find the ones still waiting for coordinates, check geocoding results, or import and export locations for many terms at once.

![Terms → Term Locations: the Bulk Import CSV form on the left, and on the right the filters, set to tags in California, and a table of six tag locations sorted by Also here: the two tags at the same Monterey address come first, each listing the other. Each row has its term, label, address, city, state, zip, a coordinates check mark, its geocoding status, the other terms at that address and Edit, Geocode, Clear and Delete links](../assets/images/screenshots/term-locations-all.png)

The table has the same columns as a term's own Locations page, with a **Term** column added first:

- **Term** — the term the location belongs to, linked to that term's Locations page. A term with several locations has a row for each.
- **Label**, **Address**, **City**, **State** and **Zip** — the location's fields. Once other countries are enabled, the headings become **Locality**, **Region** and **Postal**, and a **Country** column appears.
- **Coords** — a check mark when the location has coordinates.
- **Status** — how the coordinates were found (see [Geocoding](#geocoding)).
- **Also here** — other terms with a location at exactly the same address, from any taxonomy with locations enabled, each with its taxonomy and linked to its Locations page. The first three are listed, and **N more** opens the rest. Only complete addresses with coordinates are compared (see [Terms at the same address](#terms-at-the-same-address)). Sort by this column to bring the shared addresses to the top, with each address's rows together; hide it from **Screen Options** like any other column.
- **Actions** — **Edit** the row in place, **Geocode** it now, **Clear** its coordinates (which queues it for geocoding again), or **Delete** it.

Click **Label**, **City**, **State**, **Zip**, **Country** or **Status** to sort by that column.

Above the table, the filters narrow the list:

- **Taxonomy** — all taxonomies, or one.
- **Country** — shown when locations come from more than one country.
- **City**, **State** and **Zip** — type part of a value.
- **Coordinates** — locations with or without coordinates.
- **Status** — one geocoding status; only the statuses present in the list are offered.

**Filter** applies them, and **Reset** clears them. **Bulk actions** (**Geocode**, **Clear coords** and **Delete**) apply to the rows you check.

Below the table, **Geocode all** geocodes the locations waiting in the queue right away, up to 1,000 at a time, instead of at the next hourly run. **Clear all coords**, **Delete all locations** and **Export CSV** act on every location in the selected taxonomy, or in all taxonomies when none is selected, whatever the other filters. **Delete all locations** can't be undone, so export first if you may need the locations again.

The **Bulk Import CSV** form on the left imports locations for many terms from one file, which names each row's taxonomy and term (see [CSV import and export](#csv-import-and-export)).

---

## Geocoding

US addresses without coordinates are queued, and converted automatically on an hourly run, up to 1,000 per run. The US Census Geocoder is tried first, then OpenStreetMap Nominatim for addresses it can't match. You can also run this straight away with **Geocode** or **Geocode all**.

Each location's **Status** shows the result:

| Status | Meaning |
|--------|---------|
| **Pending** | Queued for the next hourly run. |
| **Census** | Coordinates came from the US Census Geocoder. |
| **OpenStreetMap** | Coordinates came from Nominatim, used when the Census Geocoder finds no match or several equally good ones. |
| **No match** / **Failed** | Neither service could resolve the address. Edit the address or enter coordinates by hand. |
| **User-provided** | You entered the coordinates, so geocoding won't overwrite them. |

Addresses outside the US aren't geocoded automatically. They use the center of their postal code when that country's postal data is uploaded (see [Postal Codes](#postal-codes)). For better accuracy, export them, add coordinates using a service such as Geocodio or OpenCage, and import them again.

Clearing a location's coordinates queues it for geocoding again.

---

## CSV import and export

Import and export are available on each term's Locations page and on **Terms&nbsp;→ Term Locations**. Each has a **Download CSV template** link.

| Where | Columns |
|-------|---------|
| One term's Locations page | `label`, `address_line`, `address_line2`, `locality`, `region`, `postal_code`, `country`, `lat`, `lng` |
| **Terms&nbsp;→ Term Locations** | `taxonomy`, `term_slug`, `country`, `label`, `address_line`, `address_line2`, `locality`, `region`, `postal_code`, `lat`, `lng` |

A header row is recognized automatically, and its columns can be in any order. Without one, columns must be in the order above.

**Match existing rows by** decides when a row counts as a location that already exists on the term. You can combine these:

- **Address + postal code** (on by default)
- **Label**
- **Coordinates**, either **Exact match** or **Within** a distance you set

**On conflict** decides what happens then:

- **Update** changes the existing location.
- **Skip** leaves it alone.
- **Reject all** cancels the whole import and lists the conflicting rows.

---

## Settings

Go to **Settings&nbsp;→ As the Crow Flies**. The settings, including the postal code data, apply to the whole site, so they are for administrators (users who can manage options). If you try to leave the General or Advanced tab with unsaved changes, the browser asks you to confirm first.

### General

| Setting | Description | Default |
|---------|-------------|---------|
| **Enabled Taxonomies** | Which taxonomies can have locations: the public ones used for posts or other content. The built-in [Location taxonomy](#the-location-taxonomy) is listed first, then Tags, Categories and the others by name; turning it off also removes the taxonomy from the site. | Location |
| **Used for** | Under Location: the kinds of content (Posts, Pages and other public post types) that can be tagged with Location terms. | Posts |
| **Default units** | Miles or kilometers, used wherever a shortcode, block or query doesn't choose. | Miles |

![The General settings tab: the built-in Location taxonomy and the post types it is used for, the other enabled taxonomies, default units and location matching](../assets/images/screenshots/settings-general.png)

**Location Matching** decides when two locations count as the same place when [merging or converting terms](https://hypertaxonomy.org/hypertaxonomy/user-guide/merge-convert.html#merge-terms) in HyperTaxonomy, so a location the other term already has isn't copied again. These settings only matter with [HyperTaxonomy](working-with-hypertaxonomy.html). Lists of terms at the same address (the **Also here** column, `[atcf_nearby match="location"]`) and matching across sites through [TermConnect](https://hypertaxonomy.org/termconnect/) use the address alone instead: the same street, unit, postal code and country, however they are written; see [Terms at the same address](#terms-at-the-same-address).

| Setting | Description | Default |
|---------|-------------|---------|
| **Match locations by** | **Address (incl. postal code)**, **Coordinates**, **Address OR Coordinates**, or **Address AND Coordinates**. | **Address OR Coordinates** |
| **Require labels to match** | Separate options for comparing addresses and comparing coordinates. | Off |
| **Location match radius** | Coordinates this close together count as the same location, in feet or meters depending on **Default units**. | `82` |

Different suites, apartments or floors of one building are always different places, and so are a suite and the building itself: two addresses match only when their suites match too (or neither has one), and two locations with different suites never match by coordinates, even at the same point. The suite counts wherever it was typed, at the end of **Address line 1** or on **Address line 2**, and only its number or letter is compared: “Suite 200”, “Ste. 200”, “Apt 200” and “#200” are the same unit. A building in a complex is compared too (“Bldg C, Suite 200” and “Bldg D, Suite 200” are different places), while a floor is compared only when there is no suite, since the suite already names its floor. A location entered by coordinates alone, without a street address, can match another by coordinates.

### Terms at the same address

Two locations are at the same address when their country, postal code, street and secondary part (suite, apartment, unit) are the same after normalizing: “77 Oak Ave, Ste 200” and “77 Oak Avenue” with “Suite 200” on the second line are one address, and different suites of one building are different addresses. Only complete addresses (country, postal code and street) that have coordinates, geocoded or entered by hand, are compared, so a location still waiting for coordinates matches nothing yet. Coordinates alone never make two locations the same address.

This is what the **Also here** column, the **Same location as** list on the term edit screen, [`[atcf_nearby match="location"]`](shortcodes-blocks.html#atcf_nearby--nearby-terms) and cross-site matching through TermConnect use.

### Postal Codes

Distances from a postal code are measured from the center of that postal code's area.

![The Postal Codes tab: US ZIP code data and the form for adding another country from GeoNames](../assets/images/screenshots/settings-postal-codes.png)

- **US Zip Code Data** comes bundled, with about 33,000 Zip codes. You can disable it, download the current data from the Census Bureau, upload a file, or restore the bundled copy.
- **Other Countries** takes a free per-country postal code file from GeoNames. Enter the country code and upload the downloaded .zip file, or the .txt file inside it. Each country can then be enabled, disabled or deleted.

Locations with their own coordinates work in any country, with or without this data.

### Advanced

| Setting | Description | Default |
|---------|-------------|---------|
| **Directions provider** | See [Directions](shortcodes-blocks.html#directions). | Google Maps |
| **Enable IP geolocation** | Estimate the visitor's location from their IP address when the browser can't provide it. The IP address is sent to the provider you choose, so this is off until you turn it on. | Off |
| **Provider** | FreeIPAPI, ipapi.co or ipwho.is. None needs an API key. | FreeIPAPI |
| **Cache TTL** | How long to keep each IP lookup, in seconds. | `86400` |
| **Fallback location** | Latitude and longitude for "near me" features to use when the visitor's location can't be determined. Results based on it carry a note. | Empty |
| **Share location data** | When off, locations are still used to find, filter and sort by distance, but no one outside the admin screens gets a street address, postal code, coordinates or directions link: shortcodes, blocks and the REST API show the term, label, city and distance only (see the [privacy note](../developer-reference/rest-api.html#privacy)), and other plugins get no locations to publish or to match terms across sites by address. This keeps your address list from being copied wholesale; distances stay exact, so a single location could still be worked out by searching from several places. | On |
| **Terms menu position** | Show the **Terms** menu directly below **Posts** instead of after the core WordPress menus. Applies when As the Crow Flies adds the menu, that is when HyperTaxonomy isn't active. With HyperTaxonomy active the checkbox is disabled and HyperTaxonomy's own setting decides. Developers can use the `atcf_admin_menu_position` filter. | Off |
| **Delete data on uninstall** | See [Uninstalling](#uninstalling). | Off |

![The Advanced tab: directions provider, IP geolocation and its fallback location, sharing location data, the Terms menu position and uninstall](../assets/images/screenshots/settings-advanced.png)

---

## Uninstalling

Deactivating the plugin never deletes data; it removes the `manage_term_locations` capability from Administrators and Editors, and reactivating adds it back. Deleting it from the **Plugins** screen always removes most settings, scheduled tasks, cached data, the Screen Options column choices for its location screens, and the capability from every role.

Locations, Location terms (with their posts), postal code data (with which countries' data is turned on), and enabled taxonomies stay, so a reinstall works as before, unless **Delete data on uninstall** is on.
