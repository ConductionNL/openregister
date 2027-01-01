# Design: kvk-set-carries-bag-addresses

- BAG identifications use Amersfoort's municipality code 0307 with the BAG
  object-type digits (20 nummeraanduiding, 01 verblijfsobject, 10 pand). The
  numbers are invented; streets are fictional streets in a real city, as the rest
  of the set.
- Rows are literal (no cast placeholders): the BAG and the other businesses are
  background data, not cast members, so no app creates contacts or accounts for
  them.
- The other businesses reference the address the way every KVK branch does:
  `adressen[].postcode` + `adressen[].huisnummer` on the `vestiging` schema. A
  reverse lookup by those two properties finds them.
- The bakery itself has no KVK row: it is registered by the live case HR-2026-0412.
