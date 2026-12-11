# Helpers loading on the Quotes homepage and dashboard

Quotes vendors the Helpers standalone build at commit `0c52b237045a9e8732656b3507b63562de74c8e4`. The app uses `v=0.21.344` for both its JS and stylesheet URLs. Product Details uses `ui.inline.textarea` for Summary and Details. The reflection composer opts into Helpers auto-grow with `maxRows: 10`.

| File | SHA-256 |
| --- | --- |
| `helpers.ui.bundle.min.js` | `dd38ea7abf6e9ec4cff7cc8f26c40255bd2e14c049cd885b0a1fabb369d22296` |
| `helpers.ui.bundle.min.css` | `7f3cb460acaf6510311cd7519652fe73bdbb2ed9d606a59b20bfed3b2c3a8f0c` |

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
