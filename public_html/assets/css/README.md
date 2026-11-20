# Big Kahuna CSS Architecture

## Single public asset root

The only runtime asset directory is:

`public_html/assets/`

The repository-root `assets/` directory was removed because it duplicated the public files and was not served by the application.

## Public styles

The active version is selected in:

`config/design/active.ini`

Current default:

`style_version = "v1"`

Only one public version directory is kept — `v1`. Do not add a parallel
version set with duplicate modules. Changes go into the active set and its
manifest is rebuilt into the production bundle.

The canonical loader is:

`includes/StyleEngine.php`

The active version directory has one small, ordered manifest:

- `01-public.css` — public page presentation
- `02-components.css` — shared public components
- `03-booking.css` — booking UI refinements
- `04-seo.css` — SEO/local landing page layout helpers

The manifest is the source of truth for what the public site loads.

## Production bundle

`php bin/build-assets.php` concatenates the foundation files and the active
version manifest into `bundle-v1.css`. `StyleEngine` serves that bundle as a
single request while it is newer than its sources, and falls back to the
individual files otherwise. Re-run the build after editing any CSS.

## Admin styles

Admin-specific styles remain under:

`components/10-admin-layout.css`
`components/11-admin-components.css`

plus the existing admin operation modules referenced directly by the admin layout.

Do not add duplicate root-level assets or a second style engine. Public
visual changes belong in `v1` so there is only one set of styles to keep in
sync.
