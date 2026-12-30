---
name: UrbanBNB
description: Homestays in Northeast India, with the guest's payment held until the stay is over.
colors:
  brand: "#16C047"
  brand-deep: "#0B6B28"
  brand-on: "#04280F"
  brand-wash: "#E7F7EC"
  forest: "#0E3626"
  forest-wash: "#E8F0EB"
  footer-green: "#00520A"
  clay: "#C9743A"
  vault: "#B45309"
  vault-wash: "#FBEFD6"
  gov: "#4338CA"
  gov-wash: "#E7E5FB"
  gold: "#F2A93B"
  protection-cyan: "#00C7E2"
  protection-ink: "#00323F"
  danger: "#B3261E"
  danger-wash: "#FDF3F1"
  ink: "#1A1A1A"
  body: "#3F3F3F"
  muted: "#6A6A6A"
  line: "#E4E0D8"
  shell: "#F4F1EA"
  surface: "#FFFFFF"
  night: "#0B1512"
  night-surface: "#121E19"
  night-line: "#24382E"
typography:
  display:
    fontFamily: "Figtree, system-ui, sans-serif"
    fontSize: "2rem"
    fontWeight: 800
    letterSpacing: "-0.03em"
  headline:
    fontFamily: "Figtree, system-ui, sans-serif"
    fontSize: "26px"
    fontWeight: 700
  title:
    fontFamily: "Figtree, system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 700
    lineHeight: "1.75rem"
  body:
    fontFamily: "Figtree, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: "1.25rem"
  label:
    fontFamily: "Figtree, system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 700
  eyebrow:
    fontFamily: "Figtree, system-ui, sans-serif"
    fontSize: "11px"
    fontWeight: 700
    letterSpacing: "0.14em"
rounded:
  field: "0.5rem"
  btn: "0.625rem"
  xl: "0.75rem"
  card: "0.875rem"
  2xl: "1rem"
  full: "9999px"
spacing:
  "2": "0.5rem"
  "3": "0.75rem"
  "4": "1rem"
  "5": "1.25rem"
  "6": "1.5rem"
  "10": "2.5rem"
components:
  button-primary:
    backgroundColor: "{colors.brand}"
    textColor: "{colors.brand-on}"
    rounded: "{rounded.btn}"
    padding: "0.75rem 1.25rem"
  button-outline:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.btn}"
    padding: "0.75rem 1.25rem"
  button-outline-hover:
    backgroundColor: "{colors.shell}"
  button-quiet:
    textColor: "{colors.ink}"
    rounded: "{rounded.full}"
    padding: "0.625rem 1rem"
  button-quiet-hover:
    backgroundColor: "{colors.shell}"
    textColor: "{colors.brand-deep}"
  button-danger:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.danger}"
    rounded: "{rounded.btn}"
    padding: "0.75rem 1.25rem"
  button-danger-hover:
    backgroundColor: "{colors.danger-wash}"
  field:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.field}"
    padding: "0.7rem 0.85rem"
  card:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.card}"
    padding: "1.5rem"
  nav-link-active:
    backgroundColor: "{colors.brand-wash}"
    textColor: "{colors.brand-on}"
    rounded: "{rounded.full}"
    padding: "0.5rem 0.875rem"
  badge-held:
    backgroundColor: "{colors.vault-wash}"
    textColor: "{colors.vault}"
    rounded: "{rounded.full}"
    padding: "0.25rem 0.625rem"
---

# Design System: UrbanBNB

## Overview

**Creative North Star: "The Trusted Hill Host"**

UrbanBNB should feel like a local host in the hills who is warm, organised and straight about money. The greens come from the landscape. The neutrals are sand, not grey. The scenery appears in the banner, the photos and the drawn hills on the sign-in page, and the rest of the page stays quiet so people can book.

Money is explained in plain words next to the action it affects. Payment states have their own colours, because a payment being held is neither good news nor bad news.

It must never look like a copy of Airbnb, a pushy discount site, a cold bank app or a luxury hotel brand.

**Key Characteristics:**
- One bright green for the thing to press, and dark green for headings and anchors.
- White pages, sand hairlines and sand hover states.
- One typeface, Figtree, with weight doing the work of a second font.
- Flat at rest, with a small lift when touched.
- Light and dark themes, both controlled from the main layout.

## Colors

Hill greens on white, warmed with sand, with a separate set of colours for money.

### Primary
- **Hill Green** (`brand`, #16C047): the main button, active category, unread counts and progress. It is for fills, not text.
- **Deep Leaf** (`brand-deep`, #0B6B28): green text on white, such as links and small headings (6.7:1). In the dark theme it becomes #5EE88A.
- **Night Leaf** (`brand-on`, #04280F): text on Hill Green (6.6:1) and on Morning Mist.
- **Morning Mist** (`brand-wash`, #E7F7EC): the current menu item, success messages and icon circles.

### Secondary
- **Pine** (`forest`, #0E3626): prices, banner headings, and the tint in every shadow.
- **Footer Green** (`footer-green`, #00520A): the footer only, with white text at 80%.

### Tertiary
- **Held Amber** (`vault`, #B45309, on `vault-wash`, #FBEFD6): money UrbanBNB is holding, and warnings that need action.
- **Moving Indigo** (`gov`, #4338CA, on `gov-wash`, #E7E5FB): money on its way out.
- **Protection Cyan** (`protection-cyan`, #00C7E2, with `protection-ink`, #00323F): the payment protection band on the home page, nowhere else.
- **Clay** (`clay`, #C9743A): a host's own reservations in the calendar. The "Guest favourite" badge and the testing banner use Dark Clay (`clay-dark`, #A75A28), because white text on Clay is too faint.
- **Rating Gold** (`gold`, #F2A93B): rating stars only.
- **Brick** (`danger`, #B3261E, on `danger-wash`, #FDF3F1): errors and destructive actions. On dark surfaces the text becomes #FF9A8F.

### Neutral
- **Ink** (`ink`, #1A1A1A): headings, labels and key figures.
- **Body** (`body`, #3F3F3F): ordinary text.
- **Muted** (`muted`, #6A6A6A): supporting text (5.4:1 on white, 4.8:1 on Sand).
- **Hairline** (`line`, #E4E0D8): borders and dividers.
- **Sand** (`shell`, #F4F1EA): hover states and quiet panels.
- **Night Surface** (`night-surface`, #121E19): the dark theme's page and cards. A border, not a fill, separates them.
- **Night** (`night`, #0B1512) and **Night Line** (`night-line`, #24382E): the dark theme's header and its borders.

### Named Rules
**The Dark-On-Green Rule.** Text on Hill Green is always Night Leaf, never white. White on it is only 2.4:1.

**The Neutral Money Rule.** A held payment is amber and a moving payment is indigo. Green is only for money that has reached the host, and red is only for a hold or a failure.

**The One Green Button Rule.** Aim for one main green button in each view. Other actions are outline or quiet.

## Typography

**Display Font:** Figtree (with system-ui, sans-serif)
**Body Font:** Figtree (with system-ui, sans-serif)

One rounded, friendly sans serif does every job. Hierarchy comes from weight and size. Only the largest headings use tighter letter spacing.

### Hierarchy
- **Display** (800, 2rem, -0.03em): opening headings on main pages. Banner headings go up to 38px.
- **Headline** (700, 26px): the page title inside the site.
- **Title** (700, 1.125rem): section headings and card headings.
- **Body** (400, 0.875rem): most text. Introductions use 15px with relaxed line height, kept to about 60 characters a line.
- **Label** (700, 0.75rem): the name above a form field.
- **Eyebrow** (700, 11px, 0.14em, uppercase): the small green line above the home page heading.

On phones, every main heading is 1.5rem.

### Named Rules
**The Lined-Up Numbers Rule.** Prices, dates, codes and counts use equal-width digits (the `num` class), so columns line up.

## Layout

Content sits in a centred column up to 1280px wide. Side gaps are 1rem on phones, 1.5rem from 640px and 2.5rem from 1024px. Forms and reading pages use a narrower column, usually 672px or 768px.

Stays show one to a row on phones, two from 640px, three from 1024px and four from 1280px, with 1.5rem between columns and 2.5rem between rows. Inside cards, the padding is 1.25rem or 1.5rem and items sit 0.75rem to 1rem apart.

Banners and coloured bands run to the edge of the content column. The page never scrolls sideways, and controls are at least 44px tall on touch screens.

## Elevation & Depth

Flat and calm at rest. A thin sand border separates things, and the shadow on a card is barely visible. Depth is a response to the user: buttons rise 1px and stay cards rise 4px on hover.

### Shadow Vocabulary
- **Card rest** (`0 1px 2px rgba(14,54,38,.04)`): cards.
- **Pill** (`0 1px 2px rgba(14,54,38,.08), 0 4px 12px rgba(14,54,38,.06)`): small controls that sit over photos.
- **Panel** (`0 8px 24px rgba(14,54,38,.10)`): the search bar and open menus.
- **Stay hover** (`0 12px 28px rgba(14,54,38,.16)`): the photo of a stay card on hover.
- **Glow** (`0 6px 18px rgba(22,192,71,.35)`): the main button on hover.

### Named Rules
**The Lift-On-Touch Rule.** Nothing floats at rest unless it covers something else. In the light theme, shadows are tinted green, never plain black.

## Shapes

Corners are soft and grow with the object: fields 0.5rem, buttons 0.625rem, message boxes 0.75rem, cards and photos 0.875rem, large panels 1rem. Full rounding is for menu links, badges, avatars, round icon buttons and the wide search bar.

Borders are 1px in Hairline. The category strip marks the current choice with a 3px green underline. Icons are simple single-colour shapes on a 24-unit grid.

## Components

### Buttons
Friendly and solid, with a small lift.
- **Shape:** softly rounded (0.625rem), 600 weight, 0.9375rem text, 0.75rem by 1.25rem padding.
- **Primary:** a gentle vertical green gradient (#1ACB4E to #13A93E) around Hill Green, with Night Leaf text. On hover it deepens (#16C047 to #0F8F34), rises 1px and glows.
- **Outline:** white with a #CFCABF border. On hover the fill is Sand and the border is Pine.
- **Quiet:** no border, fully rounded, used in the header. On hover it has a Sand fill and Deep Leaf text.
- **Danger:** white with a Hairline border and Brick text. On hover the fill is `danger-wash`.
- **Press and focus:** pressing moves the button down 1px. Keyboard focus shows a 2px outline, 2px away: near black (#222) in light, pale green-white (#E9F1EB) in dark.

### Badges
Small, fully rounded and calm (0.75rem, 600 weight, 0.25rem by 0.625rem padding). Payment badges always show words as well as colour: "Protected by UrbanBNB" in amber, "Paying out" in indigo, "Released to host" in green, "On hold" in red.

### Cards / Containers
- **Corner Style:** 0.875rem.
- **Background:** white in light, Night Surface in dark.
- **Border:** 1px Hairline.
- **Shadow Strategy:** Card rest only.
- **Internal Padding:** 1.25rem or 1.5rem.

### Inputs / Fields
- **Style:** full width, white, 1px Hairline border, 0.5rem corners, 0.9375rem text, with a bold 0.75rem label above.
- **Focus:** the border turns Pine with a soft 3px green ring.
- **Error:** messages gather in a Brick box at the top of the page.

### Navigation
A header that stays at the top, translucent white with a blur and a Hairline below. Links are rounded pills in 0.875rem, 600 weight. The current page has a Morning Mist fill. Below 768px the links move into the round account menu.

### Stay Card
The signature piece. A square photo with 0.875rem corners and no frame, a save button at top right and the green "UrbanBNB Protection" badge at bottom left. The place, rating, title and price sit below on the page itself. On hover the card rises 4px and the photo slowly zooms to 1.045.

### Payment Thread
A vertical line of steps showing where the money is. Finished steps are filled Hill Green. The current step is Held Amber with a pale ring. Later steps are empty circles.

### Skeletons
A light shimmer fills photo and map boxes until they load. It stays still for people who ask for reduced motion.

## Do's and Don'ts

### Do:
- **Do** put Night Leaf (#04280F) text on Hill Green (#16C047).
- **Do** use Deep Leaf (#0B6B28) when text on white needs to be green.
- **Do** use `vault` amber for money being held and `gov` indigo for money on its way out.
- **Do** say what happens to the guest's money in plain words beside the button that affects it.
- **Do** check every new page in both light and dark, because dark colours are set in one place in the main layout.
- **Do** keep movement short (0.18s to 0.25s; the photo zoom is 0.6s) and turn it off for people who ask for reduced motion.

### Don't:
- **Don't** make it look like a copy of Airbnb: no pink-red accents or look-alike layouts.
- **Don't** make it a pushy discount site: no countdown timers, flashing offers or "only 1 left" pressure.
- **Don't** make it a cold bank app: no corporate blue look or financial jargon.
- **Don't** make it a luxury hotel brand: no black and gold, thin serif fonts or exclusive tone.
- **Don't** put white text on Hill Green, or use Hill Green for text on white. Both are only 2.4:1.
- **Don't** use Rating Gold for anything except stars, or Clay for anything people can click by mistake.
- **Don't** give cards a heavy shadow at rest.
- **Don't** add a new colour when one above already does the job.
