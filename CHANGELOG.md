# Changelog

All notable changes to Content AI are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Fixed
- **Connecting, disconnecting, revoking and syncing AdSense send the site identifier again (#271)**: the four requests were rejected by the platform, so the integration could never be activated.
- **A request the platform rejects no longer breaks the page**: the list of problems it answers with was used as a text and stopped PHP; it is now shown as the error message.

### Fixed
- **Saving the publisher list or connecting AdSense no longer erases other networks from ads.txt (#270)**: the plugin only rewrites its own marked block; emptying the list removes that block, not the file.

### Fixed
- **A paid article is no longer marked failed without asking the platform (#267)**: after 30 minutes the plugin asks one more time and imports the article if it is ready; a job still running is kept, and only after 24 hours is it given up on. Meanwhile it goes behind new articles in the queue.
- **A keyword whose article failed shows as failed (#267)**: the database column did not accept that status and stored it blank; rows already stored that way are repaired on update.
- **Internal links are no longer inserted inside headings, existing links, tag attributes or comments (#268)**: the mask for excluded tags never matched; it now does, keeps the byte length of the content, and a link is skipped if its position no longer holds the keyword.

### Changed
- **Provider name exposure (1platform-api#1043): the link-building tool is labelled "Link Building" again**: the Tools card, the Tools sidebar, the section page title and the Logs provider name and filter said "Publisuites". The rule that keeps vendor names out of client-facing UI names it explicitly, so they now say "Link Building" (the Spanish "Link building" depends on a translation of the `1platform-content-ai` textdomain, which the plugin does not ship yet). This **reverts the explicit request of #44** (v2.12.2, "Renamed Link Building to Publisuites"). An unmapped Logs provider now shows "External Service" instead of its raw id, and the internal setup messages say "Marketplace". The data key `publisuites`, the `section=publisuites` admin URL and the class names are unchanged; the "View on marketplace" link still points to the marketplace's own site, and the readme's External Services disclosure still names it. Guarded by `LinkBuildingLabelTest`, which renders the four screens and scans every translatable literal and provider display name for vendor names.

### Fixed
- **The plugin was not published since 3.2.0, and every update since 2.40.0 skipped its upgrade routine (#208, #209)**: the PROD pipeline committed each new version to `main` and pushed it, and `main` is protected with `enforce_admins`, so from 2026-08-16 every push came back `GH006` and `release` and `svn-deploy` never ran — WordPress.org stayed on 3.2.0 while `main` moved on. The version now comes from the latest stable tag (same conventional-commit classification, over every first-parent commit since that tag) and is stamped into the package copy that ships — plugin header, readme `Stable tag:` and the changelog section WordPress.org renders — by `.github/scripts/release_version.py`. Nothing is written to `main`; the tag, the GitHub Release zip and the SVN copy are the commit the run tested, and each release's changelog lines travel in its tag annotation so later packages keep the history. Separately, `CONTAI_VERSION` was a second literal that had drifted from the header (2.40.0 against 3.2.1); it gates `contai_maybe_upgrade()`, so migrations, cron re-registration and the transient flush have not run on any update since 2.40.0, and the version reported to the platform was wrong. It is now read from the header (`contai_plugin_header_version()`), so the first update with this change runs the upgrade routine once on every site. Guarded by `ReleasePipelineContractTest` (no write to `main`, tag at the run commit, and the script run against a throwaway repository) and `PluginHeaderVersionTest`.

### Security
- **La clave de aplicación embebida se trata como identificador público, no como secreto (#205)**: `Config.php` publica una clave de API por entorno dentro de `DEFAULT_CONFIG`, y esas líneas viajan **dentro del `.zip`** que WordPress.org sirve (`deploy.sh` publica por SVN y `.distignore` no excluye `includes/`). Un cliente que cualquiera descarga no puede guardar un secreto: esconderlo en un paso de build o en otro archivo sólo cambia cuánto se tarda en leerlo de vuelta. Así que el valor se declara **público por diseño** y la protección se muda a donde sí aguanta — el servidor. Lo que hace tolerable esa decisión es un invariante concreto, no una esperanza: la clave de aplicación es **la mitad** del modelo de dos tokens; compra un token de aplicación en `/auth/token` y un token de aplicación **solo** no llega a los datos de ningún usuario, porque toda ruta con alcance de usuario exige además `x-user-token`, que se acuña con la clave personal del dueño del sitio y **no** está acá (vive en una opción cifrada de WordPress, leída sólo por `getUserApiKey()`). Ese invariante quedó fijado con un test en `1platform-api`, y `/auth/token` pasó a limitarse **por clave** además de por IP: antes el único cubo era por IP, así que una clave repartida entre muchos pares no tenía techo — medido contra producción el 2026-09-07, 60 peticiones con 60 claves DISTINTAS desde un par compartieron un cubo (57 dieron 429), que es justo la forma que una clave en 60 pares nunca toca. Además, `development` y `staging` compartían literalmente el mismo valor: la clave de QA se publicaba **dos veces** en el `.zip` y "rotar la de development" era imposible de acotar. `development` pasa a un marcador que no es una credencial (su `base_url` es `http://127.0.0.1:8000`; quien corre una API local usa la suya vía `CONTAI_APP_KEY_DEVELOPMENT`), y un test guarda que no haya dos entornos compartiendo valor ni un valor de producción en blanco — que rompería la instalación limpia que un plugin de WordPress.org tiene que soportar sin configuración. El barrido histórico con `gitleaks` sobre los 288 commits dio **9 hallazgos, los 9 en este mismo archivo y ninguna otra credencial en toda la historia**; las dos líneas que quedan llevan una excepción `gitleaks:allow` anclada a la línea, no al archivo. Rotar el valor embebido **no revoca** el viejo — cada instalación sin actualizar lo sigue presentando — así que el orden correcto está escrito en `docs/RUNBOOK-rotacion-clave-app.md`: emitir, publicar, esperar la migración, y recién entonces revocar.

### Added
- **A site 1Platform created can set itself up, with nobody in front of it (WPS-05, WPS-06)**: new public entry point `contai_remote_bootstrap( array $payload ): array`, backed by `ContaiRemoteBootstrapService`. Until now every site began the same way — a person opens the licence screen, pastes a key, then opens the site wizard and fills in thirteen fields. That is fine for a site somebody is already sitting in front of, and impossible for one the platform just built: there is no administrator yet. This runs the same sequence the two screens run, **in the same order and by calling the same services** — `saveApiKey` → `clearUserToken` → `refreshUserProfile` → `ensureWebsiteExists`, then the wizard options and the `site_generation` job — rather than reimplementing either of them, so a change to the licence flow cannot leave this path behind. The reason it has to run *inside* WordPress at all is that the key is encrypted with the site's own salt (`contai_encrypt_api_key` → `wp_salt()`): the ciphertext differs in every installation and cannot be written from outside, which also rules out the alternative of a robot signing into `wp-admin` and posting the form, a thing that would break on any nonce, redirect or markup change. Three behaviours are load-bearing and each has a test that fails when it is removed: the **stale user token is cleared** before the profile is read, because a token minted for a previous key stays valid-looking and skipping the clear makes the site authenticate as whoever owned it before; a **key that does not authenticate is deleted**, because leaving it behind shows "connected" on the licence screen forever over a key that authenticates as nobody; and an **already-running build is not queued twice**, because a retried provision or a second visit racing the first would otherwise bill the owner twice for one site. A licence with no configuration attached is a success, not a failure — the owner can still run the wizard by hand. The step count for the job's progress block is read from the job class rather than hard-coded, since the runner reads it back to know when it is finished. Never echoes and never redirects: it is called from `init`, not from a form handler.

### Fixed
- **Generated comments were dated independently of the post they answer, so about half of every site's comments were stamped before their own article (#118, #119)**: both AdSense reports on this plugin are verdicts of *"Other Low Value Content — the site currently appears inactive or lacks sufficient curation"*, and the reporter's own reading of Google's screenshots singled out disparate, incoherent dates. That part is not a content-strategy question, it is arithmetic. Two independent copies of the same rule — `ContaiCommentsGenerationService::generateRandomPastDate()`, the path `ContaiSiteGenerationJob` runs, and `ContaiGenerateCommentsPanel::generate_random_past_date()` — drew each comment date from a fixed `wp_rand(strtotime('-1 year'), time())` window that never looked at the post, while posts themselves are spread across the same 365 days by `ContaiPostMaintenancePanel::randomize_post_dates()`. Two independent draws over one year put roughly half the comments before their article. Measured in PHP 8.3 over the shape the reports describe — 100 posts spread across the year, 3 comments each — the replaced rule produced **157 of 300 comments (52.3%) dated before their own post, the worst 336 days early**; the shipped rule produces **0 of 300**. Both call sites now go through one owner, `ContaiCommentsService::commentDatesForPost()`, which draws from `[post publication, now]` so a comment can be neither older than its article nor in the future; a post dated in the future collapses the window to the post's own instant instead of inverting it. Arithmetic runs in GMT and the local column is derived from it, which also removes a second-order bug in the replaced code: it produced a GMT string with `gmdate()`, stored it in the *local* `comment_date` column, and then ran `get_gmt_from_date()` over that already-GMT value, shifting both columns by the site offset on every site not running UTC. The two dead randomisers are removed rather than left behind — an unused copy of the rule being exactly how this defect came to exist twice. Guard detail worth knowing when reading `gmtStringToTimestamp()`: an unreadable date has to be rejected on `> 0`, not on `!== false`, because `strtotime('0000-00-00 00:00:00 +0000')` is `-62169984000` rather than `false`, and `get_gmt_from_date()` reports a date it cannot parse by returning `gmdate($format, 0)` — the epoch — rather than `false` (`wp-includes/formatting.php:3673-3675`, WordPress 7.0.2, read from source); and an empty column has to be rejected before `strtotime()` sees it, because `strtotime(' +0000')` returns *now*, which would silently discard the real date sitting in the sibling column. Covered by 14 new tests across the rule and its wiring, with the writer inventory asserting that every `wp_insert_comment()` caller in the plugin goes through the shared rule so a third copy cannot inherit nothing; 9 mutants, 9 killed. **This does not resolve either issue**: an AdSense re-review is an external verdict, both reported domains are suspended, and the rest of both reports (content depth, template diversity, the authorship model) is product work. It removes one mechanical signal that was measurably there.

### Added
- **Search Console performance panel (SCP-04/SCP-05)**: the Search Console panel of a verified website now shows how the site actually performs in Google — clicks, impressions, CTR and average position for a chosen range (24 hours / 7 days / 28 days / 3 months), each with its change against the equal-length period immediately before, plus the top 25 queries, pages and countries. Until now the panel could connect and verify a site and then had nothing to say about it: the plugin's only Search Console surface was add/verify/sitemaps, and seeing whether any of it produced traffic meant leaving WordPress for `search.google.com`. Three refinements over Google's own report, all of them cases where its UI leaves the reader to guess: the four figures carry a delta instead of making the reader eyeball a chart; average position is treated as **lower-is-better**, so a falling position reads as an improvement rather than borrowing the red arrow of falling clicks; and a range that comes back empty says why (Search Console needs 1–3 days to report new activity) instead of showing a bare zero. Reads go through two new REST routes under `contai/v1` (`search-console/performance`, `search-console/sitemaps`) restricted to `manage_options` and nonce-checked, which proxy the free, uncharged endpoints of the 1Platform API — unlike add/verify/sitemaps, nothing here costs credit. The date-range picker is the reason these are REST rather than the panel's usual `admin_init` form post: it has to refetch without reloading the page. Values arrive as `textContent`, never `innerHTML` — queries and page URLs are strings typed by third parties into Google and are not trusted input.
- **Submitted sitemaps now report what Google actually found in them (SCP-05)**: the sitemaps table gains "Indexed / read" and "Issues" columns. Before this, "Submitted" only ever meant *1Platform's request did not fail* — the URLs Google read, the URLs it indexed, and any warnings or errors it recorded were all available from the API and displayed nowhere. The columns are added by script on top of the table the panel already renders, so with no JavaScript, an unverified property, or an unreachable Search Console, the table is exactly what it was. A count Google did not report renders as `—`, never as `0`: "no errors" is a claim a site owner would act on.

### Security
- **Site Wizard: Blocksy and Kadence rendered zero breadcrumbs on generated legal pages, because their breadcrumb toggles are keyed by post type and the wizard only ever wrote the `post` key (#48)**: the breadcrumbs column of this issue's audit table read 2/9 (`oceanwp`, `newsmatic`) against a matrix measured by activating each theme directly, which never runs the wizard's own configuration step — so the measurement could not tell "the wizard doesn't set this" from "the harness never asked the wizard to". Re-measured by actually invoking `contai_apply_theme_defaults()` (the function `ContaiWebsiteGenerationService::generateCompleteWebsite()` calls on every real site) and then rendering a real `page`: **`astra` and `colormag` already worked** (`breadcrumb-position` and `colormag_breadcrumb_enable` were written correctly since 2026-07-18) — the "0" in the matrix was the harness never exercising the wizard, not a product defect. `kadence` and `blocksy`, though, are real: both key their breadcrumb toggle by *post type*, and the wizard only ever wrote the `post`/`single_blog_post` variant, never the `page` one the legal pages actually use. Kadence keys the sub-option lookup off `$post_type` (`inc/components/entry_title/component.php:60-63`), so `page_title_element_breadcrumb` is a separate, still-disabled-by-default key (`inc/components/options/component.php:2650-2653`) from the `post_title_element_breadcrumb` the wizard already set. Blocksy addresses pages under a separate hero-elements prefix, `single_page` (not `single_blog_post` — `inc/classes/screen-manager.php:159-165` maps it to post type `page`), with `single_page_hero_elements` never written; its hero is on by default there (only the `blog` prefix defaults to off — `inc/dynamic-styles/page-title/page-title.php:9-13`), so only the element list needed writing, with `custom_meta` defaulting to disabled for pages (`inc/components/hero/elements.php:17-53`, gated by `! $is_page`). Measured on a live `es_ES` install (WordPress 7.0.2, running the wizard's real configuration step, counting theme-specific breadcrumb markers on the DOM with `<style>`/`<script>` stripped, on a generated `page`): **`kadence` before — 0 markers (DOM 14 816 B); after — 2 (15 155 B).** **`blocksy` before — 0 markers (DOM 13 355 B); after — 1 (14 233 B).** `sydney` and `neve` were re-measured the same way and confirmed as genuinely out of scope, not missed: Sydney's only free breadcrumbs are WooCommerce-only (`single_breadcrumbs` inside `is_product()`, `inc/woocommerce.php`), with no general-page feature in the free theme; Neve's `is_breadcrumb_enabled()` returns `false` unless Yoast, RankMath, SEOPress or Breadcrumb NavXT is active (`inc/views/breadcrumbs.php:64-90`), none of which this plugin bundles or activates — both were 0 before and after, on purpose.
- **Site Wizard: three themes register no footer menu location at all, so the generated legal pages were reachable from nowhere (#48)**: the eleventh defect on this issue and the one the previous ten could not reach, because every one of them was a variation on *where to bind the menu* — the right location key, the right number of keys, the right builder slot. On `generatepress`, `sydney` and `colormag` there is no key to get right. Read in their own source: generatepress 3.6.1 registers only `primary` (`functions.php:56-60`), sydney 2.69 only `primary`/`mobile` (`functions.php:56-65`, plus `secondary` when the `hf-builder` module is active), colormag 4.2.1 only `primary`/`menu-secondary` (`inc/core/class-colormag-after-setup-theme.php:315-320`). Nothing to bind and nothing to place, so a site generated on any of the three shipped with its legal pages linked from no footer. Two things made that invisible from the plugin's side. The plugin registers `contai-footer-bottom` itself (`cookie-notice-helper.php:78`) and the legal menu is bound to it on **all nine** themes while nothing in the repo renders it, so "is the menu bound to a registered location?" is always true. And core re-binds on every theme switch: `wp_map_nav_menu_locations()` puts `secondary`, `menu-2`, `footer`, `subsidiary` and `bottom` in one educated-guess group (`wp-includes/nav-menu.php`, `$common_slug_groups`), so switching Astra → ColorMag maps Astra's `secondary_menu` onto ColorMag's `menu-secondary` — measured live: `has_nav_menu('menu-secondary')` true, legal links rendered **zero**, because that location is only ever emitted by `template-parts/header-builder-elements/secondary-menu.php`, a header builder element absent from the default layout. The remedy is `contai_render_footer_legal_fallback()` on `wp_footer` — the one hook every theme has to fire, verified in all nine (`generatepress` `footer.php:61`, `sydney` `:22`, `colormag` `:99`, `astra` `:33`, `neve` `:65`, `blocksy` `:28`, `kadence` `:38`, `oceanwp` `:81`, `newsmatic` `:55`), and core's own `do_action('wp_footer')`. It needs no third-party layout structure, which is the point: guessing one is not a no-op but a fatal (`array_combine()`, neve 4.2.9, HTTP 500 on every page). It fires only for themes NOT on the measured allow-list — an allow-list rather than the "is it bound?" question, for the two reasons above — and only on a menu that carries a page the legal generator produced (`_contai_legal_source = 'contai_api'`), so a menu that merely happens to be named "Footer" on somebody else's site is left alone. Both the stylesheet and the template are checked, or every child theme of a measured parent would get duplicated links. Measured on a live `es_ES` install (WordPress 7.0.2, the published 2.39.5 package, all nine themes, legal menu bound, counting hrefs on the DOM with `<style>`/`<script>` stripped, one HTTP request per theme, the persistent harness reset to a baseline measured in the same run): **before — `generatepress` 0 (DOM 17 194 B), `sydney` 0 (24 282 B), `colormag` 0 (13 380 B); after — 2 (17 676 B), 2 (24 860 B), 2 (13 862 B), all HTTP 200.** The other six came back **byte-identical**, which is the anti-duplication claim measured rather than asserted: `astra` 2/18 233 → 2/18 233, `oceanwp` 2/19 593 → 2/19 593, `newsmatic` 4/42 848 → 4/42 848, `neve` 4/14 458 → 4/14 458, `blocksy` 2/14 141 → 2/14 141, `kadence` 2/19 322 → 2/19 322. DOM size is carried through every row on purpose — it is the only column that separates "did not work" from "I broke it". **All nine mapped themes now render the generated legal links.** The wizard's diagnostic changed with it: it used to end "the legal links stay invisible until the footer menu element is added to it", which is now false in both directions — measured themes render the menu themselves and unmeasured ones get the fallback — and a warning that overstates the damage sends the site owner hunting for a defect that is not there.
- **Site Wizard: Blocksy's and Kadence's footer legal menus were bound to locations their builders never render (#48)**: the tenth defect on this issue, and the direct sequel to the ninth — the same mechanism, two more builder-driven themes. Both register a `footer` nav location, the wizard binds the legal menu to it correctly, and both render nothing, because on a builder theme binding the location is only half the job: the menu component also has to be **placed** in the theme's footer layout. Neither payload was guessed. Each was derived from the theme's own source and then measured on a live install, which is the standard v2.39.2/v2.39.3 set for this issue after a hand-built payload for Neve's header-footer-grid took a whole front end down with an uncaught `array_combine()` (HTTP 500 on every page). **Blocksy** stores its layout in the `footer_placements` theme mod (blocksy 2.1.50, `inc/components/builder/footer-logic.php:229-232`) as a plain array whose default gives `bottom-row` a single column holding only `copyright`; the item id is the one Blocksy derives from its own component directory — `$id = str_replace('_', '-', basename($single_item))` over `inc/panel-builder/footer/*` (`inc/components/customizer-builder.php:294`), so the `menu` directory is the id `menu` — and its view renders `wp_nav_menu()` with `theme_location` defaulting to `footer` (`inc/panel-builder/footer/menu/view.php:3-5,47-53`). **Kadence** stores its layout in the `footer_items` theme mod, read through `kadence()->option()` which resolves to `get_theme_mod()` under the unfiltered default option type (kadence 1.5.2, `inc/components/options/component.php:4806` and `:220-227`); the element id is literally the template Kadence resolves — `get_template_part( 'template-parts/footer/' . $item )` (`inc/components/custom_footer/component.php:79-86`) — so `footer-navigation`, which fires `do_action( 'kadence_footer_navigation' )` (`inc/template-hooks.php:269`) into `wp_nav_menu()` with `theme_location = FOOTER_NAV_MENU_SLUG = 'footer'` (`inc/components/nav_menus/component.php:35,295-307`). **The column index matters as much as the row, and it is the trap both placements turn on.** Blocksy's `render_row()` renders exactly `count($row['columns'])` columns (`builder-footer-renderer.php:70-74`) and its `bottom-row` default has one; Kadence's `footer-row.php` renders exactly `kadence()->option('footer_bottom_columns')` columns (`template-parts/footer/footer-row.php:15,31-45`) and that default is the string `'1'` (`inc/components/options/component.php:2283`). Anything written to a second column therefore sits outside the rendered range and is invisible — the same silent no-op that made an earlier Astra placement land in `below_2`. Both placements go into the first column, alongside the theme's own copyright item, which is preserved rather than replaced. Measured on a live `es_ES` install (WordPress 7.0.2) with the legal menu bound and counting on the DOM with `<style>`/`<script>` stripped: **Blocksy theme default → 0 links, DOM 13 541 B; `menu` in `bottom-row` column 0 → 2 links, DOM 14 141 B, HTTP 200**, inside `<nav id="footer-menu" aria-label="Footer">`. **Kadence theme default → 0 links, DOM 18 288 B; `footer-navigation` in `bottom_1` → 2 links, DOM 19 322 B, HTTP 200**, inside `.footer-navigation-wrap > <ul id="footer-menu">`. DOM size is carried through every measurement on purpose — on a builder theme a bad payload does not render nothing, it can take the site down, and only the size column separates "did not work" from "I broke it". Running each placement a second time leaves the stored layout byte-identical, and a layout that already mentions the component is left alone rather than relocated. The full nine-theme table was re-measured after the change, all HTTP 200: `astra`, `oceanwp`, `newsmatic`, `neve`, `blocksy` and `kadence` render legal links; `generatepress`, `sydney` and `colormag` still render **zero** and keep the durable diagnostic — those three register no footer nav location at all, so there is nothing bound and nothing to place, and the core-widget fallback previously measured for them was refuted (byte-identical DOM). They are reported, not guessed at.
- **Site Wizard: Neve's footer legal menu was bound to a location its builder never renders (#48)**: the ninth defect on this issue, and the direct sequel to the eighth. v2.39.2 placed the menu component in Astra's footer builder and deliberately left every other theme with a diagnostic, because a hand-built payload for Neve's header-footer-grid had taken the entire front end down with an uncaught `array_combine(): Argument #1 ($keys) and argument #2 ($values) must have the same number of elements` (neve 4.2.9, `header-footer-grid/Core/Builder/Abstract_Builder.php:898`, HTTP 500 on every page, DOM 12 KB → 792 B). Neve is now placed too — not by guessing the payload, but by deriving its shape from the theme's own default. Neve reads its footer layout as a **JSON string** out of the `hfg_footer_layout_v2` theme mod, falling back to `neve_hfg_footer_settings()['builder']` (`header-footer-grid/functions-template.php:271`), and that default has every slot of every row of both devices **empty** — which is why a correctly bound `footer` location renders nothing at all. The component id is Neve's own, `footer-menu` (`Core/Components/NavFooter.php:27`). It is placed in the `bottom` row — the footer bar that carries the copyright, the counterpart of the `below_1` zone used for Astra — on **both** `desktop` and `mobile`, because Neve emits a separate markup tree per device and a desktop-only placement would leave phones exactly as broken as the mobile half of this issue was in v2.39.1. Measured on a live `es_ES` install (WordPress 7.0.2, Neve 4.2.9) with the legal menu bound throughout and counting on the DOM with `<style>`/`<script>` stripped: **theme default → 0 links, DOM 12 133 B; `footer-menu` in `bottom.left` → 2 each, DOM 14 458 B, HTTP 200**; `main.left` and `top.left` also render, so `bottom` was chosen for position, not for reachability. DOM size is carried through every measurement on purpose — a malformed payload does not render nothing, it takes the site down, and only the size column separates the two. Verified end to end in the wizard's real context (`switch_theme()` and the footer step in one request, with `contai_nav_registry_is_stale()` genuinely true): 0 → 2 links, both devices written, no warning recorded, and running the step again leaves the slot byte-identical. The invariant Neve's component walk depends on — every slot entry carries an `id` key, the one whose violation produced that fatal — is pinned by `contai_neve_footer_slot_entries_are_well_formed()` and by a test that mutates the payload back into the shape that crashed. **The other themes are still reported, not guessed at.** Measured live across all nine mapped themes with the location bound: `astra`, `oceanwp` and `newsmatic` render; `blocksy`, `kadence`, `generatepress`, `sydney` and `colormag` render **zero**. A theme-agnostic remedy was tried first and rejected on evidence — placing a core `nav_menu` widget in each theme's first footer widget area, with the widget verified present in `sidebars_widgets` and `is_active_sidebar()` true at render time, left the DOM **byte-identical** on `neve`, `blocksy`, `kadence` and `colormag`, and only worked on `generatepress` (+1 link, DOM +1 005 B). So those five keep the durable diagnostic naming the bound location (`wp option get contai_site_generation_warnings`) until each one's layout is measured the way Astra's and Neve's were.
- **The App token can now be provided from outside the repository (#merchant-attribution-hardening / MAH-08)**: `ContaiConfig` resolved the per-environment App key exclusively from a value hardcoded in `includes/services/config/Config.php` — versioned in Git and shipped inside the `.zip` published to WordPress.org, so rotating it required cutting a release. The key is now resolved by precedence: an environment-specific source (`CONTAI_APP_KEY_PRODUCTION`, `CONTAI_APP_KEY_STAGING`, `CONTAI_APP_KEY_DEVELOPMENT`) wins over a generic one (`CONTAI_APP_KEY`), which wins over the bundled value — each source being a `wp-config.php` constant or an environment variable of the same name. A site that sets nothing keeps working exactly as before (the bundled value is the fallback), so a fresh WordPress.org install needs no configuration; the App token is a tenant identifier, not a per-user secret (that is `contai_api_key`, already encrypted), so this reduces exposure and enables rotation without a release rather than turning a public default into a strong secret. An empty external value is treated as unset, never used as the key.
- **Site Wizard: the mobile header still showed only the legal pages (#48)**: the first defect on this issue found by standing the wizard up on a live WordPress install rather than by reading code, and the first one the previous six rounds could not have seen — they all asked *which* nav location key the wizard writes, and the answer was right; none asked *how many* it has to write. Astra — this plugin's default theme (`get_option('contai_wordpress_theme', 'astra')`) — renders its off-canvas header from a **second** registered location, `mobile_menu` ("Off-Canvas Menu"), which the wizard never bound. WordPress leaves an unbound location to the theme, and Astra's `#ast-hf-mobile-menu` falls back to `wp_page_menu()`, which lists the published PAGES: the generated legal pages. So a generated site had a correct desktop header and, on the surface most visitors actually use, verbatim the symptom this issue was opened with. Blocksy reaches the same place through `menu_mobile` (`#offcanvas`). Measured on a live `es_ES` install (WordPress 7.0.2, plugin 2.39.0, the nine mapped themes installed from wordpress.org), running the wizard's nav path per theme and loading the front end **twice** — the remap only happens on the request after the theme switch, so one load cannot tell a fixed site from a broken one. On identical clean state, with only the primary location bound the home page served **3** `page_item page-item-N` entries including "Terminos y condiciones"; with the off-canvas location bound, **0**, and the real menu items went from 4 to 8. The same run confirmed all nine `CONTAI_THEME_NAV_LOCATION_MAP` entries against each theme's live registry — `astra`/`generatepress`/`neve`/`kadence`/`sydney`/`colormag` → `primary`, `blocksy` → `menu_1`, `oceanwp` → `main_menu`, `newsmatic` → `menu-2`, all correct — and reproduced, incidentally, the stale-registry condition the plugin is built around: read in the same request as `switch_theme()`, every theme's registry came back describing the *previous* one. `CONTAI_THEME_MOBILE_NAV_LOCATION_MAP` holds **two** entries, not nine: the other seven either register no off-canvas location or leave theirs empty without falling back to the page listing, and binding a location a theme deliberately leaves empty would change what that theme renders on evidence nobody collected. The map and its resolver live in `nav-location.php`, next to the predicate that validates them and inside the file `ContaiMainMenuManager` already requires, so the branch is reachable from a unit test instead of guarded by a `function_exists()` that would silently skip it — code that is present and never runs is this issue's own v2.38.7 root cause. A mapped location the active theme does not register is not written and records a warning (`wp option get contai_site_generation_warnings`); a theme with no entry stays silent, because that is the normal case.
- **Site Wizard: the footer legal menu was bound to a location the theme never renders (#48)**: the eighth defect on this issue and the one directly downstream of the seventh — the previous rounds established *which* nav location the wizard writes and *how many*; none asked whether binding one is enough. On Astra it is not. Astra's footer is a **builder**: its row template walks the saved layout and emits one `do_action()` per component slug it finds (astra 4.13.6, `template-parts/footer/builder/components.php:152-158`), and the nav menu is rendered only from inside that `case 'menu':` arm, by `Astra_Footer_Menu_Component::menu_markup()` (`inc/builder/type/footer/menu/class-astra-footer-menu-component.php:91-104`). Astra's default layout contains a single component, `copyright` (`inc/core/builder/class-astra-builder-options.php:404-425`), so the slug was absent, the arm never ran, and a correctly bound menu holding both legal pages rendered **nowhere** — `has_nav_menu( 'footer_menu' )` true, `wp_get_nav_menu_items()` returning both items, and zero links on the page. The wizard reported success either way. The wizard now also places the `menu` component. It goes in `below_1` specifically, not in the first empty zone: the row template breaks out of the column loop past the row's configured column count (`template-parts/footer/builder/footer-row.php:56-59`) and the below row defaults to **one** column (`hbb-footer-column` = `'1'`, `class-astra-builder-options.php:590`), so any later zone is outside the rendered range. Measured on a live `es_ES` install (WordPress 7.0.2, plugin 2.39.1, Astra 4.13.6) against identical state with `footer_menu` bound throughout, counting on the DOM with `<style>`/`<script>` stripped — the component's dynamic CSS names `section-footer-menu` 11 times whether or not it renders, so counting raw HTML reports a fix that is not there: **default layout → 0 links; `menu` in `below_2` → 0 links; `menu` in `below_1` → 1 each**, with `#astra-footer-menu` and real anchors to both pages. Running the step three times leaves `['copyright','menu']` unchanged, and a layout that already mentions the component anywhere is returned untouched — including in a zone that does not render, because silently relocating a component the site owner placed is the same unannounced act on someone else's data this issue is about. Unrelated Astra settings survive: the write goes through the existing read-merge-write into the single serialized `astra-settings` array. **Only Astra is placed, deliberately.** A wrong nav slug is a silent no-op; a wrong builder *layout* is not — a hand-built payload for Neve's header-footer-grid took the entire front end down with a fatal (`array_combine(): Argument #1 ($keys) and argument #2 ($values) must have the same number of elements`, neve 4.2.9 `header-footer-grid/Core/Builder/Abstract_Builder.php:898`, HTTP 500 on every page). So every other theme gets a durable diagnostic naming the bound location instead of a guess (`wp option get contai_site_generation_warnings`), which is the trace this issue has gone without eight times. Neve's own default footer builder is empty too (`header-footer-grid/functions-migration.php:114-141`), so its footer menu has the same problem — it is reported, not silently patched.
- **Site Wizard: the stock sample content was never removed on a non-English install (#48)**: `contai_delete_sample_content()` looked the sample post and page up by the hardcoded English slugs `hello-world` and `sample-page`. WordPress does not store them under those slugs. Core creates the post with `sanitize_title( _x( 'hello-world', 'Default post slug' ) )` (`wp-admin/includes/upgrade.php:249`) and the page with `__( 'sample-page' )` (`:354`), and looks the post back up through the same translated call (`:529`) — it never hardcodes the literal on the way back. On an `es_ES` install those slugs are `hola-mundo` and `pagina-ejemplo` (verified against the official es_ES core translation, `admin-es_ES.po`), so both lookups matched nothing and the cleanup was a silent no-op, while the step still reported success. This plugin's own default content language is Spanish (`contai_site_language`), so a Spanish-locale install is the expected case, not an edge case. It matters to navigation specifically: the wizard forces the front page to the blog index (`contai_apply_theme_defaults()`), where the surviving sample post renders among the generated content, and a surviving published "Sample Page" is listed by the `wp_page_menu()` fallback — the same listing that surfaces the generated legal pages as the main navigation, which is the symptom this issue opened with. The subtlety is that `_x()` alone does **not** fix it: those strings live in `admin-<locale>.mo`, and `load_default_textdomain()` only loads that file under `is_admin()` (`wp-includes/l10n.php`). The wizard runs from the job queue — the same context that already forces `contai_flush_rewrite_rules_hard()` to `require` `wp-admin/includes/misc.php` by hand — so `_x()` there returns the English literal and a fix built on it would be one more silent no-op. The slugs are now resolved by loading core's admin translations into a private text domain (leaving the request's own `default` domain untouched), with the English literal kept as a candidate for sites installed in English and later switched, and the sanitized form kept for locales whose translation is not already slug-safe. The stock items are now **retired, never destroyed**: this path matched nothing on non-English installs until now, so the change that finally makes it effective must not also be the change that destroys content on all of them. `wp_trash_post()` alone would not do — it **permanently deletes** when `EMPTY_TRASH_DAYS` is `0` (`wp-includes/post.php:4006-4009`), a documented `wp-config` setting — so where the trash is not a trash the item is demoted to a draft instead. Unpublished is all the wizard needs: it leaves the blog index and leaves `wp_page_menu()`, whose `get_pages()` default is `'post_status' => 'publish'` (`post.php:6428`). A slug match alone is also not acted on: `get_page_by_path()` searches the requested type **and** `attachment` and assigns the id before checking the type (`post.php:6215-6222`), so an unattached media item at that slug could come back, and an owner may legitimately hold a page there. The stock title must match too (core writes it from the same file, `upgrade.php:247` / `:352`), and every outcome — retired, skipped because the title did not match, or failed — now leaves a record.
- **Site Wizard: two remaining silent exits in the footer legal menu (#48)**: v2.38.13 instrumented this function's failure paths, but two were left uninstrumented while the caller still appended "Footer menu with legal pages created" to the completed steps. (1) When no published page carries the `_contai_legal_source` meta, the function returned before the location binding *and* before the durable warning, leaving an empty footer menu bound to nothing and no trace anywhere. (2) The return of `wp_update_nav_menu_item()` was discarded. Core inserts the item post and publishes it *before* attaching it to the menu term and returns the `WP_Error` from that attach (`wp-includes/nav-menu.php`), so a failure left a published `nav_menu_item` belonging to no menu: it renders nowhere and said nothing. Both paths now record to `contai_site_generation_warnings`, readable with `wp option get contai_site_generation_warnings`.
- **Site Wizard: WordPress handed the generated menu back to the previous theme on the next page load (#48)**: the residue that survived five rounds of map corrections, because it is not a wrong key — the wizard writes the right one and core overwrites it afterwards. `contai_install_theme()` calls `switch_theme()` (`site-generation.php:491`), which snapshots the OUTGOING theme's assignments into the `theme_switch_menu_locations` option (`wp-includes/theme.php:785-786`) and sets `theme_switched` (`:840`). The wizard then assigns its menus later in that same request. On the NEXT request `check_theme_switched()` fires `after_switch_theme` (`theme.php:3502`), where `_wp_menus_changed()` — hooked at the default priority in `default-filters.php:371` — reads that snapshot, feeds it to `wp_map_nav_menu_locations()`, and lets the OLD value win unconditionally for any location the old theme also had (`nav-menu.php:1249-1254`), or pops it in wholesale when both themes register exactly one location (`:1240-1244`). Six of the nine mapped themes use the slug `primary`, so the same-slug branch is the common path. The precondition — the outgoing theme had at least one assigned location — is not met on a stock block-theme install, but is met on any site that already ran a classic theme with a menu, and is **guaranteed on every wizard re-run**, because run 1 leaves exactly the assignments run 2's `switch_theme()` snapshots. The symptom is the one this issue opened with: generation reports success, the database is briefly correct, and the first front-end load silently swaps the header menu back — or leaves the location unbound, so the theme falls back to `wp_page_menu()` and renders the generated legal pages as the main navigation. Assignments now go through `contai_assign_nav_menu_location()`, which records the claim per stylesheet, and `contai_reassert_nav_menu_locations()` re-applies it on `after_switch_theme` at priority 11 — strictly after core's remapper, and on a request where the nav registry genuinely describes the active theme. Core's own snapshot is left alone (core deletes it itself at `nav-menu.php:1220`), so every other location core mapped stays exactly as core mapped it. A claim is skipped when it was recorded for another stylesheet, when the active theme does not register that location, when the menu no longer exists, or when core already left our assignment in place. Note `contai_nav_registry_is_stale()` already read `theme_switched` and traced `check_theme_switched()` to `theme.php:3510` — it was looking at the right core function and stopped one line short of the `do_action()` that causes this.
- **Site Wizard: the step named "Cookie banner configured" turned the cookie banner OFF (#48)**: `contai_generate_cookies_banner()` called `save_cookie_settings(array())`, and its comment claimed that method "uses defaults when fields are absent". That is true of the text field and false of the other two, which read their input as a submitted checkbox form where absence means unchecked. So the wizard wrote `contai_cookie_notice_enabled = '0'`, while the renderer treats an ABSENT option as enabled and returns early on anything else (`cookie-notice-helper.php:34-39`) — making that step the only thing on a fresh site that could disable the banner, reporting success either way. It also forced `contai_consent_mode` back to `opt_out` on every run, reverting an admin who had chosen `opt_in`. The wizard now calls `apply_cookie_banner_defaults()`, which enables the banner and preserves an existing consent mode; `save_cookie_settings()` stays form-only, so an admin can still switch the banner off.
- **Site Wizard: the About Me widget overwrote WordPress's own Search block on a fresh install (#48)**: `block` is not a wizard-private widget base — since WP 5.8 it is the container for every widget created in the block widget editor — and core seeds a stock install with `widget_block[2] = '<!-- wp:search /-->'` and `sidebars_widgets['sidebar-1'] = ['block-2','block-3','block-4']` (`wp-admin/includes/upgrade.php:422-448`). `contai_pick_widget_instance_id()` matched the base against the sidebar's id list and returned 2, so the About Me card was written straight over that Search block, with no re-run required. The premise that made re-use safe — "the list only ever names widgets we wrote" — was removed by v2.38.14 itself, which added `contai_merge_sidebar_widget_ids()` precisely to keep the owner's ids in that list; the merge then collapses the duplicate id, so the clobbered widget does not even appear twice, it silently changes identity in place. An id is now re-used only when the stored instance carries this plugin's fingerprint (`contai_widget_instance_is_ours()`); otherwise a free id is allocated. A spare widget is at worst a duplicate, whereas adopting someone else's destroys their content.
- **Site Wizard: an existing legal page was skipped, never linked, and then duplicated (#48)**: the footer menu selects candidates strictly by the `_contai_legal_source` meta and `post_status => 'publish'`, but `processPage()` walked away from any page it found at the target slug — warning "already exists. Not replaced." — without stamping that meta, so the page could never be linked. This is the common case, not an edge case: `get_page_by_path()` has no post_status filter, and a stock WordPress install ships a **draft** page whose slug is `privacy-policy` (`wp-admin/includes/upgrade.php:399,404`), so on an English stock install the very first legal page the wizard tried to create hit this path. `ensureRequiredLegalPages()` then looked the page up only by our own meta, missed it, and created a second one at `privacy-policy-2` while the original stayed behind. Existing pages are now adopted — meta stamped, content never touched — and published if they were not, with a durable record. Three related defects went with it: the trash-recovery lookup queried `['name' => $slug, 'post_status' => 'trash']` and could never match, because core renames a trashed post's slug to `<slug>__trashed` and stashes the original in `_wp_desired_post_slug` (`wp-includes/post.php:4810`, `:8390-8403`) while `WP_Query` matches `name` exactly; a page restored from the trash came back as a **draft** and was therefore excluded from the footer; and `ensureRequiredLegalPages()` had no failure branch at all, so a required legal page could fail to be created with nothing appended to errors, nothing logged, and the wizard still reporting success.
- **Site Wizard: failures that reported success (#48)**: `ContaiLegalPagesGenerator`'s `warnings` — "missing title or content", "already exists" — were read by nobody: not merged, not logged, not stored, on an issue whose entire history is invisible failures. They now go to the durable warning store. `WebsiteGenerationService`'s outer and footer-menu `catch (Exception)` let every PHP `Error` through, so a `TypeError` out of the legal-pages loop skipped the footer menu and the cookie banner and discarded `$results` entirely, steps and errors alike — the same fix was already applied to `ContaiSiteGenerationJob::runOptionalStep` and never propagated here. Both now catch `Throwable`. The footer-menu creation failure at `site-generation.php:670` and the skipped About Me widget still used `contai_log()`, which writes nothing without `WP_DEBUG`, while the caller appended "created"/"Widgets generated" regardless; both now record durably (`wp option get contai_site_generation_warnings`).
- **Site Wizard: the permalink flush regenerated rules from the OLD structure (#48)**: `contai_setup_site_config()` wrote `permalink_structure` with `update_option()`, but `$wp_rewrite` caches that value in a property read once in `WP_Rewrite::init()` at request start, and `update_option()` does not resync it — core has no `update_option_permalink_structure` hook, and every core writer goes through `set_permalink_structure()`, which pairs the option write with `$this->init()`. So the hard flush immediately after regenerated and persisted rules built from the previous structure, and a populated stale ruleset does not self-heal (only an empty one does, `class-wp-rewrite.php:1493-1497`). It happened to be masked by the unrelated flush `check_theme_switched()` runs after `switch_theme()`; the fix no longer depends on that accident.
- **Site Wizard: the widget step wiped the sidebar it was setting up, and resolved its target out of the previous theme (#48)**: two defects of the family fixed in v2.38.13, one mechanism over. (1) `contai_add_sidebar_widgets()` assigned `array()` to the target sidebar before writing its four widgets. On a fresh generation that is a no-op, but the wizard is re-runnable and the sidebar is a normal user-editable widget area, so every widget the site owner had placed there was dropped from the assignment list. v2.38.13 stopped the wizard destroying widget *settings* (the `widget_*` options are read-merged), but the list itself was still rebuilt from scratch, so those widgets simply stopped rendering. The wizard's widgets now merge in at the top via `contai_merge_sidebar_widget_ids()` and everything else is preserved in its original order; re-runs stay idempotent because `contai_pick_widget_instance_id()` hands back the ids the previous run wrote, so they collapse instead of piling up. (2) `contai_get_primary_sidebar_id()` fell back to reading `$wp_registered_sidebars` for any theme absent from `CONTAI_THEME_SIDEBAR_MAP`. That global is populated only by a theme registering its widget areas on `widgets_init`, and the wizard calls `contai_install_theme()` (which ends in `switch_theme()`) and `contai_handle_generate_widget_submit()` in the same request — `ContaiWebsiteGenerationService::generateCompleteWebsite():22` and `:40` — so mid-wizard it still describes the theme just switched away from. An API-supplied theme slug therefore resolved to a widget area of the *outgoing* theme, and the widgets landed in an id nothing renders: no error, no log. The registry is now consulted only when `contai_nav_registry_is_stale()` says it can be trusted; otherwise the WordPress-conventional `sidebar-1` remains the last-resort guess but records a durable warning (`wp option get contai_site_generation_warnings`) instead of failing invisibly.
- **Site Wizard: all nine `CONTAI_THEME_SIDEBAR_MAP` ids verified against the themes, not just three (#48)**: the map carried the same unaudited provenance as the nav maps that turned out to be 9 of 27 wrong, and only `neve`, `kadence` and `colormag` had ever been checked. Each of the nine was re-read out of that theme's own `register_sidebar()` call — including the three that build the id list dynamically in a loop (`generatepress` `inc/general.php:153`, `kadence` `inc/components/layout/component.php:79`, `neve` `inc/core/front_end.php:529`), where a plain grep for the id proves only that the string appears somewhere. All nine were correct; they are now pinned by test so they stay that way.
- **Site Wizard: the nav-menu registry is stale for the rest of the request that switches theme, and the guard added to prevent silent no-ops trusted it anyway — causing one (#48)**: `ContaiWebsiteGenerationService::generateCompleteWebsite()` calls `contai_install_theme()` — which ends in `switch_theme()` — and then, further down the same method, `contai_create_footer_menu_with_legal_pages()`. Read out of WordPress core rather than assumed: `get_registered_nav_menus()` simply returns the `$_wp_registered_nav_menus` global (`wp-includes/nav-menu.php:149-152`), which is only ever populated by a theme calling `register_nav_menus()` from `after_setup_theme`; and `switch_theme()` (`wp-includes/theme.php:757+`) updates options and resets the template globals but cannot load the incoming theme's `functions.php` in the same request, so it never repopulates it. Mid-wizard the registry therefore describes the theme that was just switched **away from**. That is strictly worse than the empty registry the static maps were built for, because a populated registry looks authoritative: `contai_nav_location_is_usable()` rejected the incoming theme's **correct** mapped location for not appearing in the outgoing theme's registry, and `contai_match_footer_nav_location()` then picked a location out of the outgoing theme — an entry the active theme does not register, which WordPress silently drops. The guard introduced to stop silent no-ops produced one, on the wizard's primary path, for every site whose previous theme registered any nav menus at all. Core marks the condition for us: `switch_theme()` sets the `theme_switched` option to the outgoing stylesheet (`theme.php:840`), and nothing clears it until the next request, where `check_theme_switched()` runs on `init` priority 99 (`default-filters.php:367`) and sets it back to `false` (`theme.php:3510`). A new `contai_nav_registry_is_stale()` reads exactly that, and both resolvers now treat a stale registry as "cannot tell" — the map is trusted (it is hand-verified against each theme's own `register_nav_menus()` call, which is precisely the evidence a stale registry cannot supply) and the pattern fallback declines to match rather than binding to the wrong theme. Where no map entry exists either, the outcome is now recorded instead of silently dropped.
- **Site Wizard: a call guarded by `function_exists()` to a function that has never existed (#48)**: `contai_apply_theme_defaults()`'s `newsmatic` branch opened with `if ( function_exists( 'contai_set_newsmatic_reading_defaults' ) ) { contai_set_newsmatic_reading_defaults(); }`. `git log --all -S "function contai_set_newsmatic_reading_defaults"` returns no commits: the call arrived in the initial commit and the definition never accompanied it, so the guard was always false and the branch never ran — while reading, to anyone auditing this file, as deliberate coverage of Newsmatic's reading settings. Removed, with a regression guard asserting that every `contai_*` function this file gates behind `function_exists()` is defined somewhere under `includes/`, so the next dead call cannot look like the one just removed.
- **Site Wizard: an API-supplied theme the plugin does not know was configured in silence (#48)**: `contai_wordpress_theme` is written from the API site-config payload and only ever passed through `sanitize_text_field()`, which validates its characters, not its membership in the theme maps. An unmapped slug fell off the end of `contai_apply_theme_defaults()`'s `switch` (which had no `default` case) **and** produced `null` from `contai_get_primary_nav_location()` — leaving the theme to fall back to `wp_page_menu()`, i.e. a menu listing the generated legal pages, which is the symptom this issue was originally reported with. Neither outcome is repaired by guessing a location: the hand-verified maps exist because a plausible-looking slug is exactly the silent no-op this issue is about. It is now reported, naming the offending slug and listing the slugs that are mapped.
- **Site Wizard: sidebar widget creation destroyed pre-existing widget settings (#48)**: WordPress stores every instance of a widget type in one option keyed by instance id — `widget_search` => `[ 1 => …, 2 => …, '_multiwidget' => 1 ]` — shared by every sidebar on the site. `contai_add_sidebar_widgets()` built a fresh single-instance array with a hardcoded id of `1` and `update_option()`'d it over the top of each of `widget_block`, `widget_search`, `widget_recent-comments` and `widget_recent-posts`. Every other instance was destroyed: other sidebars kept referencing `search-2`, `recent-posts-3` and so on with no settings behind them, and instance `1` had whatever it held overwritten. The four options are now read and merged rather than rebuilt, and the instance id comes from a pure, unit-tested `contai_pick_widget_instance_id()` that re-uses the id this plugin wrote on a previous run (recovered from the wizard's own sidebar assignment list, read before it is cleared, so re-execution stays idempotent) and otherwise allocates the lowest genuinely free id.
- **Site Wizard: the nav-menu diagnostics now land where they can be read (#48)**: the durable warning store introduced for failing optional steps is extracted to a shared `contai_record_site_warning()` and used by the nav-menu resolvers, which previously wrote a bare `error_log()` — unreadable without shell access to the PHP error log. An unbindable footer location, an unbound primary menu and an unmapped theme are all now readable off a generated site with `wp option get contai_site_generation_warnings`. This is the meta-defect behind this issue's four-month life: every root cause so far had to be found by reading code, because a misconfiguration the wizard applied left no trace anywhere. Covered by 32 regression tests (844 total, up from 812) and 14 mutations, each confirmed applied by byte-`diff` against a pristine backup and each killed — the five that restore the original defects were run first. Two mutants survived the first pass and are the reason two further tests exist: one showed the unmapped-theme path had no test at all, and one showed that a source guard asserting the footer diagnostic is *present* cannot tell whether it is *reachable* — which is the exact defect shape this issue's previous root cause had, so that path now has behavioural cover driving `contai_create_footer_menu_with_legal_pages()` end to end.
- **Site Wizard: the permalink structure was changed but rewrite rules were never flushed, and the flag that was meant to trigger the flush has no reader (#48)**: `contai_setup_site_config()` wrote `permalink_structure = '/%postname%/'` straight into the options table and then set `contai_flush_rewrite = true`. That flag's only other occurrence in the repository is `uninstall.php`'s delete list — nothing has ever read it — and `flush_rewrite_rules()`, `$wp_rewrite` and `set_permalink_structure()` appeared **nowhere** in the plugin. The function's own docblock has claimed "Rewrite rules flush" as a documented behaviour since it was written. What that actually costs was read out of WordPress core rather than assumed: `WP_Rewrite::wp_rewrite_rules()` (`wp-includes/class-wp-rewrite.php:1493-1500`) does self-heal the `rewrite_rules` option, but **only when it is empty**, so a ruleset left over from the site's previous permalink structure survives untouched; and in neither case is `.htaccess` rewritten, because `save_mod_rewrite_rules()` is reached only through the `$hard` branch of `WP_Rewrite::flush_rules()` (`class-wp-rewrite.php:1899-1903`). On Apache, without the WordPress block in `.htaccess`, every pretty permalink 404s — the generated posts and the category archives the main menu links to — which is the reported "the generated site's navigation does not work", arrived at in total silence. The wizard now performs a real hard flush through a new `contai_flush_rewrite_rules_hard()` helper, which first loads `wp-admin/includes/misc.php`: `save_mod_rewrite_rules()` lives there, `flush_rules()` guards its call with `function_exists()`, and the wizard runs its steps through wp-cron where wp-admin is not loaded — so a bare `flush_rewrite_rules( true )` would have silently degraded to a soft flush and been one more no-op. The flag is now set to `false` once the flush has happened, so it describes reality instead of a permanent todo.
- **Site Wizard: the plugin's own dead nav location could capture the footer legal menu (#48)**: `contai_match_footer_nav_location()` is the fallback that picks a footer location when the static map has no usable entry, and the previous release made it load-bearing by deliberately removing GeneratePress, Sydney and ColorMag from that map — none of them registers a footer location in its free build. Meanwhile the plugin registers `contai-footer-bottom` itself, on `init` (`includes/admin/content-generator/helpers/cookie-notice-helper.php`). That slug is the **only** occurrence in the repository: nothing assigns a menu to it and no template renders it. It contains `footer` — the matcher's strongest pattern — and matches none of the exclusions, so it was selectable, and it wins precisely when the active theme registers nothing containing `footer`: exactly those three fallback-only themes. The legal menu was therefore written to a location nothing renders, which is the same silent no-op this issue has been about throughout. The matcher now skips locations the plugin owns, prefix-anchored so a theme location that merely contains the string stays eligible.
- **Site Wizard: a failing "optional" step left no trace anywhere, and a PHP `Error` in one killed the whole run (#48)**: `generateComments`, `setupSearchConsole`, `setupAdsManager` and `setupNavigation` each caught `Exception` and handed the message to `contai_log()`, which writes only when `WP_DEBUG` is true (`includes/helpers/crypto.php`). Production installs run with `WP_DEBUG` off, so the failure went nowhere at all: `handle()` still appended the step to `completed_steps`, still returned `"Site generation completed successfully"`, and still set `contai_site_generation_completed`. A site could finish the wizard reporting success while having no primary menu, no categories in the menu and no comments — which is why this issue has been reopened repeatedly with no diagnostic to work from, and why every root cause so far had to be found by reading code rather than by reading a log. `catch ( Exception )` was also the wrong net: a PHP `Error` is not an `Exception`, so a `TypeError` from a theme or API returning an unexpected shape escaped the guard and was rethrown by `handle()`, aborting an otherwise complete generation — the opposite of what "optional" is meant to buy. All four steps now run through a shared `runOptionalStep()` that catches `Throwable` and records the failure durably: an unconditional `error_log()` (the same choice already made for the footer-location diagnostic) plus a bounded FIFO in the `contai_site_generation_warnings` option, readable with `wp option get contai_site_generation_warnings`. Covered by 13 regression tests and 10 mutations, each confirmed applied by byte-diff against a pristine backup and each killed — including the three that restore the original defects.
- **Site Wizard: the first category was excluded from the main menu on every generated site (#48)**: `SiteGenerationJob::setupNavigation()` built its category list with `get_categories( array( 'exclude' => array( get_option( 'default_category' ) ) ) )`. The intent was sound — an empty "Uncategorized" bucket has no business in a site's navigation — but the wizard itself invalidates the assumption behind it. `ContaiCategoryService::replaceUncategorizedWithFirstCategory()` repurposes the default term **in place**: it calls `wp_update_term()` on that same `term_id` to rename it into the first category returned by the API (`CategoryService.php:91-108`), and nothing anywhere repoints the `default_category` option — the only two references to it in the plugin are `get_option()` reads (`SiteGenerationJob.php:275,438`). So by the time `setupNavigation()` runs as the wizard's final step, the id held in `default_category` is no longer a placeholder: it is a real, post-bearing category (posts reach it through `PostGenerationOrchestrator::assignCategoryIfExists()` → `findOrCreateCategoryId()`, which resolves by slug then name and so matches the renamed term). Excluding it dropped that category from the nav menu of every generated site, silently — an exclusion produces no error and no log, which is why this survived four prior passes over this issue. The blanket exclusion is replaced by a pure, unit-tested predicate, `contai_category_is_unused_default()`, that preserves the original intent while dropping the false assumption: the default category is skipped only when it is demonstrably still an unused placeholder. Two independent signals prove it was repurposed — (1) a marker recorded by `CategoryService` at the moment it renames the term, which is deterministic and locale-proof (a Spanish install names the placeholder "Sin categoría", so a name-based test would be unreliable), and (2) a non-zero post count, which covers sites generated before the marker existed and whose option is therefore absent. The other `default_category` exclusion, in `cleanPreviousDataIfReExecution()`, is deliberately left alone: there it is protective, keeping the default term out of a deletion loop. Covered by 12 regression tests — the two behavioural ones drive `setupNavigation()` end to end through the real `ContaiMainMenuManager` and assert on the menu items that come out — and by 5 mutations, each confirmed applied by byte-diff against a pristine backup and each killed. The mutation that restores the original exclusion initially **survived**, because the test's `get_categories` mock ignored its `exclude` argument and made the mutant inert; the mock now honours `exclude` the way WordPress does, and the mutant dies. **Still open on this issue:** render confirmation on a live install. The exact check is to run the wizard, then `wp term list category --fields=term_id,name,count`, `wp option get default_category` and `wp option get contai_repurposed_default_category` — the first category must appear in `wp menu item list "Main Navigation"` — blocked only by the demo fleet, whose domains are suspended.
- **Site Wizard: nine of the twenty-seven theme→location map entries pointed at slugs their theme never registers (#48)**: The previous entry corrected the theme-mod *keys*; this one corrects the maps one layer up, which had the identical failure mode and were never audited. WordPress silently drops a `nav_menu_locations` entry for a location the active theme did not register, and `dynamic_sidebar()` does the same for an unknown widget-area ID — no error, no log, no effect. Each of the nine supported themes was downloaded from wordpress.org and its `register_nav_menus()` / `register_sidebar()` call read directly. **Primary navigation:** `blocksy` was mapped to `header-menu-1`, which Blocksy 2.1.49 does not register at all — it declares `footer`/`menu_1`/`menu_2`/`menu_mobile` (`inc/init.php:409-412`). So the wizard assigned no primary menu on any Blocksy site, and the theme fell back to `wp_page_menu()`, which lists the published PAGES — i.e. the generated legal pages. That is verbatim the symptom this issue was reopened with, reproduced by a second, previously unexamined path. `newsmatic` was mapped to `menu-1`, which is registered but is the theme's thin *top bar* (`inc/hooks/header-hooks.php:347`); its main header nav reads `menu-2` (`header-hooks.php:186`), which is also what every one of Newsmatic's own demo imports assigns. **Footer navigation:** `kadence` was mapped to `footer_navigation`, a string that appears nowhere in Kadence 1.5.1 — the constant is `FOOTER_NAV_MENU_SLUG = 'footer'` (`inc/components/nav_menus/component.php:35,86`); `newsmatic` to `footer-menu` rather than `menu-3`, whose renderer is guarded by `has_nav_menu( 'menu-3' )` (`inc/hooks/footer-hooks.php:68-71`), so no footer navigation rendered at all. Three themes register **no footer nav location whatsoever** in their free build — GeneratePress 3.6.1 registers only `primary` (`functions.php:56-60`), Sydney 2.69 only `primary`/`mobile` (`functions.php:56-65`), ColorMag 4.2.1 only `primary`/`menu-secondary` (`inc/core/class-colormag-after-setup-theme.php:315-320`) — and all three carried an invented entry (`secondary`, `footer`, `footer-menu`). They are now deliberately absent from the map, the same call made for GeneratePress/Sydney breadcrumbs above: guessing a plausible slug there is what produces a silent no-op in the first place, and with no entry the pattern fallback runs and, failing that, the diagnostic log names the locations the theme really has. **Sidebars:** `neve`, `kadence` and `colormag` were all mapped to IDs with zero occurrences in their theme — the real ones are `blog-sidebar` (`sidebar.php:8,14`), `sidebar-primary` (`inc/components/layout/component.php:78`) and `colormag_right_sidebar` (`inc/widgets/class-colormag-widgets.php:27`), so widgets registered by `contai_add_sidebar_widgets()` went to a widget area that does not exist. **Fallback ranking corrected as well**, which now matters more because three themes depend on it exclusively: the pattern walk iterated the registry once and took the first location matching *any* pattern, so registration order decided the winner. Kadence registers `primary, secondary, mobile, footer` in that order and `secondary` is a weak footer pattern, so the legal-pages menu was assigned to the theme's secondary *header* nav while a genuine `footer` location sat two entries later. The walk is now strength-major (`footer` → `bottom` → `secondary`) and extracted into a pure, unit-tested `contai_match_footer_nav_location()`. Covered by 22 regression tests and 11 mutations, each confirmed applied by byte-diff against a pristine backup and each killed. **Still open on this issue:** render confirmation on a live install. That is not a hedge — the exact check is to run the wizard against each theme and assert the DOM, e.g. `curl -s <site>/ | grep -c 'kadence-breadcrumbs'` and `wp theme mod get nav_menu_locations`, per theme; it needs a live WordPress the demo fleet cannot currently supply (its domains are suspended).
- **Site Wizard: the remaining eight themes wrote breadcrumb/sidebar settings under key names their themes never read (#48)**: Follow-up to the Astra fix below, which left the other eight mapped themes explicitly unverified. Each theme was downloaded from wordpress.org and its source read directly; **twelve of the keys `contai_apply_theme_defaults()` wrote have zero occurrences anywhere in the theme they target** — `newsmatic_breadcrumb_option` (the only matches are the customizer *section* id `newsmatic_breadcrumb_options_section`; the setting is `site_breadcrumb_option`), `ocean_blog_layout` (→ `ocean_blog_archives_layout`), `colormag_breadcrumb_display` (→ `colormag_breadcrumb_enable`, which defaults to `0` = OFF, so breadcrumbs had never once turned on for ColorMag), `neve_breadcrumbs`, `single_has_sidebar`, `breadcrumb_visibility`, `archive_layout` (→ `post_archive_layout`; the bare key is never read, every occurrence is part of a longer key), `breadcrumb_enable`, `sidebar_position` (Sydney builds its mod names at runtime as `sidebar_single_{post_type}_position`) and `enable_breadcrumbs`. Like the Astra writes, all of them were silent no-ops: no error, no log, no effect. Three further defects were distinct in kind rather than simply misnamed. **GeneratePress reads no theme mods at all** — every setting resolves through `generate_get_option()` against the `generate_settings` option (3.6.1 `inc/theme-functions.php:20-33`) — and `content_layout_setting` was doubly wrong besides, being a container-style setting that only accepts `separate-containers`/`one-container`, never a sidebar one; writes now go through a new `contai_generatepress_apply_settings()` helper that read-merges the real `layout_setting`/`blog_layout_setting`/`single_layout_setting` keys (read-merge is mandatory: `generate_get_option()` only backfills *missing* keys from defaults, so a dropped value is unrecoverable). **ColorMag's `colormag_site_layout` was actively hazardous**, not merely inert: it is a pre-3.0 *container-width* key surviving only inside a migration teardown (`inc/migration/class-colormag-migration.php:719-729`), where the written `'right-sidebar'` makes the guard truthy while matching neither branch, leaving `$new_container_layout` undefined and corrupting `colormag_container_layout` if that migration runs; ColorMag's value vocabulary also uses underscores (`right_sidebar`), so even the format was wrong. And **`neve_default_sidebar_layout` is a sentinel in Neve's new-user detection** (`inc/core/migration_flags.php:99-100`): writing it made Neve classify a brand-new site as a pre-v4 upgrade and silently swap in legacy defaults for blog cards, typography and element ordering — while having no layout effect of its own, since it is only consulted when advanced layout options are off and they default to on. It is no longer written. Blocksy and Kadence store breadcrumbs inside structured values rather than as booleans, so both now write the real shapes (Blocksy's ordered `{prefix}_hero_elements` list via a new `contai_hero_elements_enable()` helper that preserves stored order and unknown elements; Kadence's `{type}_title_element_breadcrumb` array sub-option), and Blocksy's `blog_has_sidebar` is a `yes`/`no` switch whose position lives in a separate mod. Two genuine gaps were closed as well: `neve_other_pages_sidebar_layout` (static pages defaulted to full-width and were never set) and Sydney's per-context sidebar keys. Two themes get **no** breadcrumbs write, deliberately: GeneratePress 3.6.1 has no breadcrumbs feature at all, and Sydney free 2.69's is a PRO module — writing a plausible-looking key for either would recreate exactly the silent no-op this fixes. Covered by 14 mutation-verified regression guards; a live install is still required to confirm rendering.
- **Site Wizard: Astra settings were written to theme mods the theme never reads — breadcrumbs and sidebar layouts silently never applied (#48)**: The `astra` branch of `contai_apply_theme_defaults()` configured the theme with `set_theme_mod()`, which stores values in the `theme_mods_astra` option. Astra reads none of its settings from theme mods: every one goes through `astra_get_option()`, which resolves against the `astra-settings` option (Astra 4.13.6 — `inc/core/common-functions.php:558` → `Astra_Theme_Options::get_options()` → `inc/core/class-astra-theme-options.php:933` `get_option( ASTRA_THEME_SETTINGS )`, and `functions.php:19` defines that constant as `astra-settings`). The theme's only `get_theme_mod()` calls anywhere are for WordPress core's `custom_logo`. So all five writes were silent no-ops — no error, no log, no effect — which is why breadcrumbs never appeared and the three sidebar-layout settings never took. The key names were wrong as well: Astra reads `breadcrumb-position`, not `ast-breadcrumbs-position`, so fixing only the storage API would still have failed. `breadcrumb-position` doubles as the on/off control (it defaults to `none`); `astra_entry_top` is a valid choice in both of Astra's position sets and renders breadcrumbs before the title. Writes now go through a new `contai_astra_apply_settings()` helper that read-merges into `astra-settings` — merging matters because Astra keeps every customizer value in one serialized array, so a blind overwrite would destroy unrelated settings. The helper deliberately talks to the option directly rather than calling `astra_update_option()`: the wizard reaches this code via `contai_install_theme()` → `switch_theme()`, which only flips the active-theme option and does not load the newly activated theme's `functions.php` in the same request, so none of Astra's helpers or constants exist at that point. The breadcrumb separator is no longer set at all — Astra already defaults it to `\00bb`, a CSS escape for `»` injected into a `content:` rule, so the previous raw `»` would have put a literal glyph where an escape sequence is expected. **This supersedes the "breadcrumb activation is theme-storage-specific and requires per-theme validation on a live install" note on the earlier #48 entry below:** that note identified the storage split correctly but filed it as un-actionable, when it is demonstrable and fixable from the repo alone. A live install is still needed to confirm rendering, and the breadcrumb key maps for the other eight themes remain unverified — they may or may not use theme mods correctly, and are out of scope here. **Since addressed — see the entry above: twelve of those keys turned out to match nothing in their theme.**
- **Site Wizard: Neve-themed sites had no sidebar (and no "About Me" widget) on the home/category archive (#46)**: `contai_apply_theme_defaults()` set `neve_default_sidebar_layout` and `neve_single_post_sidebar_layout` for the `neve` theme, but never `neve_blog_archive_sidebar_layout`. Neve's "Advanced Options" (enabled by default) route the blog/category archive layout through that dedicated mod, which defaults to `full-width` independently of the sitewide default — so the archive listing silently dropped its sidebar (and the widgets `contai_add_sidebar_widgets()` had already assigned to it) even though single posts rendered the sidebar correctly. Confirmed live on the two Neve sites named in the issue (`ahorraneta.com`, `emprendax.com`): both showed a full-width home/category grid with no "Sobre mí" widget, while their single-post pages (and the reference/GeneratePress sites) rendered the sidebar. The wizard now sets `neve_blog_archive_sidebar_layout` to `right` alongside the existing mods. The other reported symptoms on this issue (English category names, unset tagline defaulting to "My Blog") were already fixed by prior work (#15, #37) and are confirmed resolved live on all originally-reported sites.
- **Site Wizard: main menu no longer degrades to a legal-page list (#48)**: `SiteGenerationJob::setupNavigation` previously early-returned whenever the site had no non-default categories yet, so no "Main Navigation" menu was created and nothing was assigned to the theme's primary nav location. Themes then fell back to `wp_page_menu()`, which lists published PAGES — the generated legal pages — producing the reported "main menu shows only legal pages, no categories" symptom (worst on sites with few/no categories). The wizard now always builds and assigns the primary menu (Home item + any categories present), claiming the primary location and suppressing the page fallback. `ContaiWordPressPostCreator::create` also sets `comment_status => 'open'` explicitly on every generated post instead of relying only on the global `default_comment_status` option (which some themes/import paths override), so comments are engagement-ready deterministically. Note: footer legal-menu display and breadcrumb activation are theme-storage-specific (e.g. Astra stores breadcrumb settings in the `astra-settings` option, not theme mods; several themes render footers as widget/block areas rather than nav-menu locations) and still require per-theme validation on a live install — tracked as remaining scope on #48.
- **Site Wizard: nav menu locations were assigned without checking the theme registers them (#48)**: Both nav-location call sites resolved a location from a hand-maintained theme map and wrote it straight to `nav_menu_locations`, then returned. WordPress silently ignores `nav_menu_locations` entries for locations the active theme does not register, so a wrong or stale map entry failed silently — and because both call sites returned early, their pattern-matching fallback and their "no footer location found" diagnostic became unreachable for all nine mapped themes. This is a control-flow defect independent of the per-theme storage question noted above: the fallback that was written to handle exactly this case could never run. A shared predicate (`contai_nav_location_is_usable()`) now gates both short-circuits, rejecting a mapped location only when a POPULATED registry proves it absent — an empty registry is the cron/async case the static maps exist for and keeps trusting the map, so behaviour is unchanged wherever the map is already correct. Additionally, `ContaiMainMenuManager::getOrCreateMenu` re-asserts the primary-location binding on every run instead of only on first creation: the wizard calls `switch_theme()` during generation and theme mods (which hold `nav_menu_locations`) are stored per stylesheet, so on a re-execution the menu survived while its binding did not, leaving the theme to fall back to `wp_page_menu()` — the same legal-pages symptom that reopened this issue. Assigning is idempotent. Also removes an unused `$footer_locations` variable that read as the candidate list but was dead.
- **Site Wizard: partial-completion guard for post batches (#109, #110)**: `PostGenerationSetupService::enqueuePostGeneration` now persists BOTH the requested count and the actually enqueued count. `getBatchStatus()` exposes a new `requested` field plus `is_short` / `shortfall` so the wizard can detect the keyword-pool-exhausted case where `enqueuePostGeneration(100)` only managed to queue 12 jobs before `getNextPendingKeyword()` returned null. `SiteGenerationJob::waitForPosts` now fails loudly with "Only N of M requested posts were generated…" instead of silently marking the run "done" with a short load. Progress messages also count against the requested target so the operator sees `12/100` instead of `12/12` while waiting. Legacy batches that started before this change behave as before.
- **Site Wizard: PRG redirect + per-user notice transient (#54)**: Submitting "Launch Site Generation" now uses a Post-Redirect-Get pattern on every code path (nonce failure, validation error, uncaught exception, success). The notice + previously-submitted form values are stashed in a per-user transient (`contai_site_gen_notice_<user_id>`) and consumed on the next request, so a browser refresh no longer re-submits the form and the user no longer sees an empty form after a silent server-side rejection. On expired-nonce paths the wizard re-renders with all previously-typed values preserved alongside an explicit "session expired" banner.
- **Legal Pages: persistent warning resolved (#129)**: The "All fields are required..." copy on the Legal Pages panel no longer renders as a static warning notice. It is now an informational helper that does not look like a validation error. A real error banner only appears after the user submits with empty required fields (named in the message), and a green "Ready to generate" indicator appears in the Generate Pages section once all four legal information fields are saved. The Generate button is disabled until the required information is on file.

### Changed
- **Recovery thresholds tightened (queue Phase 4)**: `ContaiJobRecoveryService` now defaults to `ContaiResetToPendingStrategy(5)` (was `30`) and `ContaiMarkAsFailedStrategy(30)` (was `240`). The zombie-job blocking window shrinks from 4 h to 30 min on sites with healthy ticks. Both thresholds remain operator-configurable through the new `contai_recovery_reset_threshold_minutes` and `contai_recovery_fail_threshold_minutes` filters. Justification: with 5 PROCESSING slots and polling cycles of ≤ 50 s, a legitimate job should never exceed 60 s in PROCESSING without re-queueing — 5 min is a 5× safety margin.

### Added
- **Integration test suite scaffold**: New `tests/integration/` directory + `phpunit.xml.dist` testsuite + `composer test:integration` script + opt-in `tests/integration/bootstrap.php` for a real WordPress + MySQL bootstrap via `wp-phpunit/wp-phpunit` (added to `require-dev`). Detailed env-var requirements documented in `tests/integration/README.md`.
- **`JobLifecycleTest`** (12 cases): happy path, polling re-queue (continue/retry semantics), stuck-recovery at 6 min, idempotent no-op at 60 s, max-attempts kill, three-attempt reset → fail escalation, lock contention between two concurrent processors, no-handler failure, insufficient-credits exception tagging, cleanup persistence per recovered job, slot saturation early-return.
- **`QueueWithoutTrafficTest`**: regression for the WP-Cron-without-traffic bug; verifies the cron callback can be invoked directly to drain pending jobs and is exposed as a global symbol so the future Phase 1 REST endpoint can surface it.
- **`JobRecoveryServiceTest`** (4 cases): default thresholds, filter overrides, explicit strategy injection, no-op when no job is stuck.
- **Recovery edge-case unit tests**: insufficient-credits skip, credits-already-released-permits-retry, empty/invalid/future `processed_at` handling for both strategies. Aggregate coverage of `includes/services/jobs/recovery/*` + `JobProcessor` now sits at 97% lines.

### CI
- **SonarCloud integration**: Added SonarCloud static analysis to QA and PROD pipelines with `pcov` coverage on PHP 8.3, a separate `sonarcloud` job in QA, and `continue-on-error: true` to keep scans informational. Config in `sonar-project.properties` (PHP 8.3, `includes/` sources, `tests/` exclusions).
- QA + PROD workflows now run `phpunit --testsuite=integration` after the unit suite.
- QA PHP matrix expanded from `["8.1", "8.3"]` to `["8.1", "8.2", "8.3"]`.
- **Job-processor cron migrated to Action Scheduler (defense in depth)**: `contai_register_job_processor_cron()` now dual-registers the `contai_process_job_queue` action — Action Scheduler is the primary runner (does not depend on inbound HTTP traffic), WP-Cron stays as the fallback for sites without Action Scheduler or with sparse traffic patterns. The matching `contai_unregister_job_processor_cron()` and `uninstall.php` clean both runners so deactivation/uninstall leaves no orphaned schedules. Plugin installs that did not previously have Action Scheduler available continue to work via WP-Cron unchanged.

### Added
- **Bundled Action Scheduler 3.7+ via composer** (`woocommerce/action-scheduler`): vendored runtime dependency that ships in the WordPress.org dist build. The Tools > Scheduled Actions admin page now lists `contai_process_job_queue` as a recurring action so operators can inspect the queue's primary runner without leaving WP admin.
- **`JobProcessorCronTest`**: Unit coverage for the dual registration path — asserts both Action Scheduler and WP-Cron are scheduled when AS is available, that only WP-Cron runs when AS is absent, and that uninstall clears both runners.
### Added
- **Queue diagnostics + manual recovery (#39, Phase 1)**: Restores observability and operator control over the job queue on sites without HTTP traffic (where WP-Cron silently never fires).
  - New `ContaiQueueHealthService::getSnapshot()` exposes `wp_cron_disabled`, `cron_event_scheduled`, `next_run_at`, `next_run_overdue_seconds`, `pending`, `processing`, `longest_processing_age_seconds`, and `last_tick_at`.
  - New REST endpoint `POST /wp-json/contai/v1/queue/run` (capability `manage_options`, transient rate-limited 1 req / 10 s per user) triggers an immediate job-processor tick and returns `{ before, after }` snapshots. Companion `GET /wp-json/contai/v1/queue/snapshot` for polling without side effects.
  - Sticky health banner + "Ejecutar ahora" button on the Jobs admin page.
  - Global admin notice on plugin pages when `next_run_overdue_seconds > 300` with a CTA back to the Jobs page.
  - `ContaiJobProcessor::processQueue()` emits structured `[queue]` log lines (`tick start`, `slots`, `claimed`, `tick end`) and updates `contai_last_tick_at` on every tick — even when the lock is busy or no jobs are claimed.
- **`X-Site-URL` header on every outbound API request** (prereq for Phase 2 — external heartbeat). `ContaiOnePlatformClient` now advertises `home_url()` alongside the existing `X-Plugin-Version` so the API can match heartbeats to a Website document.

### Tests
- `QueueHealthServiceTest` (3 cases) — locks in snapshot shape, overdue detection, and behavior when the cron event is missing.
- `JobProcessorTest::test_processQueue_updatesLastTickOption()` + `test_processQueue_logsHappyPath()` — verify `contai_last_tick_at` is always written and the `[queue]` log lines are emitted under WP_DEBUG.
- `OnePlatformClientHeadersTest::test_sendsXSiteUrlHeaderOnAllRequests()` — asserts the new header rides on GET, POST, PUT, PATCH, DELETE without regressing `X-Plugin-Version`.

## [3.2.0] - 2026-08-11

### Added
- E1 — inventory publish, order polling, actions (WPG-02/03/04/05/06/08/10) (#186)

## [3.1.0] - 2026-08-08

### Added
- a site the platform built can set itself up (#185)

## [3.0.3] - 2026-08-04

### Changed
- quitar el code review con Anthropic y la llamada a Anthropic del bump (#184)

## [3.0.2] - 2026-08-03

### Changed
- the squash subject is user copy, and which text wins depends on the commit count (#183)

## [3.0.1] - 2026-08-03

### Fixed
- the breaking-change marker now comes only from the conventional signal, so a pull request that merely mentions the phrase no longer publishes a false breaking note (#182)

## [3.0.0] - 2026-08-03

### Fixed
- every release writes its changelog entry, and the notes stop travelling inside the package (#181)

## [2.36.0] - 2026-05-19

### Added
- **Hold/Capture billing integration (#117)**: Opted the plugin into the new Authorize+Capture billing path. `OnePlatformClient` now sends `X-Plugin-Version: 2.36.0` on every outbound request; when the API recognizes the version it returns an `X-Hold-Id` response header which is persisted on the local job row. This lets each post-generation job carry the lifecycle of its credit hold (Reserved -> Charged | Refunded) instead of charging up-front and losing the balance on failure.
- **New migration `ContaiAddHoldFieldsToJobsTable` (v7)**: Idempotently adds `hold_id VARCHAR(64) NULL` (indexed) and `credits_released TINYINT(1) NOT NULL DEFAULT 0` to `wp_contai_jobs` so the new credit lifecycle can be tracked locally.
- **`ContaiOnePlatformResponse::getHeaders()` / `getHeader()`**: Response wrapper now exposes the raw HTTP response headers (case-insensitive lookup) so callers can read provider-issued headers such as `X-Hold-Id` without re-issuing the request.
- **`ContaiJobRepository::setHoldId()` / `setCreditsReleased()`**: Targeted updates for the new columns; called from the content-generation pipeline when the API confirms a hold was created and again when polling reports the hold was released.
- **`ContaiCreditGuard::isCreditsAlreadyReleased()`**: New helper that recognizes the released-hold terminal state so recovery and queue display logic can treat it as a non-blocking, retry-safe condition.
- **Post Generator queue "Credit status" column**: Displays Reserved / Charged / Refunded badges per row so operators can audit the credit lifecycle of every active job at a glance.

### Changed
- **`ContaiContentGenerationPollingJob::handleFailed()`**: When the API reports the job as failed it now reads the `credits_released` flag, persists it on the local job row, and surfaces the message "Generation failed; credits have been refunded" instead of the previous generic error when credits were reintegrated.
- **`ContaiResetToPendingStrategy`**: Jobs whose credits were already released by the API are now permitted to be re-queued; the existing 402 / insufficient-credits filter remains unchanged.
- **Plugin version drift reconciled**: The header `Version:` and the `CONTAI_VERSION` constant now both report `2.36.0` (previously `2.35.3` and `2.35.1` respectively).

## [2.35.1] - 2026-04-30

### Changed
- **Site Wizard `posts_per_page` raised from 10 to 15** (#112): `contai_apply_theme_defaults()` now sets `posts_per_page = 15` for every supported theme so generated sites surface more entries per blog/archive page out of the box. Existing sites are unaffected — only applies on new wizard runs.

### Added
- **`SiteGenerationDefaultsTest`**: Pins the `posts_per_page = 15` default so a future regression to the WordPress default of 10 is caught at test time.

## [2.34.2] - 2026-04-21

### Fixed
- **Missing CSS on Tools panels after UI redesign**: `Internal Links`, `Publisuites`, `Search Console`, and `AdSense Account` tabs rendered with unstyled markup after the UI v3 rollout because their per-screen CSS files had been removed in favor of the shared component library, but the Apps page (`admin-apps.php`) was still the only entry point that loaded them. The apps enqueue helper now re-registers these stylesheets on the Apps screen so every tab picks up its panel-specific styles in addition to the unified foundation (#111).

### Added
- **Admin Apps enqueue regression tests**: New `AdminAppsEnqueueTest` pins which stylesheets must load on the `toplevel_page_1platform-content-ai-apps` screen so the next UI migration cannot silently drop them again.

## [2.34.1] - 2026-04-21

### Fixed
- **Stale component CSS and README assets after UI redesign rollout** (#108): The 2.34.0 release landed with an incomplete copy of `contai-components.css` and an out-of-date WordPress.org `README.md` asset — republished as a hotfix on the same day so upgraders pick up the full component stylesheet.

## [2.34.0] - 2026-04-21

### Changed
- **Full admin UI redesign** (#106): 12 screens migrated to the new design system — Jobs, Settings, Post Generator, Site Wizard, Billing Overview, Billing History, Keyword Extractor, Keywords List, License, Logs, Post Maintenance, Legal Pages. All panels now render with `.contai-app` + `.contai-page` wrappers using shared `contai-panel`, `contai-field`, `contai-btn`, `contai-table`, `contai-notice`, `contai-badge`, `contai-modal`, and `contai-stat-grid` components.
- **Unified component foundation always-on**: `contai-tokens.css` + `contai-components.css` + `contai-ui.js` now enqueue globally on every 1Platform Content AI admin screen (priority 999 so tokens win the `:root` cascade). No feature flag remains.

### Added
- **27 scoped components** in `contai-components.css`: buttons, panels, tables, notices, tabs, badges, modals, progress bars, stat grids, steppers, form grids, spinners, sidebar, page header, empty state, and more — all scoped under `.contai-app` to avoid leaking into other WP admin screens.
- **UI helpers in `contai-ui.js`** (vanilla, no jQuery): Toast, Modal, and Table helpers used across migrated panels.
- **Billing modal redesign**: Top-up modal rebuilt on `contai-modal-backdrop` + `contai-modal-head/body/foot` with focus-visible outlines and escape-key close.
- **Site Wizard stepper**: 3-step `contai-stepper` (Identity / Legal / Content) replaces the previous form with per-step panels, `contai-form-grid`, and inline loading states via `.is-loading`.

### Removed
- **Legacy per-screen CSS** (~17K lines): `admin-settings.css`, `admin-content-generator.css`, `admin-ai-site-generator.css`, `admin-init-configuration.css`, `post-generator.css`, `keyword-extractor.css`, `keywords-list.css`, `legal-pages.css`, `post-maintenance.css`, `generate-comments.css`, `api-logs.css`, `logs-panel.css`, `license.css`, billing `base.css`/`overview.css`/`billing-history.css`, legacy Jobs CSS, and the v3 beta toggle CSS.
- **Beta feature flag infrastructure**: `contai_ui_v3_enabled()`, `contai_ui_v3` user meta/site option, the Settings beta toggle panel, `ContaiJobMonitorPanel.v3.php` + `.legacy.php` split, `tai-job-monitor-refresh.js`, and the `includes/helpers/ui-flag.php` helper — all removed now that the redesign is the single rendering path.

## [2.33.0] - 2026-04-20

### Changed
- **Jobs screen migrated to UI v3** (#105): Split `admin-job-monitor.php` into a router + legacy/v3 panel variants. The v3 path renders with page header, stat cards, underline tabs, `contai-table-wrap` + toolbar, empty state, status/priority badges, and a cron status panel. Legacy markup preserved verbatim behind the `contai_ui_v3` flag; POST handlers for recovery and clear-completed work on both paths with the same nonces.

### Fixed
- **Double render risk on v3 router**: Moved panel instantiation out of the `require_once`-able files so loading them is a pure class definition — router instantiates and calls `render()` explicitly.
- **Asset base resolution**: Use real `admin-job-monitor.php` path for `plugin_dir_url()` instead of a fabricated `/admin.php`.
- **Defensive capability check on v3 asset enqueue**: `contai_enqueue_job_monitor_v3_assets()` now verifies `current_user_can('manage_options')`.

### Added
- **`ContaiJobMonitorPanelTest` smoke test**: Asserts `.contai-app` wrapper is present when the v3 flag is on and absent when off, using WP_Mock user stubs.

## [2.32.0] - 2026-04-20

### Added
- **Design token + component CSS foundation behind feature flag** (#104):
  - `contai-tokens.css` — colors, type, spacing, radii, shadows (atomic variables on `:root`)
  - `contai-components.css` — buttons, panels, tables, notices, tabs, badges, modals, form fields
  - `contai-ui.js` — Toast, Modal, Table helpers (no jQuery)
- **`contai_ui_v3_enabled()` flag resolver**: User meta > site option fallback, so individual admins can opt into the new UI while site-wide rollout stays gated.
- **`contai_enqueue_ui_v3()` helper**: Centralized enqueue used by screens that opt in during migration.
- **Settings beta toggle**: "Try the new UI (beta)" checkbox persisted to the user's `contai_ui_v3` meta.

## [2.31.4] - 2026-04-16

### Fixed
- **Content generation rejected with 422 Unprocessable Content**: The plugin sent `image_provider: "pixabay"` or `"pexels"` on every `POST /posts/content/`, but the API schema now only accepts the client-facing aliases `"default"` and `"alternative"` (changed on the API side on 2026-03-28). Every content generation request was failing at Pydantic validation before reaching the endpoint. `ContentGeneratorService::buildRequestData()` now maps internal identifiers to the API aliases (`pixabay → default`, `pexels → alternative`) at the boundary, leaving the plugin's internal vocabulary (settings option, `_image_provider` post meta, job payloads) unchanged.
- **Site Wizard showed the bare string "Request failed" on upstream errors**: When the API responded with a non-2xx status but the body was not JSON (e.g., an HTML 502/504 page from an upstream gateway), `OnePlatformClient::createErrorResponse()` fell through every diagnostic field and returned the literal `"Request failed"` — hiding the HTTP status from users and logs. The fallback now includes the status code (`"Request failed (HTTP 502)"`), so timeouts, gateway errors, and provider outages are distinguishable without code changes (#100)

### Added
- **OnePlatformClient error fallback tests**: 4 regression tests pinning the createErrorResponse fallback chain — status-aware fallback, zero-status edge case, API `msg` precedence, wp_error precedence
- **ContentGeneratorService image_provider mapping tests**: 4 regression tests covering `pixabay → default`, `pexels → alternative`, already-aliased passthrough, and unknown-value passthrough

## [2.31.1] - 2026-04-16

### Fixed
- **Site Wizard AdSense Publisher ID validation blocks save**: The `ADSENSE PUBLISHER ID` field on the AI Site Generator form was marked `required` in HTML, so browsers showed "Completa este campo" / "Please fill out this field" and blocked submit even for users without an AdSense account. The backend already treated the value as optional (empty values are ignored via `! empty()` + `^pub-\d+$` regex), so the HTML `required` constraint was inconsistent. Removed `required`, replaced the red asterisk with an "(optional)" hint, added a `pattern="pub-\d{10,20}"` attribute so format is still enforced *when provided*, and clarified the help text to say users can leave the field empty if they do not have an AdSense account yet (#101)

## [2.30.3] - 2026-04-13

### Fixed
- **GA4 not tracking visits**: Consent Mode v2 defaulted to `denied` for both `analytics_storage` and `ad_storage`, blocking all pageview tracking even before users interacted with the cookie banner. Changed to opt-out model — consent defaults to `granted` and is revoked only when users explicitly reject cookies
- **Cookie banner not updating GA4 consent**: Accept/Refuse/Close buttons only set a cookie but never called `gtag('consent', 'update', ...)`, so GA4 consent state was never synchronized with user choice during the session
- **Consent race condition for returning rejectors**: The deny script ran after `gtag('config')` had already fired a pageview. Moved consent resolution server-side into the initial `gtag('consent', 'default', ...)` block so GA4 loads with the correct state from the start
- **`ad_storage` never revoked on reject**: Only `analytics_storage` was toggled on refuse/close — `ad_storage` remained `granted`. Both storage types now update together via a shared `updateConsent()` helper
- **Cookie missing `SameSite` attribute**: Added explicit `SameSite=Lax` to the consent cookie for consistent cross-browser behavior
- **Close button treated as rejection**: Closing the banner without choosing set the cookie to `false` (reject). Now sets `dismissed` — banner re-appears on next visit so users can make an explicit choice

### Added
- **Admin-configurable consent mode**: New "Consent Mode" dropdown in Cookie Notice Settings allows admins to choose between Opt-out (default, tracks by default) and Opt-in/GDPR (requires explicit consent before tracking)

## [2.30.1] - 2026-04-13

### Fixed
- **Post Generation jobs stuck in Processing forever**: Jobs that threw PHP `Error` types (TypeError, ValueError) escaped the `catch (Exception)` block, leaving them permanently stuck in PROCESSING status. Changed to `catch (\Throwable)` to handle all error types. Additionally, the recovery system created an infinite retry loop — `ResetToPendingStrategy` always fired before `MarkAsFailedStrategy` without tracking attempts. Recovery now increments attempts and respects `max_attempts`, allowing jobs to properly escalate to FAILED after 3 retries. Enabled `set_time_limit(300)` to prevent PHP from hanging indefinitely during job execution (#86)

### Added
- **Job processor and recovery strategy tests**: 16 new regression tests covering Throwable catch behavior, recovery attempt tracking, and the full escalation chain from reset-to-pending through mark-as-failed

## [2.29.0] - 2026-04-13

### Added
- **Auto-connect link building on license activation**: When a user activates a license on a site that already has link building connected in the API, the plugin now automatically detects and restores that connection. Handles three scenarios: already verified (instant restore), registered but unverified (creates verification file and verifies), and not registered (full activation flow). Graceful degradation ensures license activation never fails due to link building issues (#93)

## [2.28.4] - 2026-04-13

### Fixed
- **Cookie banner missing text**: Frontend `render_cookie_notice()` called `get_option('contai_cookie_notice_text')` without a default fallback, so the banner showed buttons but no text when the option was never explicitly saved. Added `ContaiLegalPagesHelper::get_cookie_text()` as default, matching the admin panel behavior (#85)

## [2.28.2] - 2026-04-08

### Fixed
- **Marketplace status stuck on Pending**: API returns `marketplace_status` as a dict `{websiteId: status}` but plugin saved it as-is; now correctly extracts the status string for the current website
- **View on marketplace URL**: Changed from incorrect `/publishers/sells/view/` to `/publishers/websites/view-order/` with `view_order_id` (falls back to `publisuites_order_id` if unavailable)
- **Type safety**: Added `(string)` cast on `view_order_id` before URL construction for defensive hygiene

## [2.27.1] - 2026-04-08

### Fixed
- **WP 6.9 sanitize_callback crash**: Wrapped `floatval` in closure for onboarding REST route — WordPress 6.9 passes 3 arguments to `sanitize_callback` but `floatval()` only accepts 1
- **Agent sync cron crash**: Added `is_wp_error()` guard in `ContaiAgentSyncService::pollAndProcessActions()` before accessing API response as array
- **App-only auth for onboarding**: Added `getAppOnlyAuthHeaders()` and `setAppOnlyAuth()` to API client so onboarding requests use only the app token (user doesn't exist yet)
- **Onboarding endpoint path**: Corrected API endpoint from `/onboarding/register` to `/onboarding/` matching the FastAPI route
- **Payment link display**: Replaced `window.open()` popup (blocked by browsers) with inline clickable payment link
- **Session recovery with payment URL**: Transient now stores both `session_id` and `payment_url` for recovery after page reload, with backward compatibility for legacy string format

### Changed
- **Removed custom amount input**: Simplified onboarding to preset $5, $10, $25 buttons only
- **Cancel polling button**: Added "Cancel and start over" button to polling state for better UX

## [2.26.0] - 2026-04-07

### Added
- **Site generation re-execution**: Detect re-execution via `contai_site_generation_completed` option flag, clean previous AI-generated categories and orphaned batch options before re-extracting keywords
- **Legal page resilience**: Restore trashed legal pages automatically, ensure all 5 required pages (privacy, cookies, legal, about, contact) exist with fallback content if the API omits them
- **Menu management**: New `MainMenuManager` service to clean orphaned page and category menu items during re-execution
- **Image deduplication**: Exclude already-used featured image URLs from content generation requests to avoid repeated images across posts
- **Site generator form refactor**: Inline notice pattern replaces URL-based error messages, form values preserved on error via transient, explicit action attribute and nonce field

### Changed
- **QueueManager**: Skip keywords that already have generated posts to avoid duplicates on re-execution, mark them as `done`
- **Cookie notice**: Resolve privacy policy link dynamically from `_contai_legal_key` meta instead of hardcoded slug
- **Footer menu assignment**: Pattern-match footer location across themes instead of checking a fixed list of location slugs

## [2.24.0] - 2026-04-07

### Added
- **Self-service onboarding**: New "Create Your Account" section on the license page — users enter email, select initial balance ($5/$10/$25/custom), and pay via integrated payment. API key is auto-activated after payment confirmation
- **Payment polling**: JavaScript polls registration status every 5s with 5-minute timeout. Session recovery via WP transient if tab is closed mid-payment
- **REST endpoints**: `POST /contai/v1/onboarding/register` and `GET /contai/v1/onboarding/status/{session_id}` — both require `manage_options` capability with full input validation (email, amount, currency, UUID session_id)
- **OnboardingService**: Thin service proxying registration and status calls to the 1Platform API with app-token-only authentication
- **CreateAccountSection component**: Reusable UI with amount selector buttons, email input, polling spinner, success/error states, and toggle between "Create Account" and "Enter Existing Key"
- **Onboarding CSS**: Full styling for the create account card, amount buttons, status indicators, and responsive layout

### Changed
- **License panel**: Replaced `ContaiBetaVipNotice` with `ContaiCreateAccountSection` for unlicensed users, providing a direct onboarding path instead of a passive notice

### Security
- **REST response sanitization**: Whitelisted API response fields with `sanitize_text_field()` and `esc_url_raw()` instead of passing raw API data through
- **Error message escaping**: Applied `wp_kses_post()` on error-path messages for consistency with success paths
- **URL scheme validation**: Added `https://` prefix check before `window.open()` for payment URLs
- **Dead code removal**: Removed unused `BetaVipNotice` require and ~140 lines of orphaned CSS

## [2.23.1] - 2026-04-07

### Changed
- **Dead code cleanup**: Removed unused `renderEmptyState()` method from OrdersSection — each tab already renders its own empty state inline

## [2.22.0] - 2026-04-07

### Added
- **Publisuites order management**: Tab-based UI for managing sponsored post orders — "Action Required" (accept/reject), "In Progress" (monitoring), "History" (completed/cancelled)
- **Expandable order details**: Click the eye icon to view briefing, suggested title, required links, and minimum word count inline without leaving the page
- **Sync integration**: "Sync Now" button fetches latest orders from the API. Last sync timestamp shown in the header
- **Order actions**: Accept, reject, send URL, and reopen orders directly from the plugin — each action updates the order status in real-time
- **Connection settings collapsed**: Integration details (Marketplace ID, Site URL, Disconnect) moved to a collapsible section, keeping focus on actionable orders

### Changed
- **Service layer extended**: 7 new API methods (getOrders, viewOrder, triggerSync, acceptOrder, rejectOrder, reopenOrder, sendUrl)
- **Form handler extended**: 5 new handlers for sync and order actions with nonce verification and capability checks

## [2.21.8] - 2026-04-07

### Fixed
- **Post Maintenance actions not working** (#72): Both "Randomize Dates" and "Update Thumbnails" actions in Content > Post Maintenance appeared to do nothing — no feedback, no changes applied. Root cause: `process_actions()` was called inside `render()` after HTML output, unlike all other working panels (Comments, Legal) which process form submissions in the constructor. Refactored to match the established pattern: form processing in `__construct()`, state stored in instance variables, WordPress admin notices rendered before forms
- **Wrong timezone on randomized dates**: `gmdate()` was producing UTC dates for `post_date` (which should be local time). Switched to `wp_date()` for correct WordPress-aware local dates
- **Stale post cache after date randomization**: Direct `$wpdb->update()` calls were not invalidating WordPress object cache, so the Posts list could show stale dates. Added `clean_post_cache()` after each update
- **SSRF risk in thumbnail extraction**: URLs extracted from post content were passed directly to `media_sideload_image()` without validation. Added `esc_url_raw()` + `wp_http_validate_url()` to reject non-HTTP URLs

### Added
- **14 regression tests**: Comprehensive test coverage for both maintenance actions — success, empty posts, empty content, no images, sideload failures, invalid URLs, capability checks, and notice rendering order

## [2.21.6] - 2026-04-07

### Fixed
- **Site Wizard stuck at 58% on waitForPosts** (#69): `getBatchStatus()` only counted `done` post generation jobs — any job that failed (API timeout, credit issue, etc.) was permanently marked `failed` but never counted as "finished", so the batch never completed and `waitForPosts` looped indefinitely until the 2-hour timeout. Now counts both `done` and `failed` jobs as finished, allowing the wizard to advance with partial success

### Added
- **4 regression tests**: Comprehensive test coverage for batch status with failed jobs, all-failed batches, and partial failure scenarios

## [2.21.4] - 2026-04-07

### Fixed
- **TOC theme not applied on frontend** (#71): Saved theme selection (e.g., "Black") was not reflected on the frontend because page caches served stale HTML with the old theme CSS class. Added automatic cache purging for LiteSpeed, WP Rocket, WP Super Cache, W3 Total Cache, Cachify, WP Fastest Cache, and Autoptimize when TOC settings are saved or reset
- **Misleading "Failed to save" error**: `update_option()` returns false when settings haven't changed, causing a false error message. The `update()` method now returns true when the config is already current
- **Broken CSS cache busting**: `getAssetVersion()` calculated the wrong file path (double `includes/` directory), causing the CSS version to always be `1.0.0` instead of the file's modification timestamp

### Added
- **19 unit tests**: Comprehensive test coverage for `TocSettingsPanel` (6 tests), `TocWordPressIntegration` (10 tests), and `TocConfiguration` update scenarios (3 tests)

## [2.21.2] - 2026-04-06

### Fixed
- **Plugin updates not applying until reinstall** (#68): WordPress `register_activation_hook` only fires on first install, not on updates. Added a `plugins_loaded` upgrade routine that detects version changes and runs pending database migrations, re-registers cron events, invalidates OPcache, and flushes stale transients
- **Stale browser cache after update**: Replaced hardcoded asset version strings with dynamic `CONTAI_VERSION` constant for all enqueued CSS/JS files

### Added
- **`CONTAI_VERSION` constant**: Single source of truth for the plugin version, used for asset cache busting and upgrade detection
- **`contai_maybe_upgrade()` routine**: Hooked to `plugins_loaded` at priority 5, compares stored version against current and executes upgrade tasks on mismatch
- **Uninstall cleanup**: Added `contai_plugin_version`, `contai_db_version`, and `contai_migration_error` to option cleanup list
- **11 unit tests**: Comprehensive test coverage for the upgrade routine and activation function

## [2.20.0] - 2026-04-06

### Added
- **Sponsored post orders management**: New orders table in the Publisuites panel showing order ID, type, sale date, deadline, earnings, and status with color-coded badges
- **Order actions**: Accept, reject, reopen orders, and submit delivery URLs directly from the WordPress admin panel
- **Orders sync**: Manual sync button fetches latest orders from the marketplace API with stale-data warnings
- **Paginated order list**: Server-side pagination for large order lists
- **New `OrdersSection.php`**: Dedicated UI component for the orders table with full i18n support
- **6 new service methods**: `getOrders()`, `viewOrder()`, `triggerSync()`, `acceptOrder()`, `rejectOrder()`, `reopenOrder()`, `sendUrl()` in `PublisuitesService`
- **5 new form handlers**: Sync, accept, reject, reopen, and send URL actions with nonce verification and input sanitization

### Removed
- **Publisuites one-click setup plan doc**: `docs/PLAN_PUBLISUITES_ONE_CLICK_SETUP.md` — implemented and no longer needed

## [2.18.0] - 2026-04-01

### Added
- **SEO alt text on images** (#49): All images uploaded via the content pipeline now receive descriptive alt text. Uses per-image AI-generated alt text from the API when available, falls back to the keyword. Sets `_wp_attachment_image_alt` post meta and fixes empty/missing `alt` attributes in HTML content
- **SEO meta description output** (#49): New `ContaiSeoHeadService` outputs `<meta name="description">` tag on singular posts via `wp_head` hook. Uses AI-generated meta description from the API when available, falls back to auto-generated 155-char excerpt from content
- **SEO title tag override** (#49): Hooks `document_title_parts` to use the API-generated `metatitle` (stored in `_contai_metatitle`) for the document `<title>` tag on singular posts
- **Auto-generated post excerpts**: `WordPressPostCreator` now sets `post_excerpt` on all generated posts for meta description and WordPress excerpt support
- **14 new tests**: ImageUploader (2), ContentImageProcessor (4), WordPressPostCreator (2), SeoHeadService (6)

## [2.17.3] - 2026-04-01

### Fixed
- **Featured image dedup fallback guarantees duplication** (#47): When all candidate images from the API were already used as featured images, `selectUniqueImageUrl()` fell back to `$images[0]['url']` — always the same first image. In batch generation with similar keywords, this caused every post beyond the initial set to share the same cover image. Now returns `null` (no featured image) instead of duplicating
- **Featured image dedup race window**: `_contai_featured_image_source` meta was saved after the (potentially slow) image upload, leaving a window where concurrent jobs could select the same URL. Meta is now claimed before upload and cleaned up on failure

### Added
- **Upload failure cleanup test**: New regression test verifying that the meta claim is removed when image upload fails

## [2.17.1] - 2026-04-01

### Fixed
- **Site Wizard re-execution invisible failures** (#55): Re-running the Site Wizard after a failed generation showed the form with no error feedback — the user had no way to know the previous run failed or why. Root cause: `findActiveSiteGenerationJob()` only returned PENDING/PROCESSING jobs, so FAILED jobs were invisible
- **Missing website record blocks API operations** (#55): The `activateLicense` step did not call `ensureWebsiteExists()`, causing downstream API operations (tagline generation, theme tracking, site config sync) to silently fail when no website record existed
- **Stale profile cache prevents widget regeneration** (#55): `contai_fetch_generated_profile_from_api()` cached profiles for 6 hours via transient. Re-execution within that window reused stale/empty data instead of fetching a fresh profile for the "About Me" widget

### Added
- **Failed job error notice**: New `contai_render_last_job_notice()` function shows a detailed error box (failed step, error message, completed step count) above the re-run form when the last site generation failed
- **`findLastSiteGenerationJob()` repository method**: Returns the most recent site generation job regardless of status, enabling visibility into failed/completed jobs
- **8 regression tests**: `SiteGeneratorReExecutionTest` validates failed job visibility, `ensureWebsiteExists()` integration, and profile cache clearing

## [2.16.0] - 2026-04-01

### Added
- **Featured image deduplication**: Post generation now avoids reusing the same featured image across posts. The orchestrator queries `_contai_featured_image_source` post meta to find which candidate URLs are already in use and selects the first unused one, falling back to the first image only when all candidates are exhausted
- **Optimized dedup query**: Uses a scoped `IN` clause limited to candidate URLs instead of fetching all used URLs site-wide, keeping the query performant regardless of site size
- **Unit tests**: 4 new tests covering featured image selection (skip used, fallback, fresh site, empty images)

## [2.15.5] - 2026-04-01

### Fixed
- **Site Wizard silent refresh on submit** (#54): "Launch Site Generation" refreshed the page without executing any action or showing feedback. Root cause: `check_admin_referer()` called `wp_die()` on expired nonces (swallowed silently on production), and error messages via URL parameters were lost when `wp_safe_redirect()` failed due to headers already sent
- **Nonce expiration UX**: Replaced `check_admin_referer()` (which `wp_die()`s) with `wp_verify_nonce()` that redirects with a user-friendly "session expired" transient notice
- **Form action ambiguity**: Added explicit `action` attribute to the Site Wizard form to prevent browser URL resolution issues with HTTPS/redirect mismatches

### Changed
- **Error messaging**: Migrated all Site Wizard handler messages from URL query parameters to WordPress transients (`contai_site_gen_notice`) for reliable delivery across redirects
- **Error resilience**: Wrapped form processing in try/catch with `contai_log()` to surface unexpected errors instead of failing silently

## [2.15.3] - 2026-04-01

### Fixed
- **API error messages lost**: `OnePlatformClient::createErrorResponse()` only checked `$json['msg']` for error messages, but FastAPI dependency/validation errors return `{"detail": "..."}` — all such errors silently became generic "Request failed". Added `$json['detail']` fallback (#53)
- **Analytics OAuth silent network error**: JavaScript `.catch()` block in the Google Analytics panel silently reset the button on network errors without showing any message to the user (#53)

## [2.15.1] - 2026-04-01

### Fixed
- **Site Wizard navigation**: Integrated `MainMenuManager` (previously dead code) into the site generation flow as a new `setupNavigation` step — creates "Main Navigation" menu with Home + all generated categories assigned to the theme's primary menu location (#48)
- **Breadcrumbs missing**: Added per-theme breadcrumb configuration in `contai_apply_theme_defaults()` for 8 supported themes (Astra, Neve, Blocksy, Kadence, OceanWP, Sydney, Newsmatic, ColorMag) (#48)
- **Comments not enabled**: Set `default_comment_status` to `open` during site config setup so new posts accept comments by default (#48)

## [2.14.0] - 2026-04-01

### Added
- **Theme breadcrumb defaults**: Enabled breadcrumbs on 8 supported themes (Newsmatic, OceanWP, ColorMag, Astra, Neve, Blocksy, Kadence, Sydney) during site generation for better SEO and navigation
- **Navigation setup step**: New `setupNavigation` step in Site Wizard that auto-creates a main menu from generated categories using `MainMenuManager`
- **Default comment status**: Site generation now sets `default_comment_status` to `open` so new posts receive comments by default

### Fixed
- **Batch completion hang** (#55): Fixed `getBatchStatus()` where `total=0` (no posts enqueued) was never considered complete, causing the Site Wizard to hang at `waitForPosts`. Changed condition from `$total > 0 && $completed >= $total` to `$completed >= $total`

## [2.13.1] - 2026-03-31

### Fixed
- **AdSense website ID resolution**: Fixed `get_website_id()` to use `ContaiWebsiteProvider::getWebsiteId()` instead of raw `get_option()`, which returned an array instead of a string, causing "No website configured" errors on all AdSense endpoints
- **AdSense API response serialization**: Fixed all REST handlers passing the raw `ContaiOnePlatformResponse` object instead of `getData()`, causing `{"data":{}}` empty responses (e.g., missing `authorization_url` on OAuth authorize)
- **AdSense disconnect/revoke state sync**: Guarded `update_option('contai_adsense_connected')` behind `isSuccess()` check to prevent local state desync when the API call fails
- **AdSense Account tab CSS**: Added complete styles for empty state, OAuth stepper, connect button, connected state, features grid, earnings summary, and disconnect area

## [2.13.0] - 2026-03-31

### Added
- **AdSense Account management**: New "AdSense Account" tab in Ads Manager with OAuth popup flow for connecting/disconnecting Google AdSense, status display, and earnings overview
- **AdSense REST controller**: 11 REST endpoints (`authorize`, `connect`, `disconnect`, `revoke`, `status`, `earnings`, `sites`, `sync_sites`, `alerts`, `policy_issues`, `oauth_status`) with admin capability checks and nonce verification
- **OAuth popup flow**: Secure `postMessage` + origin validation for AdSense authorization with auto-sync of publisher ID after connect
- **AdSense account JS/CSS**: `adsense-account.js` (OAuth flow, status loading, earnings display) and `adsense-account.css` (account tab styling)
- **Policy notice**: Admin notice when AdSense policy issues are detected via API

### Fixed
- **Delete confirmation dialog**: Fixed dead `data-confirm` attribute on "Delete & Reset" button — now uses `onclick` confirm dialog
- **Period parameter validation**: Added whitelist `validate_callback` for earnings report period parameter
- **Non-JSON error handling**: JS `apiRequest()` now handles server errors (500 HTML, auth redirects) gracefully

## [2.12.4] - 2026-03-28

### Fixed
- **Site Wizard category sync**: `SiteConfigService` now saves `site_category` and PATCHes the API with `category_id` + `lang` during wizard flow, fixing sites created with `category_id: null` (#46)
- **Tagline generation**: `contai_configure_site_metadata()` now fetches AI-generated tagline from the API, fixing "My Blog" default tagline (#46)
- **Sidebar visibility in cron**: Static sidebar ID mapping per theme replaces unreliable `$wp_registered_sidebars` global in async/cron context (#46)
- **Nav menu assignment in cron**: Static nav menu location mapping per theme replaces `get_registered_nav_menus()` which returns empty in cron (#46)
- **Sidebar layout for all themes**: `contai_apply_theme_defaults()` now forces right-sidebar layout for all 9 supported themes (previously only 3) (#46)
- **Theme installation verification**: `contai_install_theme()` now checks `themes_api()` and `$upgrader->install()` return values and throws on failure (#46)
- **Category menu matching**: `MainMenuManager` now tries slug-based lookup before name-based, fixing case-sensitive mismatches (#46)
- **Tagline acceptance**: Plugin now always accepts AI tagline from API response, removing the `empty()` guard that blocked updates (#46)
- **$_POST in cron**: `contai_generate_cookies_banner()` no longer reads from `$_POST` in cron context (#46)
- **Redundant get_option calls**: Removed duplicate `get_option()` calls in `WebsiteProvider` (#46)
- **Echo in cron**: Removed HTML `echo` from widget/icon handlers that run in background jobs (#46)

### Added
- **Footer menu with legal pages**: New `contai_create_footer_menu_with_legal_pages()` creates a footer nav menu and assigns legal pages to the theme's footer location (#46)
- **SiteConfigService tests**: 9 new unit tests covering save, validate, get, and API sync failure scenarios (#46)
- **`contai_site_topic` option**: New option with backward compatibility for legacy `contai_site_theme` (#46)

## [2.12.2] - 2026-03-28

### Changed
- **Publisuites menu label**: Renamed "Link Building" to "Publisuites" in sidebar, page title, apps panel, and logs adapter (#44)

## [2.12.1] - 2026-03-28

### Fixed
- **Release pipeline**: Resolved orphaned git tag v2.13.0 that blocked CI tag & release job

## [2.12.0] - 2026-03-27

### Added
- **Google Analytics panel**: Full OAuth2 connection flow with 3-step visual wizard (Authorize → Select Property → Auto-Configure)
- **AnalyticsFormHandler**: Dedicated AJAX handler class for analytics operations (connect, disconnect, OAuth, setup, polling)
- **GA4 tag injection**: Automatic gtag.js with GDPR Consent Mode v2 (analytics denied by default)
- **Custom dimensions**: content_source, target_keyword, content_cluster, op_content_type sent on page views
- **Server-side events**: content_published, content_updated, comment_received, seo_action via Measurement Protocol
- **Analytics endpoint constants**: 5 new constants in OnePlatformEndpoints (ANALYTICS_OAUTH_AUTHORIZE, ANALYTICS_OAUTH_STATUS, ANALYTICS_SETUP, ANALYTICS_STATUS, ANALYTICS_MP_EVENT)
- **BackfillAnalyticsMeta migration**: Backfills _1platform_ai_generated and _1platform_keyword post meta from existing keywords table
- **PostMetadataBuilder**: Adds analytics meta (_1platform_ai_generated, _1platform_keyword, _1platform_cluster) during content generation

### Fixed
- **Server event error handling**: Replaced dead is_wp_error() check with correct $result->isSuccess() check
- **Event idempotency**: Added event_id (md5 hash) to prevent duplicate Measurement Protocol events
- **Rate limit logging**: Added error_log() when server event rate limit (60/hour) is reached

## [2.11.4] - 2026-03-26

### Added

- **One-click link building setup**: Unified the 3-step Publisuites flow (connect, create file, verify) into a single click, matching the Search Console one-click pattern. New `PublisuitesSetupService` orchestrates the full flow with error recovery via existing manual fallback panels
- **11 new tests**: 7 unit tests for `PublisuitesSetupService` (success, 3 failure points, idempotency, config validation) + 4 tests for `PublisuitesFormHandler` (setup success/failure, backward compatibility)

### Fixed

- **Provider name exposure**: Removed all instances of "Publisuites" from client-facing UI strings across ConnectSection, VerificationSection, ConnectedSection, PublisuitesPanel, AppsPanel, AppsSidebar, admin-apps, and FormHandler. Replaced with "marketplace" or "link building" per 1Platform branding rules

## [2.11.2] - 2026-03-26

### Fixed

- **Job queue stuck in PENDING**: Cron event `contai_process_job_queue` was only registered on plugin activation. If the WP-Cron event was lost (database operations, object-cache flushes, plugin auto-updates, caching-plugin interference), jobs would stay in PENDING forever. Added self-healing `init` hook to re-register the cron event automatically (#39)

### Added

- **Immediate job processing trigger**: After enqueuing jobs, the plugin now calls `spawn_cron()` to kick WP-Cron immediately instead of waiting up to 60 seconds for the next scheduled cycle
- **4 new regression tests**: Self-healing cron re-registration (2 tests) and immediate trigger behavior (2 tests)

## [2.10.6] - 2026-03-25

### Added

- **Admin form handler unit tests**: 38 new tests covering the 4 most critical admin form handlers (#22)
  - `TopUpHandlerTest` (9 tests): nonce/capability checks, amount validation ($5–$200), currency validation, payment URL redirect, API failure handling
  - `PublisuitesFormHandlerTest` (10 tests): nonce/capability checks, connect, verify, disconnect, verification file creation
  - `KeywordExtractionHandlerTest` (10 tests): nonce/capability checks, topic/language/country validation, job creation success and failure
  - `PostGenerationQueueHandlerTest` (9 tests): nonce/capability checks, post count/language/image provider validation, enqueue and clear queue

### Changed

- **`KeywordExtractionHandler`**: Constructor now accepts optional `ContaiJobRepository` for dependency injection
- **`PostGenerationQueueHandler`**: Constructor now accepts optional `ContaiQueueManager` for dependency injection
- **`phpunit.xml.dist`**: Admin handler directories now included in code coverage (previously all of `includes/admin` was excluded)

## [2.10.5] - 2026-03-25

### Fixed

- **Orphan agent cron on plugin uninstall**: `uninstall.php` only cleared `contai_process_job_queue` but not `contai_agent_actions_poll`, leaving an orphan cron event after plugin deletion (#23)
- **Job processor deactivation not clearing all instances**: `contai_unregister_job_processor_cron` used `wp_unschedule_event` (removes one instance) instead of `wp_clear_scheduled_hook` (removes all), which could leave orphan entries if a race condition caused double-scheduling. Now both cron hooks use `wp_clear_scheduled_hook` consistently

### Added

- **`CronDeactivationTest`**: 6 unit tests covering registration and unregistration of both cron hooks (`contai_process_job_queue` and `contai_agent_actions_poll`)

## [2.10.3] - 2026-03-25

### Fixed

- **Site Wizard categories not loading after previous attempt**: The `activateLicense()` step read the already-encrypted API key from the job payload and re-saved it through `saveApiKey()`, which encrypted it again. After double-encryption, all authenticated API calls failed, causing "No categories available" on subsequent wizard runs. Removed `license_key` from the job payload and changed `activateLicense()` to validate the existing key via `hasApiKey()` (#16)

### Added

- **`CategoryAPIServiceGetActiveCategoriesTest`**: 9 unit tests for `getActiveCategories()` covering API success, auth failure, cache hit, force refresh, inactive categories, non-array data, reindexing, and no-cache-on-failure
- **`SiteGeneratorPayloadNoLicenseKeyTest`**: 3 unit tests verifying the job payload contains no sensitive data

## [2.10.2] - 2026-03-25

### Fixed

- **Site Wizard ignoring language selection**: Selecting "Spanish" in the Site Wizard generated content in English because `keyword_extraction.target_language` and `post_generation.target_language` read from a non-existent form field (`contai_target_language`) instead of deriving from the actual `contai_site_language` field. Now uses `ContaiCategoryAPIService::normalizeLanguage()` to correctly map `spanish` → `es` and `english` → `en` (#15)

### Added

- **`CategoryAPIServiceTest`**: 10 unit tests for `normalizeLanguage()` and `getCategoryTitle()` covering all language mappings, edge cases, and fallbacks
- **`SiteGeneratorPayloadTest`**: 5 unit tests validating the Site Wizard payload correctly maps form language to API language codes

## [2.10.1] - 2026-03-25

### Fixed

- **Stale auth error banner persisting after connection recovery**: The "Failed to obtain user authentication token" admin notice now auto-clears when tokens are valid, preventing stale errors from a previous transient API failure (#20)
- **`validateConnectionStatus()` leaving stale errors**: Successful connection validation (first attempt or retry) now clears any leftover token error options from `wp_options`
- **`forceRefreshAllTokens()` not clearing errors early enough**: Errors are now cleared at the start of a force-refresh, not just at the end — prevents stale errors from persisting if the refresh partially fails
- **`WPContentAILicensePanel` testability**: Constructor now accepts optional `UserProfileService` and `AuthService` dependencies for unit testing

### Added

- **`OnePlatformAuthService::clearErrors()`**: Public method to clear both app and user token error options
- **`WPContentAILicensePanel::getAuthService()`**: Centralized auth service accessor supporting dependency injection
- **`OnePlatformAuthServiceTest`**: 7 unit tests covering error clearing, token validation, and auth header generation
- **`WPContentAILicensePanelTest`**: 3 unit tests covering stale error clearing on connection success, retry success, and error persistence on failure
## [2.9.1] - 2026-03-25

### Fixed

- **`SiteGenerationJob::setupAdsManager`**: Wrapped in try/catch to prevent AdSense setup failures from crashing the entire site generation job — now logs the error and continues, consistent with other optional steps (#13)
- **Null coalescing fallback**: Added `$config['adsense']['publisher_id'] ?? ''` to prevent `TypeError` when the `adsense` key is missing from the payload

## [2.9.0] - 2026-03-25

### Changed

- **Search Console one-click setup**: Unified the 3-step manual flow (add site → create verification file → verify) into a single click that runs all steps automatically via `SearchConsoleSetupService::activateSearchConsole()`
- **`SearchConsoleFormHandler`**: Replaced `handleAddWebsite()` with `handleSetup()` that delegates to the existing `SearchConsoleSetupService` for full orchestration
- **`AddWebsiteSection` UI**: Updated panel to show the 4 automated steps and use the new `contai_setup_search_console` form action

### Added

- **`SearchConsoleFormHandlerTest`**: Unit tests for one-click setup flow — success, failure at add, failure at verify, and graceful sitemap failure scenarios

## [2.8.0] - 2026-03-24

### Added

- **Topic-based keyword extraction**: Keyword extractor now discovers keywords by topic/theme instead of domain URL, using the new `POST /posts/keywords/topic/` API endpoint
- **`KeywordExtractorService::extractByTopicAndSave()`**: New method for topic-based extraction via `POSTS_KEYWORDS_TOPIC` endpoint
- **`POSTS_KEYWORDS_TOPIC` endpoint constant**: Added `/posts/keywords/topic/` to `OnePlatformEndpoints`
- **AdSense publisher ID early save**: Publisher ID is now saved immediately on form submission (before background job), fixing #12 where the ID wasn't available in Ads Manager until the job completed

### Changed

- **Keyword extractor UI**: Replaced domain URL input with topic/theme text field in the keyword extraction panel (`keyword-extractor.php`)
- **`KeywordExtractionHandler`**: Validates topic (3-200 chars) instead of URL, sends `topic` field to API
- **`KeywordExtractionJob`**: Uses `extractByTopicAndSave()` instead of `extractAndSaveKeywords()`
- **Site Generator form**: Replaced "Source URL" with "Source Topic" field (`source_url` → `source_topic`), redesigned form layout and CSS
- **`SiteGenerationJob`**: Uses topic-based extraction for keyword discovery step
- **Error message encoding**: Removed redundant `urlencode()` from error redirect messages (WordPress handles encoding)

## [2.6.0] - 2026-03-22

### Added

- **Category-based theme auto-selection**: Theme is now automatically assigned based on the selected category's `recommended_theme` field from the API. Replaces the manual theme dropdown in both Site Generator and Settings forms
- **Theme defaults per theme**: `contai_apply_theme_defaults()` applies theme-specific settings (sidebar layout, reading options) after installation for OceanWP, GeneratePress, ColorMag, and Newsmatic
- **Dynamic sidebar detection**: `contai_get_primary_sidebar_id()` detects the active theme's primary sidebar ID instead of hardcoding `sidebar-1`
- **Theme tracking in API**: After theme installation, the selected theme slug is sent to the 1Platform API via `WebsiteProvider::updateWebsite()` (non-critical, wrapped in try/catch)
- **Auth token retry on null**: `OnePlatformClient` now force-refreshes tokens and retries once when `obtainAuthHeaders()` returns null
- **License activation retry**: `WPContentAILicensePanel` retries profile fetch with force-refreshed tokens when the first attempt fails

### Changed

- **Default theme changed to Astra**: All default theme references changed from `blogfull` to `astra` across Site Generator, Settings, and SiteConfigService
- **Site Generator wizard restructured**: Reorganized into 3 steps (Website Identity → Legal Information → Content Generation) with improved help text and placeholders
- **Theme field is now readonly**: Settings form shows the auto-assigned theme as a readonly field with hidden input, updated via JavaScript when category changes

### Fixed

- **Crypto fallback for legacy keys**: `contai_decrypt_api_key()` now returns the original value when the stored value is not in encrypted format (legacy unencrypted keys), preventing silent data loss

## [2.5.0] - 2026-03-22

### Changed

- chore: bump version to 2.5.0 (minor)

## [2.4.0] - 2026-03-21

### Added

- **Agent platform integration**: Full WordPress admin UI and API integration for the 1Platform AI agent system
  - **Agents admin page** (`ContaiAgentsAdminPage`): List agents, view runs, trigger executions, and consume human-in-the-loop actions from wp-admin
  - **Agent API service** (`ContaiAgentApiService`): Client for all agent API endpoints (catalog, wizard, CRUD, runs, actions)
  - **Agent REST controller** (`ContaiAgentRestController`): WordPress REST API proxy routes under `contai/v1/` for AJAX calls from the admin UI
  - **Agent settings service** (`ContaiAgentSettingsService`): Manages agent-related WordPress options
  - **Agent sync service** (`ContaiAgentSyncService`): Synchronizes agent state between WordPress and the 1Platform API
  - **Action handlers**: `ContaiAgentActionHandler` base class + `ContaiSendEmailActionHandler` for processing agent-generated actions
  - **Agent actions cron** (`agent-actions-cron.php`): WP-Cron job for polling and processing pending agent actions
  - **Admin assets**: `contai-agents-admin.css` + `contai-agents-admin.js` for the Agents admin page
  - **Admin menu**: "Agents" submenu item under 1Platform Content AI settings

### Changed

- **HTTPClientService**: Empty arrays now encode as `{}` instead of `[]` in JSON request bodies (fixes API compatibility for endpoints expecting objects)

### Tests

- `AgentSettingsServiceTest`, `PublishContentActionHandlerTest`, `SendEmailActionHandlerTest`

## [2.3.5] - 2026-03-17

### Fixed

- **BillingHistoryPanel**: `_format_transaction_row()` ahora muestra la moneda del merchant (`currency`) directamente desde la transacción, en lugar de forzar `USD` cuando `usd_amount` está presente — alinea el plugin con el sistema multi-moneda de la API

## [2.3.4] - 2026-03-15

### Added
- Client-side logging system with `ContaiClientLogReporter`, `ContaiLogsService`, `ContaiLogsAdapter`, and Logs admin panel
- API trace ID propagation (`x-trace-id` header) through `OnePlatformResponse` for error traceability
- Trace ID links in error notices for Search Console, Publisuites, and Billing panels
- `ContaiNoticeHelper` for consistent error notice formatting with log references
- CI/CD pipeline: GitHub Actions workflows for QA (8 jobs) and PROD (5 jobs) with Claude AI code review, auto-fix, semantic version bump, SVN deploy to WordPress.org, and Slack notifications
- `.distignore` updated with linting/static analysis exclusions
- WordPress.org asset files (`wp-assets/`)

### Fixed
- Environment detection: `.local` domains now correctly resolve to `development` instead of `staging`

### Changed
- `OnePlatformClient` now logs failed API requests automatically via `ContaiClientLogReporter`
- Error panels in Billing use `wp_kses()` instead of `esc_html()` to allow safe HTML links in error messages

## [2.3.3] - 2026-03-14

### Fixed
- Search Console: Disconnect Website now deletes the website from the 1Platform API before clearing local state, preventing `initializeWebsiteStatus()` from re-syncing stale data
- Search Console: Treat HTTP 404 on disconnect as already-disconnected and proceed with local cleanup
- Fix corrupted string literals (`ContaiKeyword` in user-facing messages) caused by over-aggressive class rename in v2.3.2
- Fix 288 broken unit tests caused by class name mismatches after `Contai` prefix rename; added `class_alias` mappings in test bootstrap

### Changed
- Updated Disconnect Website UI description to accurately reflect that it removes both remote and local data

## [2.3.2] - 2026-03-14

### Fixed
- TOC: Escape all dynamic values in HTML attributes (`esc_attr()` for CSS classes and `aria-expanded`)
- TOC: Sanitize `the_content` filter return with `wp_kses_post()` to prevent XSS vulnerabilities

### Changed
- Add `Contai` prefix to all 137 class/interface names to avoid global namespace conflicts
- Rename JS localized variables: `tocConfig` → `contaiTocConfig`, `taiSiteGenI18n` → `contaiSiteGenI18n`

## [2.3.1] - 2026-02-28

### Fixed
- Publisuites verification file created with wrong name (`=` base64 padding stripped by `sanitize_file_name()`)

## [2.3.0] - 2026-02-18

### Added
- OnePlatform API integration with dual-token authentication (app token + user token)
- Centralized endpoint definitions via `OnePlatformEndpoints` class
- Admin notice system for authentication token errors

### Changed
- Migrated all services from `WPContentAIClient` to `OnePlatformClient`
- API base URLs updated to 1Platform domain (`api.1platform.pro`)
- User identity now managed server-side, removing `UserProvider` dependency from most services
- Simplified endpoint patterns (no more user ID in URL paths)
- Plugin URI updated to `https://1platform.pro/`

### Removed
- `WPContentAIAuthService` and `WPContentAIClient` (replaced by OnePlatform equivalents)
- Manual `UserProvider` lookups in `ImageGenerationService`, `LegalPagesAPIClient`, `CommentsService`, `SearchConsoleService`, and `PublisuitesService`

## [2.2.0] - 2026-02-13

### Changed
- Restructured admin menu for clearer navigation
- Security hardening across admin pages

### Removed
- Dead code cleanup throughout the plugin

## [2.1.1] - 2026-02-06

### Added
- Billing module with credit balance management and transaction history

### Fixed
- Publisuites UI/UX accessibility and responsive improvements

## [2.1.0] - 2026-02-04

### Added
- AI Site Generator (Site Wizard) for automated full-site setup
- Job Monitor with real-time background task tracking
- Enhanced job processing system with recovery strategies
- Publisuites integration with website verification

## [2.0.0] - 2026-01-24

### Changed
- Restructured admin menu organization

## [1.23.0] - 2026-01-24

### Changed
- Restructured admin menu organization

## [1.22.0] - 2026-01-20

### Added
- Google Search Console integration with website verification
- Strategy pattern for website status verification

### Changed
- Aligned Search Console styles with Internal Links design system

### Fixed
- Sitemap dynamic generation
- Legal pages location

## [1.21.0] - 2026-01-15

### Added
- Custom post slug support for generated posts

### Fixed
- Menu compatibility improvements
- Post generator bug fixes

## [1.20.0] - 2026-01-14

### Added
- Internal linking engine with Strategy Pattern (Incoming/Outgoing strategies)
- Automatic internal link injection between related posts

## [1.19.0] - 2026-01-11

### Added
- Keyword translation support for multi-language content
- Environment detection system (development/staging/production)

## [1.18.0] - 2026-01-09

### Added
- Table of Contents automatic generation system
- Apps management page for tools and integrations

## [1.17.0] - 2026-01-08

### Added
- Keywords in target language support

## [1.16.0] - 2026-01-06

### Added
- Main menu management
- Job queue enhancements with concurrency control

## [1.15.0] - 2026-01-04

### Added
- Multi-language content generation
- Legal information configuration for legal pages
- Category selection system
- Centralized config pattern for API keys

### Fixed
- PHP 8.x compatibility for API key decryption
- Missing CSS for Legal Information section

## [1.14.0] - 2025-12-30

### Added
- Post generation queue system with background job processing
- WordPress cron integration for automated content creation

## [1.13.0] - 2025-12-30

### Added
- Content AI API integration with OAuth authentication
- Keyword Extractor service with competitor analysis

## [1.11.0] - 2025-12-30

### Added
- Content Generator UI/UX redesign
- Database layer with custom tables and repository pattern

## [1.10.4] - 2025-12-30

### Added
- Legal pages generation (Privacy Policy, Terms of Service, Cookie Policy)

### Fixed
- Bug fixes in legal pages module

## [1.10.0] - 2025-11-24

### Changed
- Refactored Content Generator and Keyword Extractor UI

## [1.9.8] - 2025-11-19

### Added
- Responsive About Me profile card for sidebar widgets

## [1.9.7] - 2025-11-19

### Added
- Widget generation with search, comments, and recent posts

## [1.9.6] - 2025-11-19

### Added
- Complete admin interface redesign with theme selector
- AdSense settings, comments, and legal pages UI

## [1.0.0] - 2025-11-19

### Added
- Initial release
- WordPress plugin bootstrap
- Basic admin interface
