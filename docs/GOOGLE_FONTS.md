# Google Fonts in Create Quote Card

## Preview and import

In Create Quote Card, open **Fonts** in the Typography section to browse Google Fonts. Search by family, choose a style, and preview the current quote. The picker shows a busy overlay while loading the catalog, downloading a preview, or importing a style.

The picker reuses downloaded previews while it is open. When browser storage is available, it also saves preview bytes by family, style, and catalog version so they can be reused after closing the picker or reloading the page. The cache icon beside a family means its default preview style is saved in the browser. A cached preview opens without another preview download or busy overlay.

Choose **Import font** to save the selected style to your account and use it in the Quote font or Attribution font menu. Saved styles are omitted from the picker, and a family disappears once all its styles are saved. Use **Upload** in Typography for your own TTF, OTF, or WOFF2 files up to 5 MB.

Imported and uploaded fonts share the account’s media storage quota. Previewing uses browser storage and does not count against that quota. Deleting a saved font from Media Storage frees its space.

## Server setup

Apply migrations 087 and 088 in order before enabling this build. The web database account needs SELECT, INSERT, DELETE and column-level UPDATE on `customer_fonts.provenance` for accounts that import a file they previously uploaded. Keep the existing private filesystem and shared media quota configuration.

Enable the [Google Fonts Developer API](https://developers.google.com/fonts/docs/developer_api) in the Google Cloud project. Restrict the key to the Web Fonts Developer API and, where the deployment has a fixed outbound address, its server IP. Set `QUOTES_GOOGLE_FONTS_API_KEY` in the PHP process environment or use `google_fonts_api_key` in the private `config/local.php`. A Google account connection is not needed for a Quotes Library member.

The server reads catalog and version metadata from `www.googleapis.com`, reads the selected font from `fonts.gstatic.com`, and checks licensing against the official `google/fonts` repository on `raw.githubusercontent.com`. Preview and import go through Quotes Library. On import, the server verifies that the font bytes match the preview and records the source, style, version and license reference.
