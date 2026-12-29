# Viloki Compare

WooCommerce product comparison plugin. The plugin itself is the `viloki-compare/` folder: that is what gets uploaded to `wp-content/plugins/viloki-compare/` on a site.

Needs WordPress 6.6+, PHP 7.4+ and WooCommerce.

## Repository layout

| Path | What |
|---|---|
| `viloki-compare/` | The plugin (deploy this folder only) |
| `viloki-compare/includes/` | Settings, storage (cookie / user meta), REST API (`viloki/v1/compare`), frontend, blocks, admin page |
| `viloki-compare/blocks/` | `block.json` of the three blocks |
| `viloki-compare/build/` | Compiled React code. **Committed**, so deploying needs no build step |
| `src/frontend/` | Source of the button, popup, table and counter |
| `src/blocks/` | Source of the block editor previews |
| `package.json` | Build tooling (`@wordpress/scripts`). `node_modules/` is not committed |

## Building the React code

Needed only after changing files in `src/`:

```bash
npm install
npm run build     # writes viloki-compare/build/{frontend,blocks}.js + .asset.php
npm run start     # rebuild on every change while developing
```

Commit the updated `viloki-compare/build/` together with the `src/` change.

## Packaging for WordPress.org

```bash
npm run package   # builds, then writes viloki-compare.zip
```

The zip holds `viloki-compare/` plus a copy of `src/` and a `package.json`, because WordPress.org requires the source of compiled code to be available. When releasing, change the version in `viloki-compare.php` (twice), `readme.txt` (`Stable tag` and changelog) and `package.json`.

## How it works

PHP prints the same empty placeholders for every visitor, so pages can be fully cached. `build/frontend.js` loads the visitor's list through the REST API and mounts the components, also into placeholders added later (AJAX filters, infinite scroll, quick view).

- **List**: guests have the cookie `viloki_compare_list` (7 days), logged-in users the user meta `_viloki_compare_list`. The guest list is merged at login. The maximum size is a setting (2 to 20, default 4).
- **Products**: only published products without a password can be added or shown.
- **Button position**: next to the wishlist button (Viloki, YITH, TI), or else next to "Add to cart" (`src/frontend/placement.js`).
- **Add to cart** in the table uses the WooCommerce Store API, without a reload.

## Shortcode and blocks

| | What |
|---|---|
| `[viloki_compare]` or block `viloki/compare` | The visitor's comparison table |
| `[viloki_compare ids="1,2,3"]` | A fixed table of these products |
| block `viloki/compare-button` | Compare button of the current product. Inserted automatically after "Add to cart" in product templates of block themes |
| block `viloki/compare-counter` | Number of products in the list, linking to the compare page. Inserted into the header when the setting is on |

A "Compare" page is created automatically. Without a published page, links go to `/?viloki_compare=1`.

## For themes and other scripts

`viloki:compare-updated` is fired on `document.body` when the list changes; `event.detail` is `{ items, count, max_items }`.

## Translations

Strings use the `viloki-compare` text domain; files are in `viloki-compare/languages/`. After changing PHP strings, regenerate `viloki-compare.pot`, merge it into `viloki-compare-vi.po` (Poedit: *Update from POT file*) and save to rebuild the `.mo`.

## License

GPLv2 or later, see [LICENSE](LICENSE).
