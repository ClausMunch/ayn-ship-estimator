# Guide system

## Set up

Run `php artisan migrate` and `bun run build` after checking out this change. The new migration only adds the `guides` table. It does not publish or seed articles. Existing deployment instructions still apply.

- Public library: `/guides`
- Editor and guide list: `/admin/guides` (existing admin login)
- Individual public guide: `/guides/{slug}`

## Write and publish

1. Open **Guides** in the admin navigation and choose **New guide**.
2. Enter title, summary, topic, author and Markdown content. Leave the slug empty to generate it from the title on the first save.
3. Keep **Draft · private** selected and save. Use **Preview saved version** to review the actual article layout. Preview requires admin authentication and sends noindex directives. Save again before previewing further edits.
4. Set **Published · public** and save when ready. The guide appears in the library, related articles and sitemap immediately. The first publication date is retained on later edits.
5. Set the guide back to **Draft · private** and save to remove it from public pages and the sitemap. Its publication history is retained.

A slug is unique across drafts and published guides. Changing it changes the URL; old URLs are not automatically redirected. Keep published slugs stable.

The system stores English articles to match the existing site. Topic names are free text; use consistent spelling to group guides together. The public library supports topic filtering, title/summary search and pagination.

## Pasted text and current preview

Use **Preview current text** in the editor to render the current Markdown without saving or publishing. It uses the same safe server-side renderer as the public guide, including tables, headings, images and code. The existing **Preview saved version** link still opens the full article layout for saved content.

Use **Clean pasted text** after pasting AI-generated exports. It removes exported favicon citation badges and the associated GitHub source labels, restores standalone image-search links as Markdown images, formats screenshot notes as callouts and tidies redundant heading markup. It preserves ordinary source links and code blocks. Nothing is saved automatically; inspect the output, use **Undo cleanup** if needed, then save explicitly.

Image-search URLs can expire. Replace them with durable images you host, and add real screenshots where the draft says **Screenshot needed**. Copying a rich-text card or citation badge does not recreate that card as Markdown.

The supplied DS Forever draft has a cleaned Markdown copy at `docs/drafts/ds-forever-ayn-thor.md`. It is not seeded, published or fact-checked by this formatting change.

## Markdown and images

The article title supplies the page H1. Use `## Section` and `### Subsection` in the body for the automatic contents navigation. Standard Markdown and GitHub-style tables are supported. Raw HTML is stripped and unsafe URL protocols are disabled; scripts and ad code do not belong in article content.

Use `![Descriptive alternative text](/images/your-image.webp)` for an image deployed in `public/images/`, or use an HTTPS image URL. There is no media uploader in this version. Add images to the repository or use your existing media hosting workflow.

Article content, navigation, canonical links, social metadata and Article JSON-LD are rendered by Laravel in the initial HTML response. Public guide pages do not require React or JavaScript to read. They share the site's existing palette and typography.

Before publishing setup instructions, record the actual device model, firmware/app versions, test date, original download sources and known limitations in the article. No gameplay content is seeded as tested.

## Sponsors and advertisements

JSAUX affiliate advertisements are enabled below the estimator, above the guide library search, and after published articles. They use `https://www.jsaux.com?sca_ref=12920699.jMdD04nQMb` and display coupon code `AYNGONNASHIP`, an affiliate disclosure, and no promised discount percentage or device compatibility. The coupon is selectable for copying. No additional provider scripts are loaded. The existing estimator's AdSense integration is unchanged.

The single integration point is `resources/views/components/guide-placement.blade.php`, with configuration in `config/guides.php`. Available placements:

| Key | Location |
| --- | --- |
| `home_bottom` | Home, below the estimator |
| `index_top` | Library, between the introduction and search |
| `article_top` | Article, between the header and reading area |
| `article_bottom` | Article, after the reading area |

Set a placement to `null` to disable it, or use a creative:

```php
'article_bottom' => [
    'type' => 'sponsor', // or 'advertisement'
    'name' => 'Partner name',
    'description' => 'A short partner message.',
    'url' => 'https://partner.example/campaign',
    'cta' => 'Visit partner',
],
```

The component labels each creative as **Sponsored** or **Advertisement**, escapes its text and adds `rel="sponsored noopener noreferrer"` to its link. Optional `coupon` and `disclosure` fields display the affiliate code and disclosure. Invalid or non-HTTP(S) links suppress the creative. Editorial previews omit commercial placements.

For a future ad network, extend this component at the same locations with its rendering code, load any provider script once in the guide layout, and connect the chosen consent integration there. No network-specific advertising or consent provider has been added. No affiliate account, sponsor agreement, impression/click tracking or automatic revenue reporting is included.

If configuration is cached, refresh it using the normal deployment process after changing placements.

## Verification

`php artisan test` covers visibility rules, draft previews, create/update/publication, search/filtering/pagination, safe Markdown, unique heading anchors, article metadata, sitemap, and disabled/active sponsor placements. `bun run build` compiles the editor and styles.
