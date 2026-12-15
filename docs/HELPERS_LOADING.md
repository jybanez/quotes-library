# Helpers loading on the Quotes homepage and dashboard

Quotes vendors the Helpers standalone build at commit `8c3e08f1134d0f2af23f0e7fcc53490d37a8853e`. The app uses `v=0.21.346` for both its JS and stylesheet URLs. Product Details uses `ui.inline.textarea` for Summary and Details. The reflection composer opts into Helpers auto-grow with `maxRows: 10`.

| File | SHA-256 |
| --- | --- |
| `helpers.ui.bundle.min.js` | `8fa977b3b1b772d682b5d47537d26d5debc00a8692265e5156b674a4dc7dd639` |
| `helpers.ui.bundle.min.css` | `8816005864e28448abfa7855e813d183ad42bb1665d1be7a645f316e5c20ab14` |

Quote Cards use a separate canvas renderer from Helper revision `6f19983a4c1bcd35ab8d5e34035c8c51626084bb` for live preview and MP4 export. To rebuild `public/assets/helpers/helper-audiograph-frames.js`, apply [the manual-frame patch](helper-audiograph-frame-rendering.patch) to that Helper revision with `git apply --unidiff-zero`, then bundle an entry that re-exports `createAudioGraph` from `js/ui/ui.audio.audiograph.js` with esbuild 0.28.1 in ESM format. The patch adds a caller-controlled frame clock and audio samples while reusing the Helper drawing styles.

## Setup and cause

The [standalone Helpers interface](https://github.com/jybanez/helpers.pbb.ph/blob/70a47854997fed0526a43e02bed8c416755621af/docs/ui-bundle-standalone.md) resolves embedded components directly. The source loader’s `setPreferBundles(true)` flag is for a different interface.

Quotes uses a shared `prepareHelpers()` entry point. The library and back office preload the JS bundle and declare the pinned stylesheet with `data-ui-bundle="ui"`. Before constructing a component the loader checks that the declared stylesheet loaded and obtains the factory from the installed bundle. Missing assets and component errors surface on the page and in the browser console. Verify email, Google sign-in, and Sandbox billing use the same stylesheet pin. When the pair changes, update the shared loader and its dependent script URLs so cached entry points load the new pair.

Before the fix, Edge confirmed the bundle JS and CSS returned 200, then the embedded login preset called the form modal’s `ensureFormModalStyles`. The standalone loader’s stylesheet link had no bundle marker. The form modal’s own style guard appended 14 individual stylesheets, all of which returned 404. Those included the icons, tokens, components, modal, and form-modal stylesheets. The source-loader bundle path already marks its stylesheet links. Helper Developer received the standalone loader finding in Syndicatum message 14900.

## Cold LAN verification

Microsoft Edge CDP cache was disabled in each fresh browser context. The capture contains asset URLs, types, and statuses only.

| Scenario | Bundle pair per document | Individual requests |
| --- | --- | --- |
| Homepage, Sign-in first, then Register | One pair during page startup | 0 |
| Homepage, Register first, then reviewer dashboard | One pair on each document | 0 |
| Homepage, publisher dashboard | One pair on each document | 0 |
| Homepage, customer dashboard, API Manual | One pair on each document | 0 |

Sign-in submitted successfully and reached the correct role at `/dashboard/`. Register displayed the current invitation text. The review queue, tabs, drawer, publisher grid and coverage, and customer key dialogs rendered. The customer Manual returned 200 and authenticated v1 returned the expected 404 for an unpublished scope. Guest dashboard redirect and the Manual and v1 authorization checks passed. Temporary accounts and keys were removed.
