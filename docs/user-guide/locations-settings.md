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

## Adding locations

Start by enabling a taxonomy at **Settings&nbsp;→ As the Crow Flies&nbsp;→ General**, under **Enabled Taxonomies**. Its term edit screens then show a **Locations** panel, its term lists can show a **Locations** column, and it appears in the block settings. The column is hidden by default, so turn it on from **Screen Options**.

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

![A tag's Locations page: the Add Location form, the tag's two locations, and the CSV import](../assets/images/screenshots/term-locations.png)

A term can have any number of locations. Distance results use whichever one is nearest. If you try to leave the page while adding or editing a location with unsaved changes, the browser asks you to confirm first.

### For all terms

**Terms&nbsp;→ Term Locations** lists the locations of every term in one table, across all taxonomies with locations enabled. It's the place to review locations site-wide: to find the ones still waiting for coordinates, check geocoding results, or import and export locations for many terms at once.

![Terms → Term Locations: the Bulk Import CSV form on the left, and on the right the filters and a table of eleven tag locations, each with its term, label, address, city, state, zip, a coordinates check mark, its geocoding status and Edit, Geocode, Clear and Delete links](../assets/images/screenshots/term-locations-all.png)

The table has the same columns as a term's own Locations page, with a **Term** column added first:

- **Term** — the term the location belongs to, linked to that term's Locations page. A term with several locations has a row for each.
- **Label**, **Address**, **City**, **State** and **Zip** — the location's fields. Once other countries are enabled, the headings become **Locality**, **Region** and **Postal**, and a **Country** column appears.
- **Coords** — a check mark when the location has coordinates.
- **Status** — how the coordinates were found (see [Geocoding](#geocoding)).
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

Go to **Settings&nbsp;→ As the Crow Flies**. Users who can manage categories (Editors and Administrators by default) can change the General and Postal Codes tabs; the Advanced tab is for Administrators only. If you try to leave the General or Advanced tab with unsaved changes, the browser asks you to confirm first.

### General

| Setting | Description | Default |
|---------|-------------|---------|
| **Enabled Taxonomies** | Which taxonomies can have locations. | None |
| **Default units** | Miles or kilometers, used wherever a shortcode, block or query doesn't choose. | Miles |

![The General settings tab: enabled taxonomies, default units and location matching](../assets/images/screenshots/settings-general.png)

**Location Matching** decides when two locations count as the same place. [Merging terms](https://hypertaxonomy.org/hypertaxonomy/user-guide/merge-convert.html#merge-terms) in HyperTaxonomy and matching terms across sites through [TermConnect](https://hypertaxonomy.org/termconnect/) both use it, so these settings only matter with [HyperTaxonomy](working-with-hypertaxonomy.html).

| Setting | Description | Default |
|---------|-------------|---------|
| **Match locations by** | **Address (incl. postal code)**, **Coordinates**, **Address OR Coordinates**, or **Address AND Coordinates**. | **Address OR Coordinates** |
| **Require labels to match** | Separate options for comparing addresses and comparing coordinates. | Off |
| **Location match radius** | Coordinates this close together count as the same location, in feet or meters depending on **Default units**. | `82` |
| **Find-terms search radius** | The furthest `ATCF_Locations::find_terms_by_location()` looks for matching terms. | `50` |

Different suites, apartments or floors of one building (**Address line 2**) are always different places: two addresses match only when their line 2 matches too, and two locations whose line 2 names different suites never match by coordinates, even at the same point. A location without line 2 can still match another by coordinates.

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
| **Return location data via REST API** | When off, `/atcf/v1/locations` returns an empty list. See the [privacy note](../developer-reference/rest-api.html#privacy). | On |
| **Terms menu position** | Show the **Terms** menu directly below **Posts** instead of after the core WordPress menus. Applies when As the Crow Flies adds the menu, that is when HyperTaxonomy isn't active. With HyperTaxonomy active the checkbox is disabled and HyperTaxonomy's own setting decides. Developers can use the `atcf_admin_menu_position` filter. | Off |
| **Delete data on uninstall** | See [Uninstalling](#uninstalling). | Off |

![The Advanced tab: directions provider, IP geolocation and its fallback location, the REST API option, the Terms menu position and uninstall](../assets/images/screenshots/settings-advanced.png)

---

## Uninstalling

Deactivating the plugin never deletes anything. Deleting it from the **Plugins** screen always removes most settings, scheduled tasks, cached data and the Screen Options column choices for its location screens.

Locations, postal code data (with which countries' data is turned on), and enabled taxonomies stay, so a reinstall works as before, unless **Delete data on uninstall** is on.
