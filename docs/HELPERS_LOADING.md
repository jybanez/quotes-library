# Helpers loading on the Quotes homepage and dashboard

Quotes vendors the Helpers standalone build at commit `71ddc02300d9be269d5282406e27fdd0b73945e9`. The app uses `v=0.21.342` for both its JS and stylesheet URLs. Product Details uses `ui.inline.textarea` for Summary and Details. The reflection composer opts into Helpers auto-grow with `maxRows: 10`.

| File | SHA-256 |
| --- | --- |
| `helpers.ui.bundle.min.js` | `4f0b85dd48d53fd9852744c8bf510250f62d3af4c3eae1911616f96f8b750c66` |
| `helpers.ui.bundle.min.css` | `6f8f156c40aef02d4ab8b47a22fe81fd29ee2f6bb518b532a5ab008103ec7644` |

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
