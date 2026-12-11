# Styling the public page

The **Design** tab covers most looks. For the rest, paste CSS into **Design → Custom CSS**. That CSS is printed after the built-in styles, and only on the page you are editing (each link page has its own Custom CSS).

Two ways to change the look, in order of preference:

1. **Override a variable.** Every Design setting is a `--lfp-*` custom property, so one line changes it everywhere it is used.
2. **Target a class.** All classes start with `lfp-` and are stable across 3.x releases.

```css
/* Wider page, squarer cards */
:root { --lfp-page-max: 860px; --lfp-radius: 8px; }

/* Bigger group titles, only in groups that have an icon */
.lfp-category.has-image .lfp-category-title { font-size: 1.4rem; }
```

---

## Page structure

```
body                      (.has-lfp-bg when a background image is set)
└─ main.lfp-page
   ├─ header.lfp-header
   │  ├─ img.lfp-logo
   │  ├─ h1.lfp-title
   │  └─ div.lfp-subtitle
   ├─ section.lfp-about
   │  ├─ img.lfp-about-photo
   │  ├─ div.lfp-about-text
   │  ├─ .lfp-contact-info-wrap > .lfp-contact-info   (inline contact cards: .lfp-contact-name, dl)
   │  ├─ .lfp-contact-buttons > a.lfp-contact-btn     (vCard downloads)
   │  └─ ul.lfp-socials > li > a.lfp-social-btn       (--lfp-social-color = brand colour)
   ├─ div.lfp-imgrid-wrap
   │  ├─ section.lfp-imgrid
   │  │  └─ a.lfp-imgrid-tile.lfp-imgrid-show-{always|hover|never}
   │  │     ├─ img
   │  │     └─ span.lfp-imgrid-overlay
   │  └─ button.lfp-imgrid-more > span.lfp-imgrid-more-count
   ├─ section.lfp-list                                 (the links and groups)
   │  ├─ a.lfp-link                                    (a link outside a group)
   │  └─ article.lfp-category                          (a group)
   └─ footer.lfp-footer
      ├─ .lfp-footer-line
      └─ .lfp-footer-custom                            (your extra footer HTML)
```

### A link

```
a.lfp-link
├─ span.lfp-link-image > img
├─ span.lfp-link-text
│  ├─ span.lfp-link-title
│  └─ span.lfp-link-desc
└─ span.lfp-link-arrow
```

### A group

```
article.lfp-category.lfp-category--image-{banner|inline}
│  modifiers: .has-image  .has-image-size  .is-wide (spans all page columns)
├─ div.lfp-category-image > img            (banner layout: icon above the title)
├─ div.lfp-category-head
│  ├─ span.lfp-category-icon > img         (inline layout: icon next to the title)
│  └─ div.lfp-category-heading
│     ├─ h2.lfp-category-title
│     └─ div.lfp-category-desc
└─ div.lfp-category-links > a.lfp-link …
```

Each group carries its own settings as inline variables: `--lfp-cols-m`, `--lfp-cols-t`, `--lfp-cols-d` (link columns on mobile / tablet / desktop), `--lfp-cat-img-size` and `--lfp-cat-img-fit`.

### Empty list and 404 page

- `.lfp-empty`, `.lfp-empty-hint`: shown when a page has no links yet.
- 404 page: `main.lfp-page.lfp-404-page > .lfp-404` with `.lfp-404-code`, `.lfp-404-title`, `.lfp-404-message`, `.lfp-404-keyword`, `.lfp-404-btn`.
- Password screen: `main.lfp-page.lfp-lock-page > form.lfp-404.lfp-lock` with `.lfp-404-title`, `.lfp-404-message`, `.lfp-lock-input`, `.lfp-lock-error` and `.lfp-404-btn`. It uses the design of the protected page.

---

## Variables

| Variable | What it controls |
| --- | --- |
| `--lfp-bg`, `--lfp-fg`, `--lfp-muted` | Page background, text, secondary text |
| `--lfp-card`, `--lfp-card-hover` | Card background, card background on hover |
| `--lfp-accent` | Accent colour |
| `--lfp-ring` | Focus ring (a `box-shadow` value) |
| `--lfp-line`, `--lfp-line-strong` | Border colours |
| `--lfp-panel` | Background of the About block and groups |
| `--lfp-radius` | Corner radius of cards and boxes |
| `--lfp-page-max` | Maximum page width |
| `--lfp-pad-top`, `--lfp-pad-bot`, `--lfp-pad-x` | Page padding |
| `--lfp-card-gap`, `--lfp-card-py`, `--lfp-card-px` | Space between cards, padding inside a card |
| `--lfp-list-cols-m`, `--lfp-list-cols-t`, `--lfp-list-cols-d` | Page columns (groups side by side) on mobile / tablet / desktop |
| `--lfp-icon` | Link image size |
| `--lfp-logo`, `--lfp-logo-radius`, `--lfp-logo-fit`, `--lfp-logo-height`, `--lfp-logo-shadow` | Site logo (a logo that isn't round keeps its own shape: `--lfp-logo` is its width, height `auto`, no shadow) |
| `--lfp-photo`, `--lfp-photo-radius`, `--lfp-photo-fit` | About photo |
| `--lfp-font` | Body font family |
| `--lfp-heading-font` | Title font family (page, group and link titles, About headings); defaults to `--lfp-font` |
| `--lfp-title-size`, `--lfp-subtitle-size`, `--lfp-body-size` | Header and body text sizes |
| `--lfp-link-title-size`, `--lfp-cat-title-size` | Link title and group title sizes |
| `--lfp-bg-image`, `--lfp-bg-size`, `--lfp-bg-position`, `--lfp-bg-repeat` | Background image |
| `--lfp-bg-filter` | CSS `filter` on the background image (blur, brightness, saturation; `none` when unchanged) |
| `--lfp-bg-overlay`, `--lfp-bg-overlay-alpha` | Overlay colour and its opacity |
| `--lfp-speed`, `--lfp-ease` | Hover transition timing |

The Design tab writes these on `:root`. Set them on a narrower selector (for example `.lfp-category`) to change one part only.

---

## Recipes

```css
/* Hide the arrow on every link */
.lfp-link-arrow { display: none; }

/* Round link images */
.lfp-link-image img { border-radius: 999px; }

/* Outline cards instead of filled ones */
.lfp-link { background: transparent; border: 1px solid var(--lfp-line-strong); }

/* Social buttons in their brand colour */
.lfp-social-btn { color: var(--lfp-social-color); }

/* Always show image-grid titles, even on "hover" tiles */
.lfp-imgrid-show-hover .lfp-imgrid-overlay { opacity: 1; }
```
