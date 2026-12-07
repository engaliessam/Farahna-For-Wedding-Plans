# Farahna — Brand & Design Tokens

The official Farahna identity is the **"soft romantic blush"** system. This is the
single source of truth, mirrored in the running app (`frontend/src/assets/tokens.css`),
the pitch deck, and the architecture diagram.

> Note: earlier deliverable documents (Deliverable 1, ERD, etc.) were authored in
> the original **burgundy** palette (`#8A2846` + gold `#C9A227`). Those values are
> superseded by the blush palette below.

## Colour

| Token | Hex | Use |
|-------|-----|-----|
| Accent (primary) | `#D8859B` | fills, active chips, badges, rings |
| Accent deep | `#B4607C` | primary buttons, links, headings accents |
| Accent deepest | `#8E3B58` | hero/section backgrounds, strong emphasis |
| Accent tint | `#F6DDE2` | soft section / chip backgrounds |
| Accent wash | `#FCF1F4` | lightest surfaces |
| Gold | `#C2A14D` | ratings, "Popular", premium accents |
| Ink 900 | `#3A2B30` | headings |
| Ink 700 | `#4A373D` | body |
| Ink 500 | `#6F5B61` | muted / secondary text |
| Ink 300 | `#9A8A8F` | placeholders, hints |
| Line | `#ECDFE2` | borders, hairlines |
| Surface | `#FFFFFF` | cards |
| Background | `#FCF7F6` | page background |

Semantic: success `#1F7A54`, warning `#9A6A1E`, danger `#B3261E`, info `#2A6F97`.

Card placeholder tints (decorative): blush, sand, mauve, sage, rose gradients.

## Typography

- **Display / headings:** Cormorant Garamond (elegant high-contrast serif), weight 500–600.
- **Body / UI:** Plus Jakarta Sans.
- **Arabic:** Amiri (display) + IBM Plex Sans Arabic (body), full RTL.

## Shape & depth

- Radii: sm `13px`, md `16px`, lg `20px`, xl `26px`, pill `999px`.
- Elevation: soft, rose-tinted shadows (e.g. `0 6px 18px rgba(150,90,105,.10)`).

## What's aligned

- ✅ Running app — `tokens.css` (drives every component via Tailwind).
- ✅ Pitch deck — `Farahna_Pitch_Deck.pptx` (regenerated in blush).
- ✅ Architecture diagram — regenerated in blush.
- ⏳ Figma file + the 7 deliverable PDFs still show burgundy in their design-system
  sections (regenerate when convenient; content is otherwise current).
