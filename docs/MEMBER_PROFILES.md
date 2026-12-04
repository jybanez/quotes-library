# Public member profiles and collections

## Release

Apply migration `085_public_member_collections.sql` and the corresponding service-account grants to the configured catalog. Install this backend and the #1571 views together. The backend sets the `member-profile` and `public-collections` sections for the shared public library shell.

The Quotes HTTPS virtual host needs a rule beside the clean library route. It keeps the original path and query string for the controller.

```apache
RewriteRule "^/(?:@[A-Za-z0-9_-]+(?:/.*)?|collections/?)$" "/library/index.php" [PT,END]
```

The collection-like endpoint uses the existing `/library/` rewrite. Validate the virtual host configuration before activating its changes.

## Verify the public routes

- From a signed-out session, visit `/collections/` and confirm the directory renders. `/collections` should redirect to `/collections/`.
- Open an opted-in test profile at `/@handle` and confirm it shows its published collections and selected pin. A disabled or unknown handle returns HTTP 404. Published collections remain in the directory when their owner's profile is disabled.
- Unpublish a test collection and confirm it disappears from both public pages. Its old detail, slideshow, and shared-media URLs should return HTTP 404. Republishing issues a new public link.

## Contract

- `GET /@handle` relies on an active account and enabled public profile. Its model has `display_name`, `handle`, `avatar_url`, `bio`, `pinned_collection`, `collections`, and `next`. An authenticated user can configure a handle and a bio even while their profile is disabled. Changing a handle retires that user's previous URL.
- `GET /collections/` provides `popular`, `recent`, `topics`, `topic`, and `next`. Popular lists up to six published collections with likes in the preceding seven days. Topic browsing filters recent results by publicly visible saved quotes. The recent and member lists contain up to 12 cards per page. Follow the returned relative `next` URL to continue. A collection published before migration has no recorded publication timestamp and sorts after collections with a known date.
- Both routes return their model for `Accept: application/json`. Directory cards and the pinned card provide `title`, `description`, `count`, `cover_url`, `url`, `start_track`, `like_url`, `liked`, `like_count`, and `owner_url`. The count is scoped to publicly visible quotes. Publishing controls directory membership. Enabling a profile controls its URL and the directory's owner link.
- `/?action=account-public-profile` reads private settings. POST uses the existing `X-CSRF-Token` convention and accepts `profile_enabled` as `0` or `1`, an optional lowercase-normalized `handle`, plain-text `bio` up to 280 characters, and `pinned_collection_id`. A blank pin clears it. The response provides those fields plus `profile_url` and `published_collections` with each owned published collection's `id` and `title`. Names and avatars still use the existing account update.
- The owner collection endpoint accepts `intent=description` with the existing form CSRF token. It saves up to 500 plain-text characters. A blank value clears the description. Published collection pages carry the description and current viewer's like state.
- POST a URL-encoded `liked=0` or `liked=1` to the card's `like_url` with `X-CSRF-Token`. The response provides `liked` and `like_count`. Repeating an identical request keeps the current state and timestamp. Unpublishing invalidates the public token and clears a pin to that collection.
