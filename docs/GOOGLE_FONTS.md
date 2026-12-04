# Google Fonts in Create Quote Card

Apply migrations 087 and 088 in order before enabling this build. The web database account needs SELECT, INSERT, DELETE and column-level UPDATE on `customer_fonts.provenance` for accounts that import a file they previously uploaded. Keep the existing private filesystem and shared media quota configuration.

Enable the [Google Fonts Developer API](https://developers.google.com/fonts/docs/developer_api) in the Google Cloud project. Restrict the key to the Web Fonts Developer API and, where the deployment has a fixed outbound address, its server IP. Set `QUOTES_GOOGLE_FONTS_API_KEY` in the PHP process environment or use `google_fonts_api_key` in the private `config/local.php`. A Google account connection is not needed for a Quotes Library member.

The server reads catalog and version metadata from `www.googleapis.com`, reads the selected font from `fonts.gstatic.com`, and checks licensing against the official `google/fonts` repository on `raw.githubusercontent.com`. Preview and import go through Quotes Library, with a digest check ensuring the file saved matches the one the browser previewed. Only an import uses storage. The saved font follows the normal account media lifecycle and retains its source, style, version and license reference.
