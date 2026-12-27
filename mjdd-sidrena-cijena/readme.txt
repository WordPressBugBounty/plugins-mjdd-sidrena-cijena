=== MJDD Sidrena i bazna cijena ===
Contributors: juremjdd
Donate link: https://mjdd.hr
Tags: woocommerce, croatia, bazna cijena, bazna cijena, consumer protection
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Croatian bazna (sidrena) cijena and a public pricelist. Croatian UI, plus English, German, and Slovenian.

== Description ==

With WooCommerce active, MJDD Sidrena i bazna cijena stores each product and variation regular price in its own field and shows it next to the current price. The statutory name from 17 November 2026 is bazna cijena. Bazna cijena is the same amount. The default label is Bazna cijena, and the prefix stays editable. The first tab, **Dodatne stavke**, is the same row repeater for services and made-to-order items that are not Woo products. Those rows are appended to the end of the public XML/CSV. Without WooCommerce, that repeater is the whole pricelist (**Proizvodi**) plus a public HTML page at `/sidrena-cjenik`.

The prefix is text only; the date is added automatically in one of two formats:

`Bazna cijena (10.09.2026.) : 19,99 €`
`Bazna cijena na 10.09.2026. : 19,99 €`

Hovering the row shows a tooltip with an explanation (can be turned off). The prefix and tooltip can be translated with WPML, Polylang, TranslatePress, or Loco Translate.

The line under the product price has the CSS class `sidrena-cijena` so you can style it in the theme or Customizer (Appearance → Customize → Additional CSS). The default size is 14px (12px on mobile), without bold.

= Features =

* Works with WooCommerce, or standalone on a plain WordPress site
* Activation does not fill empty base prices. Use the fill buttons or WP-CLI when you want that copy
* Display follows WooCommerce tax settings (same VAT treatment as the regular price)
* Filter `sidrena_cijena_price_to_display` when MPC is calculated outside WooCommerce Tax
* Field below the sale price on simple products and on every variation
* WooCommerce → Bazna cijena tabs: Dodatne stavke, Settings, Import/Export, Public feed (top-level menu when Woo is not active; the first tab is then Proizvodi)
* With Woo: **Dodatne stavke** repeater for services and made-to-order items. Each row has a type (proizvod or usluga), its own sidrena date, and, with several outlets, a webshop or poslovnica. Shortcode `[sidrena-cijena id="d1"]`
* Without Woo: product repeater (name, SKU, URL, regular, sale, sidrena, Dostupno/Nedostupno) feeding the same export; each row has `[sidrena-cijena id="x"]` for pages
* Public HTML pricelist at `/sidrena-cjenik` (always without Woo; on a shop only after **HTML stranica /sidrena-cjenik** is turned on)
* Prefix without a date; storefront format: `Prefix (date)` or `Prefix date` (the word “na” belongs in the prefix). An empty prefix with `Prefix date` prints only the date and the amount
* Default reference date plus an optional per-product date (FMCG 02.05.2025. vs other goods 10.09.2026.)
* Tooltip on hover of the whole row (switch, on by default)
* Prefix and tooltip translations in WPML, Polylang, TranslatePress, or Loco Translate
* Export of the client pricelist (CSV or XML, same columns as the public feed) and of products missing a base price
* Bulk import CSV/XML by SKU or catalog/product ID, with price column mapping (creates catalog rows when Woo is off)
* Public price lists at `/sidrena-cijena-robe.xml` and `/sidrena-cijena-usluge.xml` (or `.csv`). `/sidrena-cijena.xml` stays an alias of the goods file, or of the services file when there are no goods
* Goods columns: `naziv`, `sifra`, `marka`, `neto_kolicina`, `jedinica_mjere`, `maloprodajna_cijena`, `poseban_oblik` (`DA`/`NE`), `cijena_jedinice_mjere`, `barkod`, `ean_barkod`, `bazna_cijena`. Services: `naziv`, `maloprodajna_cijena`, `poseban_oblik`, `bazna_cijena`. A virtual product with no saved Vrsta is a service. **Isključi iz javnog cjenika** on the product (and in bulk edit) leaves that row out of the public files
* A new file is written only when that statutory body changes. The stable URL is overwritten and the previous file stays in the archive for 15 days. Catch-up runs at 10:00, before the 11:00 deadline
* Optional multiple outlets: `/sidrena-cijena-robe-001.xml` and `/sidrena-cijena-usluge-001.xml`. One cjenik for every place uses `ZA_SVA_PRODAJNA_MJESTA` and no per-outlet files. `/sidrena-cjenik` stays one mixed HTML table
* Shortcode `[sidrena-cjenik]` prints the searchable pricelist table (name, SKU, barcode, prices, availability) on any page. `oznaka="001"` limits it to one outlet. `[sidrena-arhiva oznaka="001"]` does the same for the archive list
* Optional unit of measure (CJM). When the setting is on, each Woo product and each manual row (Proizvodi / Dodatne stavke) can append a unit to the prefix, e.g. "za kg/l"
* Public feed publishes one retail price. While a sale price is active `poseban_oblik` is `DA`, otherwise `NE`. The action name stays on the HTML table only
* Automatic display below the price (can be turned off; the shortcode remains)
* Shortcode `[sidrena-cijena]` (alias `[bazna-cijena]`) for product loops and custom templates. `prikaz="redovna"`, `prikaz="akcijska"`, `prikaz="sidrena"` or `prikaz="bazna"` prints only that amount
* Universal hook: `do_action( 'sidrena_cijena' );` or `sidrena_cijena();`
* WooCommerce CSV product import / export columns
* HPOS compatibility

= Najniža cijena u zadnjih 30 dana =

ZZP čl. 19: a price in a special form of sale is lower than the lowest price applied in the 30 days before the reduction, and that lowest price is shown together with the sale price. From 2.0.0 Sidrena records price history on its own. The storefront line stays off until you turn it on under WooCommerce → Bazna cijena → Najniža cijena (30 dana).

Defaults: recording on, display off, unmarked price drops count as a reduction, strike-through alignment off (recommended on). The line is „Najniža cijena u zadnjih 30 dana: X €”. A product offered for fewer than 30 days is not given a shortened window. Coupons offered to everyone are out of scope.

Shortcodes: `[sidrena-najniza-cijena]` and `[sidrena_najniza_cijena]`. `id` is a product or variation (empty uses the current product). `prikaz="iznos"` prints only the amount. `label=""` overrides the label for that use. The shortcode still prints when automatic display is off, if the 30-day reference is provable.

The merchant remains responsible for the prices that are published. Open points are marked provjeriti in the tab help and should be checked before display is enabled. Trgovac odgovara za objavljene cijene; otvorene točke treba provjeriti prije uključivanja prikaza.

Development: MJDD / Jure Zadravec - https://mjdd.hr

Bazna cijena is free software, offered as-is and without warranty, and without responsibility for the prices you publish, to the extent the law allows. It is a tool for showing and publishing prices, not legal advice. Please check that the prices you publish are the ones you intend, and that they follow the rules that apply to your shop.

== Installation ==

1. Copy the `sidrena-cijena` folder to `wp-content/plugins/`.
2. Activate the plugin.

**With WooCommerce**

3. WooCommerce → Bazna cijena → **Dodatne stavke** (first tab): optional rows for services and made-to-order items that are not Woo products. They are added at the end of the public XML/CSV. Copy `[sidrena-cijena id="d1"]` from a row onto a page.
4. **Settings**: prefix, date format, default date, tooltip.
5. Edit the base price, date, Vrsta, and **Isključi iz javnog cjenika** on a Woo product if needed (below the sale price). A virtual product with no saved Vrsta is treated as a service.
6. **Import/Export**: export the price list or bulk-import CSV/XML by SKU.
7. **Public feed**: choose XML or CSV. Goods and services are separate files, `/sidrena-cijena-robe.xml` and `/sidrena-cijena-usluge.xml`. A file is replaced only when its content changes. The archive keeps the replaced file for 15 days. A catch-up runs at 10:00.
8. **Several outlets**: on **Poslovnice**, enter the OIB or personal identification number. Each outlet gets `/sidrena-cijena-robe-001.xml` and `/sidrena-cijena-usluge-001.xml`. Tick the same-cjenik box to publish one file for every place (`ZA_SVA_PRODAJNA_MJESTA`).
9. **Table on a page**: paste `[sidrena-cjenik]` (or `[sidrena-cjenik oznaka="001"]` for one outlet). The shortcode is also shown on the Public feed tab, with a copy button.

**Without WooCommerce**

3. Bazna cijena → **Proizvodi**: add rows (name, SKU, URL, regular price, sale price, base price, Dostupno/Nedostupno) or import CSV/XML. Copy `[sidrena-cijena id="x"]` from a row onto any page so prices stay in admin. Paste `[sidrena-cjenik]` where you want the full searchable table.
4. **Settings**: prefix, date format, default date, tooltip. Turn on **Više poslovnica?** if you have more than one sales outlet.
5. Public HTML pricelist: `/sidrena-cjenik`. XML/CSV feed and 30-day archive work the same as with Woo.

== Frequently Asked Questions ==

= WP-CLI =

The admin **Fill empty fields** button processes 40 products per AJAX request. For a full catalog:

`wp sidrena-cijena status`
`wp sidrena-cijena fill --dry-run`
`wp sidrena-cijena fill`
`wp sidrena-cijena fill --today`

Default fill is a SQL copy of `_regular_price` into empty `_sidrena_cijena` (does not overwrite values already stored). Variable/grouped parents are skipped; variations are filled. `--today` also writes today's date as the per-product reference date when that field is empty (products first put on sale after 10.09.2026.).

`wp sidrena-cijena fill --safe` uses WooCommerce product objects (same as the admin button, slower). Fallback: `wp eval-file wp-content/plugins/sidrena-cijena/bin/fill.php`

History and the 30-day lowest price:

`wp sidrena history status`
`wp sidrena history import --from=borko --dry-run`
`wp sidrena history export`
`wp sidrena history export --file=history.csv --product=123`
`wp sidrena lowest status`
`wp sidrena lowest get 123`
`wp sidrena lowest get 123 --format=json`
`wp sidrena lowest recompute 123`
`wp sidrena lowest recompute --all`
`wp sidrena lowest sweep`
`wp sidrena lowest display status`
`wp sidrena lowest display on`
`wp sidrena lowest display off`

Aliases: `wp bazna-cijena` is the same as `wp sidrena-cijena`; `wp bazna history` and `wp bazna lowest` are the same as `wp sidrena history` and `wp sidrena lowest`.

`history export` prints CSV on stdout, or writes `--file`. Times are ISO-8601 in the site timezone; an open interval has an empty `valid_to`. `lowest status` prints the readiness counts from the lowest-price panel (products with history, coverage of at least 30 days, currently reduced, reduced without a provable reference, display on or off). `lowest recompute` clears the `_sidrena_najnizi_30` cache and recalculates; `--all` walks the catalog in batches of 200. `lowest sweep` runs one history sweep step, the same step as the daily cron. `lowest display` reads or sets storefront display.

= Tax (VAT) =

The base price is stored in the same form as the WooCommerce regular price. On the storefront the plugin uses `wc_get_price_to_display()`, so the display follows WooCommerce → Settings → Tax (entered including or excluding tax, shop display with or without VAT). You do not need to re-enter prices after an update.

If the shop shows MPC with a custom VAT calculation (not WooCommerce Tax), hook `sidrena_cijena_price_to_display` so the sidrena amount matches the regular price. See **Hook and shortcode**.

= Settings =

Bazna cijena settings (WooCommerce submenu, or a top-level menu without Woo).

The admin and storefront text is Croatian when the site language is Croatian (or when WordPress has no other match). English, German, and Slovenian are included for en_US, en_GB, de_DE, and sl_SI. A saved prefix and tooltip stay as you typed them.

* **Automatic base price (bazna cijena) display** - Woo only; below the current price; when off, only `[sidrena-cijena]` / `[sidrena-cijena id="x"]` remain
* **Prefix** - words only, e.g. `Bazna cijena` (do not type the date here). Whatever you save is kept as typed (e.g. `Cijena na`); the default for new installs is `Bazna cijena na`.
* **Date format** - `Prefix (date)` or `Prefix date` (e.g. put `Bazna cijena na` in the prefix). Leave the prefix empty with `Prefix date` to print only the date and the amount, with no colon
* **Default reference date** - e.g. `10.09.2026.` (used for every product without its own date)
* **Per-product reference date** - Woo only; leave empty for the default; for FMCG enter `02.05.2025.`
* **Tooltip** - switch and text (translate in WPML / Polylang / Loco)
* **Marka** - taxonomy dropdown (Woo) plus a manual brand. The feed uses the product's term, then the manual brand. Each row on Proizvodi / Dodatne stavke has its own Marka field.
* **Cijena za jedinicu mjere (CJM)** - off by default. When on, Woo products and every manual row get a CJM switch plus a unit phrase (e.g. `za kg/l`). The phrase is added only to that row's sidrena label. The public feed uses separate fields: `jedinica_mjere` and `cijena_jedinice_mjere`, entered on the product or the manual row.
* **Poslovnice** - each saved outlet gets its own legal filename (store type, address, object code, storage sequence) and its own feed. An outlet with no products does not publish a file. Without WooCommerce there is no extra webshop file. With one outlet, manual rows that have no outlet go into that file.
* **Dodatne stavke** (Woo, first tab) - same repeater for services and made-to-order items. Required: name, regular price, base price. Each row has a type (proizvod or usluga), its own sidrena date (empty keeps the shop default), and a Dostupno/Nedostupno dropdown. With several outlets, choose Webshop or a poslovnica. A service is written only into that feed. Shortcode `[sidrena-cijena id="d1"]`.
* **Products** tab (without Woo) - the same repeater for the whole public pricelist, including the availability dropdown. Saved as one JSON field to avoid `max_input_vars` limits.
* **HTML stranica /sidrena-cjenik** - on the Public feed tab, Woo only, off by default. When on, `/sidrena-cjenik` publishes the full HTML pricelist. The shortcode `[sidrena-cjenik]` works either way.
* At the bottom of the Woo settings tab: **Fill empty fields from the regular price** - empty fields only; existing base prices are left alone. The date stays the shop default (e.g. 10.09.2026.). **Fill empty base prices with today's date** - same fill, plus today's date on products that have no date yet (new products after the reference day). Activation does not fill prices. The buttons walk the catalog in short steps, including each variation, show a progress bar, and resume if a request is cut off. An admin notice points at these two buttons until you run one or dismiss it. For large catalogs use WP-CLI: `wp sidrena-cijena fill` or `wp sidrena-cijena fill --today` (see **WP-CLI**).
* **Delete all data and deactivate** - removes base prices, standalone catalog, settings, public XML and archive, then deactivates the plugin. Cannot be undone.

= Import / export =

**Import/Export** tab:

* **Bulk import** - CSV or XML. Rows match first by SKU, then by ID. With Woo: a matching Woo product is updated (including stock on the webshop). If neither SKU nor ID hits a product, or the row is vrsta usluga, it is saved as a manual row (Dodatne stavke), not as a new Woo product. The template has one product example and one service example, including type, date, and outlet. Regular, sale, and base prices are mapped separately; the default is **Do not import**. Without Woo: rows with a matching SKU or ID in that catalog are updated, other rows are appended (name, regular, and sidrena are required for new rows). Empty cells are skipped. The progress bar uses AJAX batches.
* **Export price list** - the client cjenik, same CSV/XML columns as the public feed: `id`, `vrsta`, `naziv`, `sku`, `marka`, `url`, `jedinica_mjere`, `cijena_jedinice_mjere`, `maloprodajna_cijena`, `naziv_posebnog_oblika`, `sidrena_cijena`, `sidrena_datum`, `barkod`, `dostupnost`. Published products only. Variations are separate rows. Dodatne stavke are at the end. A file that contains only services leaves out SKU, brand, unit, barcode, and availability.
* **Export products without a base price** - internal columns `naziv`, `sku`, `cijena_redovna`, `cijena_akcijska`, `sidrena_cijena`, including unpublished products, only where sidrena is empty
* Base price, date, and CJM remain columns in WooCommerce **Products → Import/Export** (for the catalog, not for the price list itself)

After importing base prices, regenerate the public feed if you use it.

= Public feed =

**Public feed** tab. Goods: `https://shop.example/sidrena-cijena-robe.xml`. Services, when at least one priced service exists: `https://shop.example/sidrena-cijena-usluge.xml`. Format is a setting (default XML). `/sidrena-cijena.xml` is an alias of the goods file, or of the services file when there are no goods.

Goods columns, in this order: `naziv`, `sifra`, `marka`, `neto_kolicina`, `jedinica_mjere`, `maloprodajna_cijena`, `poseban_oblik`, `cijena_jedinice_mjere`, `barkod`, `ean_barkod`, `bazna_cijena`. Service columns: `naziv`, `maloprodajna_cijena`, `poseban_oblik`, `bazna_cijena`. `neto_kolicina` is filled only when that good has a unit or a unit price. `poseban_oblik` is `DA` while a sale price is active, otherwise `NE`. An EAN-8 or EAN-13 goes in `ean_barkod`; any other code stays in `barkod`. `bazna_cijena` is the stored regular reference price. CSV is UTF-8, separated by `;`, with a decimal comma. The HTML table may still show a link and availability. Those columns are not in the XML or CSV.

A price, sale, catalog, or manual-row change queues one rebuild about a minute later. The 10:00 run repeats the same check so a missed overnight change is published before 11:00. The same statutory body does not touch the live file or the archive. A changed body overwrites the stable URL, copies the previous bytes into the archive under the legal name, and advances that kind's storage number. The replaced file stays for 15 days. A visit to a missing file returns 503 and queues one rebuild, with a 15-minute cooldown. Files live in `wp-content/uploads/sidrena-cijena/`.

The legal download name is `{OIB or personal number}_{sales-place class}_{address}_{code}_{ROBE or USLUGE}_{storage}_{YYYYMMDD}_{HHMM}.xml`. One cjenik for every place has no class, address or code, only `ZA_SVA_PRODAJNA_MJESTA`: `{OIB}_ZA_SVA_PRODAJNA_MJESTA_{ROBE or USLUGE}_{storage}_{YYYYMMDD}_{HHMM}.xml`. Enter the number, class, address, and code on **Poslovnice**. The e-računi extension follows that same checkbox and does not publish a file per store while it is on.

**Several outlets.** Each outlet is published at `/sidrena-cijena-robe-001.xml` and `/sidrena-cijena-usluge-001.xml` (or `.csv`). With the same-cjenik option there are no per-outlet files. `/sidrena-cjenik` stays one mixed HTML table. Each outlet HTML page is `https://shop.example/sidrena-cjenik/001/`.

**Table shortcode.** `[sidrena-cjenik]` prints only the searchable table (plugin design) on any page or in an Oxygen shortcode element. `[sidrena-cjenik oznaka="001"]` limits the rows to one outlet. Columns follow the public feed: name, SKU, brand, barcode, unit, unit price, retail price, sale-form name, base price, availability. The name links to the product URL when one is set. The Public feed tab lists these shortcodes with a copy button.

**Archive shortcode.** `[sidrena-arhiva]` prints only the archived filenames and dates, in the same light-blue list. `[sidrena-arhiva oznaka="001"]` limits the list to one object code. The public archive page groups files by outlet when several are on. The Public feed tab shows these shortcodes with a copy button.

Without WooCommerce, the same table is also a page at `https://shop.example/sidrena-cjenik/`. On a WooCommerce shop that page is off until you turn on **HTML stranica /sidrena-cjenik** on the Public feed tab.

= CJM =

In settings, enable **Cijena za jedinicu mjere (CJM)**. On each Woo product and variation, and on each row of **Proizvodi** or **Dodatne stavke**, a **CJM** switch appears. When that row's switch is on, you enter a unit phrase (e.g. `za kg/l`).

`Bazna cijena` + `za kg/l` + parentheses format = `Bazna cijena za kg/l (10.09.2026.)`
`Bazna cijena` + `za kg/l` + “na” format = `Bazna cijena za kg/l na 10.09.2026.`

= Compatibility =

Works alongside the Croatian 30-day Omnibus plugins **WooCommerce Lowest Price** by Igor Kovačić (1.x) and Media X / Borko Livić (2.x). Bazna cijena is the fixed reference price; those plugins show the lowest price in the last 30 days while a product is on sale. When both are active the storefront order is: current price → bazna cijena → 30-day lowest price, without a duplicate base-price line. WPML and Polylang store each translation as its own product and do not copy the sidrena field, so the storefront uses the default-language sidrena when the translated product has none.

The core filter is `woocommerce_get_price_html` (priority 9999). It covers Storefront, Astra, GeneratePress, OceanWP, Kadence, Blocksy, and most themes that call `$product->get_price_html()`.

Builders that often skip that filter have extra PHP hooks plus JS injection into their `.price` container:

* **Elementor / AnyWhere Elementor** - widget `woocommerce-product-price`
* **JetWooBuilder / ShopEngine** - `jet-single-price`, `shopengine-product-price`
* **WPBakery** - shortcode `[product_price]`, wrapper `.wpb_wrapper > p.price`
* **Oxygen** - Product Price element (`.oxy-product-price`)
* **Divi 4 / Divi 5** - module `et_pb_wc_price` / block `divi/wc-product-price`
* **Bricks** - element `product-price`
* **Beaver Builder** - WooCommerce price module
* **Breakdance / Brizy** - CSS selectors for price elements
* **Avada / Fusion** - Woo Price theme builder element
* **Woodmart / Flatsome** - `.wd-single-price`, `.product-page-price`
* **WooCommerce Blocks** - `woocommerce/product-price`

If a theme still does not show the line, put the shortcode or hook below the price in the template or loop.

= Hook and shortcode =

Output goes through `woocommerce_get_price_html` (product page, shop, archive, related products - anywhere the theme calls `get_price_html()`), Woo blocks, and popular page builders.

For custom product loops (Elementor, page builder, custom PHP) use:

`[sidrena-cijena id="123"]`
`[sidrena-cijena id="123" prikaz="sidrena"]`
`[sidrena-cjenik]`
`[sidrena-cjenik oznaka="001"]`
`[sidrena-arhiva]`
`[sidrena-arhiva oznaka="001"]`

`[sidrena-cjenik]` prints only the searchable pricelist table, using the plugin table design. Put it on any page or in an Oxygen shortcode element. With multiple outlets, `oznaka` limits the table to that poslovnica. Without it, the table lists every product.

`[sidrena-arhiva]` prints only the archive file list: each legal filename and its date. It does not add a title or a back link. `oznaka` keeps one object code. Older filenames that have no object code stay in the list only when `oznaka` is omitted.

Without WooCommerce, `[sidrena-cijena id="123"]` prints that catalog row's current price and base-price line. On a shop, `[sidrena-cijena id="d1"]` does the same for a row on **Dodatne stavke**. Add `prikaz="redovna"`, `prikaz="akcijska"`, or `prikaz="sidrena"` to print only that amount, for example `120,00 €`. Without `prikaz`, the full line with the label and tooltip stays. An empty sale price prints nothing. A variable product with a price range prints `od` plus the amount. Paste it once and change prices in Bazna cijena, not on the page.

In a PHP template:

`echo do_shortcode( '[sidrena-cijena]' );`
`do_action( 'sidrena_cijena' );`
`sidrena_cijena();`
`sidrena_cijena( $product );`

Filter the storefront amount after WooCommerce tax display. Arguments: `$amount` (float), `$product` (`WC_Product`), `$raw` (stored sidrena string, same basis as `_regular_price`). Does not change the value stored in the product field.

```
add_filter( 'sidrena_cijena_price_to_display', function( $amount, $product, $raw ) {
    return (float) $amount * 1.25;
}, 10, 3 );
```

= Kako prikazati baznu cijenu za dostavu? =

Dostavu postavite kao uslugu (kartica Dodatne stavke ili Proizvodi, vrsta Usluga) te koristite shortcode za programatski ispis, npr. `[sidrena-cijena id="d1" prikaz="sidrena"]`. Na trgovini s WooCommerceom ručni redak ide s prefiksom `d`. Integracija baznih cijena za dostave nije dio plugina zbog raznih dostupnih načina kalkulacije i prikaza istih.

= Custom CSS =

The line under the product price has the class `sidrena-cijena`. Use it for color, size, or alignment. The tooltip is on hover/focus of the whole row (no “i” icon). Default: 14px / 12px on mobile, `font-weight: 400`.

HTML structure:

`<span class="sidrena-cijena sidrena-cijena--has-tooltip">`
`  <span class="sidrena-cijena__text">…</span>`
`  <span class="sidrena-cijena__tooltip">…</span>`
`</span>`

Classes:

* `.sidrena-cijena` - the whole row under the product price (main class for styling)
* `.sidrena-cijena__prefix` - prefix text with the date (e.g. Bazna cijena (10.09.2026.))
* `.sidrena-cijena__sep` - colon between prefix and amount, or a space when the prefix is empty and the date format is plain
* `.sidrena-cijena__amount` - base price amount
* `.sidrena-cijena__tooltip` - tooltip text (hover/focus on the whole row, no icon)
* `.sidrena-cijena--variable` - variable product while no variation is selected

Example:

`.sidrena-cijena { font-size: 14px; color: #555; }`
`.sidrena-cijena__amount { font-weight: 700; color: #111; }`

== Privacy ==

The dashboard widget can include an optional MJDD newsletter sign-up. Nothing is sent unless an administrator ticks the consent box and submits the form. Only then does the plugin send one plain-text message to hello@mjdd.hr containing the entered e-mail address, the site URL, the site name, the date and time, and the plugin version. Nothing else is sent, and the widget makes no other remote call.

Opcionalna prijava na newsletter u widgetu nadzorne ploče šalje unesenu e-mail adresu, URL stranice, naziv stranice, datum i verziju plugina na hello@mjdd.hr tek nakon što korisnik označi privolu. Ništa drugo se ne šalje.

== Changelog ==

= 2.0.2 =
* Javni XML/CSV i HTML cjenik: naziv varijacije opet uključuje oznaku veličine i kad se kratka oznaka (S, M, L) pojavljuje kao slovo u nazivu proizvoda, npr. „Sova - S”, „Mumije - M”, „Labudovi - L”. Public pricelist variation names keep the size label even when a short size letter also appears in the product title.

= 2.0.1 =
* Natpis (prefiks) koji upišete u Postavkama ostaje kako ste ga upisali, npr. „Cijena na”; plugin ga više ne prepisuje u „Bazna cijena na”. The prefix you save is kept as typed and is no longer rewritten.
* Naziv datoteke cjenika kad je uključeno „za sva prodajna mjesta” više ne sadrži razred prodajnog mjesta („webshop”): `OIB_ZA_SVA_PRODAJNA_MJESTA_ROBE_…` (Pravilnik NN 132/2026, br. 1584, čl. 6). The same-cjenik filename no longer contains the sales-place class.
* WC tested up to 11.3.

= 2.0.0 =
* Natpisi koje vidi trgovac i kupac koriste zakonski naziv „bazna cijena” (Pravilnik NN 132/2026). Tehnički identifikatori, shortcodeovi [sidrena-cijena] i naredbe wp sidrena ostaju; dodani su aliasi [bazna-cijena] i wp bazna. User-facing labels use the statutory name bazna cijena (NN 132/2026). Identifiers and existing shortcodes/CLI stay; [bazna-cijena] and wp bazna are aliases.
* Najniža cijena u zadnjih 30 dana (ZZP čl. 19). Bilježenje povijesti kreće samo. Prikaz na izlogu ostaje isključen dok ga ne uključite na kartici Najniža cijena.
* Precrtana redovna cijena i postotak oznake mogu pratiti referentnu cijenu (postavka, zadano isključeno). Ručna potvrda referentne cijene na Spremnosti i na proizvodu, samo za isti početak sniženja.
* 30-day lowest price before a reduction. Recording starts automatically on upgrade. The storefront line stays off until the Najniža cijena tab enables it.
* Nadzorna ploča: widget „MJDD Sidrena cijena” sa stanjem usklađenosti i opcionalnom prijavom na newsletter. Dashboard widget with compliance status and an optional newsletter sign-up.

= 1.29.12 =
* Bez WooCommercea i uz poslovnice: `/sidrena-cjenik` i `[sidrena-cjenik]` bez oznake više ne vrti „Cjenik se priprema” — prikazuju se poveznice na cjenik po poslovnici.
* Ručni cjenik: spremanje bez naziva, redovne ili bazne cijene javlja upozorenje; ispunjavanje provjerava polja prije slanja.
* Upute na kartici Proizvodi: obavezna bazna cijena (ne samo sidrena u tekstu).

= 1.29.11 =
* Jedna arhivska datoteka po danu po cjeniku: više promjena istog dana prepisuje isti naziv bez novog broja pohrane; arhiva se skuplja na jednu kopiju po danu.
* Admin i javne stranice arhive: tekst usklađen s tim ponašanjem.

= 1.29.10 =
* Više poslovnica bez WooCommercea: batch generiranje (cron i Generiraj javni cjenik) opet puni HTML i XML po poslovnici iz ručne tablice usluga.

= 1.29.9 =
* Generiraj javni cjenik: prikupljanje u koracima putem AJAX-a, traka napretka, nastavak nakon osvježenja stranice; pouzdaniji lock i bez sukoba s wp-cronom.
* Arhiva: važeći javni XML/CSV se kopira u arhivu kad još nema arhivske kopije (prazna arhiva uz postojeći cjenik).
* Cron i red čekanja koriste isti batched posao kao ručno generiranje.

= 1.29.7 =
* Generiraj javni cjenik: ručno osvježava HTML i datoteke na fiksnim adresama čak i kad se cijene nisu promijenile; jasnija poruka kad arhiva ostaje prazna.

= 1.29.6 =
* Javni HTML cjenik i Woo polja: zadani naslov i stupci kažu bazna cijena umjesto sidrena.

= 1.29.5 =
* text changes

= 1.29.4 =
* Arhiva cjenika: gumb Obriši sve u zaglavlju kartice. Briše samo arhivske datoteke; važeći javni cjenik ostaje.

= 1.29.3 =
* HTML cjenik page shows a download button for each live file: roba and usluge when both exist.

= 1.29.2 =
* Zadani natpis na izlogu ostaje Bazna cijena. Ako je prefix bio samo Cijena (ili Cijena na), pri sljedećem učitavanju postavki automatski prelazi na bazna cijena, osim ako ste u adminu odabrali „Zadrži sadašnji natpis”.

= 1.29.1 =
* Product and variation editor: **Isključi iz javnog cjenika** drops that row from the public XML, CSV, and HTML cjenik. The same choice is in bulk edit (variable products apply it to every variation).
* Vrsta: a virtual product or variation with no saved choice is Usluga. A saved Proizvod or Usluga still wins.

= 1.29.0 =
* Javni cjenik po NN 132/2026 (1584): zasebne datoteke robe i usluga, stupci iz čl. 3., naziv s OIB-om ili matičnim brojem i vremenom GGGGMMDD_SSMM, ista URL adresa, nova arhiva samo kad se sadržaj promijeni, čuvanje 15 dana od zamjene, obnova do 11:00.

= 1.28.6 =
* Javni cjenik: WPML se prepoznaje samo kad je Sitepress učitan (lažni wpml_* filteri više ne šalju lang=all). Kad wc_get_products vrati 0, katalog se puni SQL putem. Kad je count 0, admin pokazuje dijagnostiku upita.

= 1.28.5 =
* Javni cjenik/XML/CSV uključuje objavljene proizvode i kad je Woo vidljivost skrivena iz kataloga (B2B). Bez WPML/Polylang upit koristi suppress_filters da drugi dodaci ne vrate prazan upit u adminu.

= 1.28.4 =
* Javni cjenik s WPML-om: upit radi u all jezicima, wpml_object_id vraća izvornik kad nema prijevoda, tipovi proizvoda kao kod popunjavanja. Admin upozori kad je count 0.

= 1.28.3 =
* Javni cjenik/XML: WPML upit za proizvode koristi lang=all (kao popunjavanje), pa generiranje više ne završava s count=0 kad je aktivan WPML.

= 1.28.2 =
* WooCommerce product and variation editor: Vrsta dropdown (Proizvod or Usluga) under bazna cijena; value goes into the public feed vrsta column.
* Products list bulk edit can set Sidrena vrsta (variable products apply to all variations).

= 1.28.1 =
* Popunjavanje: ispravljen prikaz brojeva u dijagnostici (%1$d umjesto nezamijenjenih mjesta).
* Kad Woo upit vrati 0 roditelja, a u bazi ima praznih sidrenih polja, gumb koristi SQL put (kao wp sidrena-cijena fill). Upit za proizvode uključuje sve registrirane tipove te WPML/Polylang sve jezike.

= 1.28.0 =
* Popunjavanje praznih sidrenih polja prikazuje pregled prije pokretanja i jasne razloge kad nijedna stavka nije upisana (broj upisanih stavki, Woo roditelji, prazna polja u bazi).
* Uklonjena administratorska obavijest o nacrtima pravilnika (13. studenog 2026).

= 1.27.0 =
* Javni cjenik lists the archive, one tab per poslovnica. Open a file from its name. A red X asks, then deletes that archive file only.
* A shop without WooCommerce that has poslovnice no longer gets a second webshop file. One poslovnica takes manual rows that have no outlet. Two or more leave those rows out until you pick one.
* Saving the catalog, an import, or Poslovnice no longer publishes. Generate public feed, the daily run after 00:05, WooCommerce price and stock changes, activation, and a missing public file still do.

= 1.26.0 =
* The interface is Croatian by default. English, German, and Slovenian catalogs ship in the plugin: en_US, en_GB, de_DE, and sl_SI.
* Croatian is also shipped as hr, so a Croatian site does not fall back to an empty translation.

= 1.25.0 =
* The default storefront label is Bazna cijena. A saved prefix of Bazna cijena is left as typed. If the label is only Cijena, an admin notice offers the switch and can be dismissed.
* The default tooltip uses the statutory wording: the bazna cijena is the retail price on the reference day, not the sale price and not the lowest price in 30 days.
* The public XML/CSV is rebuilt about a minute after a product price, sale, or stock change, including trash and delete. The daily run after 00:05 stays.
* Plugin title includes bazna cijena. The slug is unchanged. Draft pravilnik fields (net quantity, a bazna_cijena column, exemptions, and publishing only when a price changes) wait for a version after 13 November 2026, once the text is in Narodne novine.

= 1.24.8 =
* Proizvodi and Dodatne stavke show 50 rows per page, so a large manual catalog stays usable.
* Bulk import matches by SKU first, then by ID. Map either column. A row that hits neither becomes a new manual item.
* On WPML and Polylang, a translated product uses the default-language sidrena when its own field is empty.

= 1.24.7 =
* `/sidrena-cjenik` keeps the webshop table and always offers the webshop XML/CSV download when several outlets are on. Each outlet has its own HTML page at `/sidrena-cjenik/{oznaka}` with that outlet's table and download.
* `[sidrena-arhiva oznaka="001"]` lists archive files for one object code. The public archive page groups files by outlet.
* An empty prefix with the plain date format prints only the date and the amount, with no colon.

= 1.24.6 =
* Services agreed on request can be listed under the priced rows. They print at the bottom of the HTML cjenik, with the criteria that form the price. They stay out of the XML, CSV, and archive.

= 1.24.5 =
* Archive links for the ministry filenames (spaces, time colon, commas in an address) open the file. Older `sidrena-cijena_DD-MM-YYYY` links stay as they were.
* The WordPress.org plugin banner is the MJDD price-tag artwork.

= 1.24.4 =
* Filling empty sidrena prices walks variable products one variation at a time, in short steps, with a progress bar. If a request is cut off, the next step continues from that variation. Existing sidrena prices are not overwritten.
* A variation row in the public XML, CSV, and HTML pricelist uses the parent title plus every attribute, including when WooCommerce stores only the parent name.
* The archive file list no longer depends on brace patterns in `glob()`, so hosts without that flag still list XML and CSV files.

= 1.24.3 =
* The Public feed tab places the address, HTML cjenik, archive, and the two shortcodes in two columns.
* Each outlet feed uses that outlet's own availability. Webshop stock is not copied onto other poslovnice.

= 1.24.2 =
* `[sidrena-cijena prikaz="redovna"]`, `prikaz="akcijska"`, or `prikaz="sidrena"` prints only that amount. Without `prikaz` the full line stays. An empty sale price prints nothing. A variable product with a range prints `od` plus the amount.

= 1.24.1 =
* A CSV/XML row sent to Webshop with an empty SKU, or with vrsta usluga, is saved on Dodatne stavke.
* The WordPress footer thank-you is hidden on the Bazna cijena screen.

= 1.24.0 =
* Manual rows have a type (proizvod or usluga), their own sidrena date, and, when several outlets are on, a choice of webshop or poslovnica. An empty date keeps the shop default. The shortcode uses that row's date.
* Public XML/CSV adds `vrsta` and `sidrena_datum`. With several outlets, `/sidrena-cijena.xml` stays the webshop file. Each poslovnica keeps its own feed, HTML table, and 30-file archive. A service is written only into the feed it belongs to. A file that contains only services leaves out SKU, brand, unit, barcode, and availability.
* The import template includes one product example and one service example. A SKU that is not a Woo product becomes a manual row. Import can map type, date, and outlet.

= 1.23.0 =
* The public HTML pricelist and `[sidrena-cjenik]` serve the table saved with the feed. A missing file shows a preparing message and queues one rebuild instead of loading every product on the request.
* The Public feed tab shows the HTML cjenik address in the same light-blue card as the archive and the table shortcode, whether or not the page is turned on.
* `[sidrena-arhiva]` prints only the archive filenames and dates.
* Activation no longer copies regular prices into empty sidrena fields. An admin notice points at the two fill buttons until you run one or dismiss it.
* When daily generation is on and `DISABLE_WP_CRON` is not set, the Public feed tab warns that 00:05 runs on the next PHP request and how to call `wp-cron.php` from system cron. It also warns when the last successful file is older than 26 hours.

= 1.22.0 =
* CSV/XML import keeps valid UTF-8 and converts other files from ISO-8859-2 or Windows-1250, so Croatian letters such as š and ž stay intact.
* The plugin directory description stays within the 2,500-word limit. Setup notes (WP-CLI, tax, settings, the public feed, CJM, compatibility, the shortcode, and custom CSS) are in Frequently Asked Questions.

= 1.21.0 =
* Archive filenames follow the ministry example: `prodavaonica_Ilica 150 Zagreb_P-01_104_01.10.2026_07:45`. Spaces, hyphens, and typed case stay. Date is DD.MM.YYYY and time is HH:MM. Windows servers write the time as `07-45`.
* Public XML/CSV and the HTML pricelist include `marka`. Settings: pick a product taxonomy and/or type a fallback brand. Manual rows (Proizvodi / Dodatne stavke) have their own Marka field.

= 1.20.0 =
* Variable products: when WooCommerce leaves the variation price empty because the remaining in-stock variations share one price, the sidrena line is still shown with that variation's price.
* The variable sidrena range uses visible variations only. The storefront script waits until the variation price box exists before inserting the line.

= 1.19.0 =
* A missing public feed no longer rebuilds the whole catalog during the visit. The request returns 503 and queues one background rebuild, with a lock and a 15-minute cooldown.
* `[sidrena-cijena]` shows a price only for a published product the visitor can open. Drafts, private products, and password-protected products stay hidden. The public XML, CSV, and HTML cjenik include published products even when WooCommerce catalog visibility is hidden (common on B2B shops). **Isključi iz javnog cjenika** on the product, variation, or bulk edit leaves that row out. A virtual product with an empty Vrsta is published as a service. Use the filter `sidrena_cijena_include_in_public_feed` to tighten that list.
* Staged import files are stored outside the uploads directory and removed with the full data wipe. Error text from a failed wipe or feed write is logged, not shown to the visitor.

= 1.18.0 =
* Import/Export → Export price list downloads the client cjenik. CSV and XML use the same columns as the public feed, for published products only.
* Export of products missing a sidrena price stays the internal price list (name, SKU, regular, sale, sidrena).

= 1.17.0 =
* Public XML/CSV uses one retail price (`maloprodajna_cijena`) plus `naziv_posebnog_oblika`. An active sale price writes `akcija` unless the product or manual row sets another name.
* Public feed also has `jedinica_mjere` and `cijena_jedinice_mjere`. The CJM label suffix stays on the storefront line and is no longer a feed column.
* Sidrena and retail amounts in the public feed follow the shop tax display.

= 1.16.0 =
* Unit of measure (CJM) on each manual row of Proizvodi and Dodatne stavke, when that setting is on. The same switch stays on Woo products.
* The unit phrase is part of that row's sidrena label, the public feed field `mjerna_jedinica`, and a Mjerna jedinica column in the HTML table.

= 1.15.0 =
* HTML pricelist table (shortcode and `/sidrena-cjenik`) includes barcode and Dostupno/Nedostupno as well as the prices.
* Without WooCommerce, each catalog row has a Dostupno/Nedostupno dropdown. Import can map that column.
* WooCommerce shops can turn on the public page `/sidrena-cjenik` from the Public feed tab. It stays off until then.
* WooCommerce: first tab **Dodatne stavke** uses the same row repeater. Saved rows are appended to the end of the shop XML/CSV (and each outlet file). Shortcode `[sidrena-cijena id="d1"]`.

= 1.14.0 =
* Settings switch "Više poslovnica?". When on, the Poslovnice tab stores the legal filename fields per outlet and the products that belong to it.
* Each outlet publishes `/sidrena-cijena-{oznaka}.xml` (or `.csv`) and its own 30-file archive. Daily generation after 00:05 covers every outlet that has products.
* Shortcode `[sidrena-cjenik]` prints only the pricelist table (plugin design) on any page. Optional `oznaka="001"` limits the rows to one outlet.

= 1.13.0 =
* Standalone catalog: copy / trash / add-row icons, and a per-row `[sidrena-cijena id="x"]` shortcode for non-Woo pages.
* Public feed always includes `dostupno`/`nedostupno` from WooCommerce stock and barcode from GTIN, UPC, EAN or ISBN.

= 1.12.2 =
* Variable products: stop the MutationObserver loop that froze the product page after selecting a variation.
* Update the sidrena line when switching variations instead of keeping the first variation’s price.

= 1.12.1 =
* Variable products: do not strip the selected variation’s sidrena line. Dedupe stays inside the price node, not the whole `.summary`.

= 1.12.0 =
* Public archive filenames follow the HOK webinar template: `OBLIK_ADRESA_OZNAKA_POHRANA_YYYYMMDD_HHMM` (date format YYYYMMDD, time HHMM).
* Daily regeneration runs after 00:05 so the day's pricelist is published before the 08:00 deadline.
* Public feed settings: store type, address, object code, and storage sequence.

= 1.11.0 =
* Works without WooCommerce: product repeater, same XML/CSV feed, public HTML pricelist at `/sidrena-cjenik`.
* Polylang: `pll_translate_string()` is called with the language code (or `pll__()`), fixing a PHP 8 critical error.

= 1.10.1 =
* CSV exports neutralize spreadsheet formula prefixes (=, +, -, @, tab, CR) to prevent formula injection from product data.
* Direct file access guards on remaining PHP entry points (ABSPATH).

= 1.10.0 =
* Public feed format setting: XML or CSV (`/sidrena-cijena.xml` or `/sidrena-cijena.csv`). Archive files keep the type they were generated as.

= 1.9.9 =
* Directory identity: MJDD Sidrena Cijena (slug mjdd-sidrena-cijena). Product meta, settings, shortcode, and storefront CSS class are unchanged.
* Public archive CSS is registered and printed via WordPress style APIs.
* Uploads paths use wp_upload_dir() only.

= 1.9.8 =
* Settings button to fill empty sidrena prices with today's date (products added after 10.09.2026.). WP-CLI: `wp sidrena-cijena fill --today`.

= 1.9.7 =
* Settings action to delete all plugin data and deactivate the plugin.

= 1.9.6 =
* Filter `sidrena_cijena_price_to_display` for shops that add VAT outside WooCommerce Tax.

= 1.9.5 =
* Compatible with WooCommerce Lowest Price by Igor Kovačić and Media X (Borko Livić): one sidrena line, placed above the 30-day lowest price.

= 1.9.4 =
* English readme for the WordPress.org Plugin Directory.
* CSV export no longer uses direct fclose() on php://output.

= 1.9.3 =
* Prefix and tooltip are translated per language (WPML, Polylang, TranslatePress, Loco).
* Tooltip switch, on by default.
* Automatic display switch; when off, only the shortcode remains.

= 1.9.2 =
* Admin REST/AJAX no longer triggers public XML generation or a permalink flush.
* Date format: Prefix (date) or Prefix date. The word “na” belongs in the prefix, not as a separate option.

= 1.9.1 =
* Prefix preview in settings updates immediately when the date format changes.

= 1.9.0 =
* Sidrena price is always shown below the price; the “only on sale” option was removed.
* Shortcode [sidrena-cijena] for product loops.

= 1.8.0 =
* 30-day public XML archive at /arhiva-sidrene-cijene (cron at 08:00).
* Sidrena price is no longer filled automatically when saving a product.

= 1.7.0 =
* Public XML: “Regenerate public XML daily at 08:00” option (on by default).

= 1.6.1 =
* Storefront format: Prefix (date) or Prefix na date.

= 1.6.0 =
* Bulk CSV/XML import by SKU, price mapping, and AJAX progress bar.

= 1.5.0 =
* Admin split into Settings, Import/Export, and Public XML tabs.

= 1.4.1 =
* Storefront sidrena price uses WooCommerce tax display. If prices are entered without VAT and the shop shows prices with VAT, sidrena no longer stays as a net amount.

= 1.4.0 =
* Prefix is text only (Bazna cijena); the date is added from the default or the product date.

= 1.3.1 =
* Sidrena price: 14px on desktop, 12px on mobile.

= 1.3.0 =
* Public XML price list at /sidrena-cijena.xml, regeneration from WooCommerce → Bazna cijena.

= 1.2.2 =
* Sidrena price is no longer bold (Elementor Product Price).

= 1.2.1 =
* Removed the “i” icon; the tooltip stays on hover of the whole row.

= 1.2.0 =
* Compatibility for Elementor, WPBakery, Oxygen, Divi, Bricks, Beaver, Avada, Woodmart, Flatsome, JetWooBuilder, and Woo blocks.

= 1.1.1 =
* Sidrena price also shows in the Elementor Product Price widget.

= 1.1.0 =
* Price list and audit export (CSV/XML) in settings.
* CJM switch and prefix suffix on products.
* Universal display hook next to WooCommerce blocks.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 2.0.2 =
Fixes variation names in the public pricelist when a short size label also appears in the product title. Ispravlja nazive varijacija u javnom cjeniku kad se kratka oznaka veličine pojavljuje i u nazivu proizvoda.

= 2.0.1 =
Fixes the prefix that was reset to „Bazna cijena na” and the „webshop” part in the same-cjenik filename. Ispravlja vraćanje natpisa na „Bazna cijena na” i „webshop” u nazivu datoteke.

= 2.0.0 =
History recording starts automatically. The 30-day lowest-price line stays off until you enable it on the Najniža cijena tab. Bilježenje povijesti kreće samo. Prikaz najniže cijene ostaje isključen dok ga ne uključite na kartici Najniža cijena.
