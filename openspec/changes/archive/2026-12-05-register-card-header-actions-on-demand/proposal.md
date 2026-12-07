# Register and schema cards mount their header action menu on demand

## What was wrong

After `register-card-row-actions-on-demand` the schema rows of a register card
no longer mount an action menu each, but every card still mounted its header
menu (`NcActions`, primary, with up to seven action buttons) during the first
render, although none of them is open. The Registers page shows one card per
register and the Schemas page one card per schema, so a page of cards mounted
one closed menu (popover, trigger button and its action vnodes) per card before
the cards could paint.

## What changes

- Until the card is pointed at or focus enters it, its header shows a stand-in:
  the same primary button the menu draws as its trigger (dots icon, "Actions",
  `aria-haspopup="menu"`). The card then mounts the header menu together with
  the schema-row menus, before the click lands.
- Keyboard focus that enters the card on a stand-in (the header stand-in is the
  card's first tab stop) moves on to the real trigger that replaces it, so a
  Tab never drops focus.
- A stand-in activated without that (assistive technology, a scripted click)
  mounts the menus and opens and focuses the header menu.
- Every action in the menu is unchanged.

## Out of scope

- Rendering the cards themselves in fewer components.
