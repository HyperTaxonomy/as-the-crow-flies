---
title: Hook Reference
parent: Architecture
nav_order: 3
---

# Hook Reference
{: .no_toc }

The hook registrations in As the Crow Flies that you can't guess from a callback's name: priorities chosen to run before or after other code, hooks registered per taxonomy, and the HyperTaxonomy hooks it uses. Routine registrations (menus, scripts, AJAX and REST handlers, shortcodes, blocks, notices) are left out; search the code for `add_action( 'hook_name'` to find any of them.

The hooks As the Crow Flies fires for other code are documented in the Developer Reference: [Actions & Filters](../developer-reference/actions-filters.html).

## Table of contents
{: .no_toc .text-delta }

1. TOC
{:toc}

---

## Loading

`atcf_init()` registers every component on `plugins_loaded`. Each component class has a static `register()` method that adds its hooks.

## Location taxonomy

| Hook | Callback | Why |
|---|---|---|
| `init` | `ATCF_Location_Taxonomy::register_taxonomy` | Registers `atcf_location` while it is enabled |
| `add_option_atcf_enabled_taxonomies`, `update_option_atcf_enabled_taxonomies` | register or unregister the Location taxonomy to match, and refresh the rewrite rules | On every add (WordPress also saves through `add_option()` when the stored value equals the default); on update, only when the Location taxonomy is turned on or off |

## Per-taxonomy registration

`ATCF_Admin` adds its term screen hooks on `registered_taxonomy`, once for each taxonomy as it is registered, so taxonomies that plugins and themes register later are covered too. The callbacks check whether locations are enabled for the taxonomy when they run.

| Hook | Callback | Priority | Why |
|---|---|---|---|
| `{$taxonomy}_edit_form_fields` | `ATCF_Admin::render_term_edit_panel` | 99 | Last on the Edit Term screen, after HyperTaxonomy's and TermConnect's fields. Not on the Add Term form |
| `manage_edit-{$taxonomy}_columns`, `…_sortable_columns`, `manage_{$taxonomy}_custom_column` | Locations column | 99 | After the columns of HyperTaxonomy and other plugins |

Sorting terms by location count uses one `terms_clauses` filter for all taxonomies.

## Admin menu

| Hook | Callback | Priority | Why |
|---|---|---|---|
| `admin_menu` | `ATCF_Locations_Global::add_menu` | 15 | After HyperTaxonomy adds its **Terms** menu at the default priority, so **Term Locations** can go under it. Without HyperTaxonomy, it adds a **Terms** menu of its own |
| `parent_file`, `submenu_file` | highlight the menu for the per-term Locations page | 999 | That page has no menu entry of its own, so these name the **Term Locations** entry instead; at 999 they run after other callbacks |

## HyperTaxonomy hooks used

`ATCF_HT_Integration::register()` always adds these; without HyperTaxonomy they never fire.

| Hook | What As the Crow Flies does |
|---|---|
| `htax_merge_terms_check`, `htax_convert_terms_check` | The Merge Terms and Convert Terms pages' check step: where the terms' locations go (leave them on the stubs, move or copy them, or delete them) |
| `htax_before_merge_terms` | Keeps the chosen option, and copies the source terms' locations before HyperTaxonomy's merge transaction starts; deleting the source terms deletes their locations |
| `htax_after_merge_terms` | Puts those locations on the stubs and/or the target, as chosen; the target skips any it already has under the Location Matching settings |
| `htax_before_convert_terms`, `htax_after_convert_terms` | Keeps the chosen option, and notes terms converted back to their stubs; afterwards, the result message |
| `htax_before_convert_term` | Keeps the term's locations, for a conversion that deletes the term (ATCF deletes a deleted term's locations) |
| `htax_after_convert_term` | Puts the converted term's locations on the stub and/or the new term, as chosen; also for external converters, with the defaults |
| `htax_merge_terms_messages`, `htax_convert_terms_messages` | Reports how many locations were added and kept on stubs |

The rest of the integration runs the other way: HyperTaxonomy reads term locations through the public functions and hooks of As the Crow Flies (see HyperTaxonomy's [Locations & Proximity Search](https://hypertaxonomy.org/hypertaxonomy/developer-reference/locations-proximity.html)).
