# Brand and interface

**Idea:** you judge plywood by its edge. The logo, the homepage and the size picker all show sheets edge-on, with thicknesses drawn to one scale.

**Logo:** a K. The stem is a stack of plies; the arms are two cut boards. In code it is `Mark` in `frontend/components/art.tsx`. On dark backgrounds use the light version. Keep clear space of one stem width around it.

| Colour | Hex | Use |
|---|---|---|
| Forest | `#173F35` | Main buttons, header strip, links |
| Deep forest | `#0F2C25` | Footer, admin menu |
| Walnut | `#80563B` | Discounts, focus outline |
| Gold | `#C5A46D` | Small accents, never text on white |
| Paper | `#F8F7F3` | Page background |
| Sand | `#EFEBE1` | Behind products and feature areas |
| Ink | `#252525` | Text |

Charts use `#00785A` and `#D08A1E`, checked for colour-blind separation.

**Type:** Anek, by the Indian foundry Ek Type, in Latin, Devanagari and Gurmukhi, so the three languages match. Headings are narrower and semi-bold. Indian scripts get extra line height.

**Layout:** left-aligned, 1240 px wide at most, square corners (3 px), thin lines instead of shadows. Breakpoints: 640, 768, 1024, 1280 px. Spacing follows Tailwind's 4 px scale.

**Components:** `components/bits.tsx` (product card, fields, messages), `components/admin/kit.tsx` (lists, forms, dialogs), classes in `app/globals.css` (`btn`, `field`, `panel`, `table`).

**Words:** plain and specific. A button says what it does. Errors say what to do next.

**Customer journey:** choose by thickness, category or search → pick size → cart → one-page checkout → order page that also tracks, cancels, returns and downloads the invoice.
