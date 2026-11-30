# KVK procedures as dossiq case types: research for the KvK demo

Lane R, read 30 Nov 2026. English text with the Dutch terms kept. One section per procedure, each with what a case-type
designer needs. Anything not confirmed on a source is marked **UNVERIFIED**. Legal citations are taken from the
consolidated texts in the official BWB repository (see Sources).

Abbreviations: **Hrw** = Handelsregisterwet 2007 (BWBR0021777, version 2025-07-16). **Hrb** = Handelsregisterbesluit 2008
(BWBR0024067, version 2026-10-24). **BW2** = Burgerlijk Wetboek Boek 2. **WED** = Wet op de economische delicten.
**Awb** = Algemene wet bestuursrecht. **CBb** = College van Beroep voor het bedrijfsleven.

---

## 0. Summary table

| # | Procedure (NL) | English gloss | Started by | Channel | Fee (2026) | Legal deadline | Awb besluit / bezwaar |
|---|---|---|---|---|---|---|---|
| P01 | Inschrijven eenmanszaak | Register a sole proprietorship | Ondernemer (owner only) | Online form (DigiD), then afspraak op kantoor | €85,15 inschrijfvergoeding | 1 week before to 1 week after start (Hrw 20 lid 1) | Refusal is a besluit (Hrb 5); bezwaar 6 wk |
| P02 | Inschrijven vof / maatschap / cv | Register a partnership | Vennoten / maten / beherend vennoten | Online + afspraak (natural persons); post when all partners are organisations | €85,15 | 1 week before to 1 week after start | As P01 |
| P03 | Inschrijven bv / nv (incl. bv i.o.) | Register a private / public limited company | Notaris (usually) | Notary submits; form 7 for "in oprichting" | €85,15 | Within 1 week after incorporation (Hrw 20 lid 1) | As P01 |
| P04 | Inschrijven stichting / vereniging / vve | Register a foundation / association / owners' association | Notaris; bestuurder for a vereniging with beperkte rechtsbevoegdheid | Notary; or forms by post / afspraak | €85,15 | Within 1 week after incorporation | As P01 |
| P05 | Inschrijven buitenlandse rechtspersoon / niet-ingezetene | Register a foreign entity's Dutch branch, or a sole trader living abroad | Bestuurder, beheerder/gevolmachtigde, or Dutch notaris | Form 6 (+9, 10, 11, 13) by post or afspraak | €85,15 | As P01/P03 | As P01 |
| P06 | Nevenvestiging inschrijven | Add a branch | Ondernemer / bestuurder | Online or form 9 / 9a | Free (UNVERIFIED for this case) | 1 week (Hrw 20 lid 2) | As P07 |
| P07 | Wijziging ondernemings-/vestigingsgegevens | Report a change of address, trade name, activities (SBI) | Ondernemer / bestuurder | Mijn KVK (DigiD / European login); form 14 / 18 by post | Free | Within 1 week of the change (Hrw 20 lid 2) | Refusal is a besluit |
| P08 | Functionaris / gevolmachtigde inschrijven, wijzigen, uitschrijven | Register or change officers and proxies | Rechtspersoon / ondernemer | Mijn KVK; new officer often must legitimise at office; forms 11, 13, 16 | Free | 1 week (Hrw 20 lid 2) | As P07 |
| P09 | Voortzetting / overname / rechtsvormwijziging | Continuation, takeover, change of legal form | Ondernemer / notaris | Afspraak or notary | €85,15 (new KVK-nummer) | 1 week | As P01 |
| P10 | Uitschrijven eenmanszaak / samenwerkingsverband | Deregister a sole proprietorship / partnership | Ondernemer | Mijn KVK (DigiD); form 14 by post | Free | 1 week after stopping (Hrw 20 lid 2) | As P07 |
| P11 | Ontbinden en uitschrijven rechtspersoon (turboliquidatie / vereffening) | Dissolve and deregister a legal entity | Bestuurder / vereffenaar / notaris (vve) | Mijn KVK (bv turbo); form 17a + hulpformulier; 17b after vereffening | Free | Documents within 14 days of dissolution (turbo) | As P07 |
| P12 | UBO-opgave (inschrijven, wijzigen, uitschrijven) | Register / change ultimate beneficial owners | Bestuurder; notaris at incorporation | Online UBO-opgave or post; uitschrijven via Mijn KVK | Free (UNVERIFIED: no fee seen) | Within 7 days of a change; no extension possible | Handhaving by Minister van Financiën (Hrw 47a/47b) |
| P13 | Deponeren jaarrekening | File the annual accounts | Bestuur of the rechtspersoon | SBR / Digipoort (micro, small, medium); SBR or e-mail (large) | Free (UNVERIFIED) | 8 days after vaststelling, at latest 12 months after year-end (BW2 394) | Late filing is an economic offence (WED), prosecuted by OM, not a KVK besluit |
| P14 | Uittreksel (gewaarmerkt) aanvragen | Order a (certified) register extract | Anyone | kvk.nl webshop (iDEAL / creditcard), Mijn KVK, office | €2,95 / €9,60 / €19,20 | None | Not a besluit (product) |
| P15 | Afschermen bezoekadres | Shield the visiting address from public view | Ondernemer / rechtspersoon | Mijn KVK (eenmanszaak); intake form by e-mail (threat); convenant form | Free (UNVERIFIED) | Urgent: usually within 1 working day | Decision on a request: besluit (UNVERIFIED as such) |
| P16 | Terugmelding / gegeven in onderzoek / correctieverzoek | Report incorrect data; KVK investigation; correction | Bestuursorgaan (Digimelding), public (online form), the company itself, AVG request | Digimelding; online form; mutatiesignalen@kvk.nl | Free | KVK places "in onderzoek" within a ministerial term | Decision on change is a besluit (Hrw 35) |
| P17 | Bezwaar en beroep | Objection and appeal against a KVK decision | Belanghebbende | Written bezwaarschrift to KVK; beroep at CBb | Free at KVK; griffierecht at CBb (UNVERIFIED amount) | 6 weeks after bekendmaking | It is the remedy itself |
| P18 | Deregistratie (ambtshalve doorhaling) | Ex officio removal of an inactive business | KVK ambtshalve (Belastingdienst data match) | Letter; 4 weeks to respond | Free | 4-week response window | Besluit; bezwaar possible |
| P19 | Ambtshalve ontbinding rechtspersoon | Ex officio dissolution of a dormant legal entity | KVK ambtshalve | Aangetekende brief + Staatscourant | Free | 8 weeks after voornemen (BW2 19a lid 4) | Beschikking; beroep CBb (BW2 19a lid 8) |
| P20 | Uitschrijving terugdraaien | Reverse a deregistration | Ondernemer | Form 18 + proof | Free; else new inschrijving €85,15 | Within 6 weeks of the confirmation letter | Refusal: besluit |
| P21 | Handhaving UBO-register (last onder dwangsom / bestuurlijke boete) | Enforcement of UBO duties | Minister van Financiën (not KVK) | Separate enforcement track | Fine up to 4th category | n/a | Besluit; bezwaar at the Minister |
| P22 | Bestuursverbod registreren | Register a director disqualification | Griffier of the court | Court to KVK | Free | "Met bekwame spoed" (Hrw 29 lid 2) | Registration follows a judgment |
| P23 | LEI aanvragen / verlengen | Legal Entity Identifier | Rechtspersoon | Online | €80,00 first / €49,20 per year | Yearly renewal | Product, not a besluit (UNVERIFIED) |

Reference only (not a case type): **KVK-nummer, vestigingsnummer, RSIN** (section 24).

---

## 1. Cross-cutting facts (apply to every case type)

- **Inschrijfvergoeding 2026: €85,15**, once per new registration, also when a voortzetting, overname, splitsing or
  fusie produces a new KVK-nummer. Billed afterwards: e-mail from factuur@kvk.nl (office), e-mail or post (notary route),
  post (paper forms). Tax-deductible. Legal basis Hrw 49; payable without a beschikking (Hrw 49 lid 4).
  Source: kvk.nl/inschrijven/inschrijfvergoeding (page updated 11 June 2026) and the Tarievenoverzicht per 1 januari 2026.
- **Changes and deregistration are free** (kvk.nl wijzigen / uitschrijven pages).
- **Deadlines (Hrw 20):** first registration of an onderneming within the two weeks running from one week before to one
  week after the start of business; first registration of a rechtspersoon within one week after the fact that triggers
  the duty (e.g. incorporation); every other opgave at the latest one week after the fact. The duty ends once someone
  else entitled has filed, or once KVK itself has registered the change (Hrw 20 lid 3).
- **No lex silencio positivo:** Awb paragraph 4.1.3.3 does not apply to an opgave (Hrw 20 lid 5). A silent KVK does
  not register anything by default.
- **What KVK checks (Hrb 4):** whether the opgave comes from someone entitled to file and whether it is correct. KVK may
  ask for further evidence (Hrb 4 lid 2). Once satisfied, it registers "onverwijld" (Hrb 4 lid 3).
- **Refusal grounds (Hrb 5):** KVK **must** refuse if it is not convinced the filer is entitled (lid 1). It **may** refuse
  if the opgave conflicts with the law, public order or morals; is internally inconsistent or incomplete; conflicts with
  data already registered or with another basisregister (BRP, BAG); or KVK has gerede twijfel (lid 2). Before refusing,
  KVK lets the filer supplement or change the opgave (lid 3). These grounds are the natural "beoordeling" checklist.
- **Personal data** comes from the BRP (Hrb 43), at most 72 hours behind (Hrb 44). Addresses must match BAG and BRP,
  or KVK cannot record them (kvk.nl form 14 guidance).
- **Duty to file and penalty:** filing duty lies with the owner, or each bestuurder of a rechtspersoon (Hrw 18). Not
  filing breaches Hrw 47, which is listed in WED art. 1 as an economic offence (prosecution by the OM, not by KVK).
- **Derdenwerking (Hrw 25):** a fact that must be registered cannot be invoked against unaware third parties until it is
  registered, and a registered party cannot invoke incorrectness of its own registration against third parties. This is
  why "datum ingang" and "datum inschrijving" must be separate fields in every case type.
- **Future effective date:** changes and deregistrations may be filed with a future ingangsdatum; they show in the
  register only from that date. Not for the UBO register.
- **Confirmation:** letter by post, plus e-mail for online filings; digital letters land in the Berichtenbox voor
  bedrijven. Status is trackable in Mijn KVK.
- **Belastingdienst:** KVK forwards registrations and deregistrations; the Belastingdienst writes within two weeks of
  the start date.
- **Processing times:** KVK publishes "actuele verwerkingstijden"; no fixed SLA in the sources. **UNVERIFIED** demo values:
  online change 2 working days (one search snippet said this for digital submissions), post 10 working days (the
  turboliquidatie page said post takes "at least 10 days").

### Suggested generic status model (KVK runs every opgave this way)

`ontvangen` → `in behandeling` (controle bevoegdheid en juistheid, Hrb 4) → optional `aanvullende informatie gevraagd`
(Hrb 4 lid 2 / Hrb 5 lid 3, clock paused) → `beoordeeld` → `ingeschreven` / `gewijzigd` / `uitgeschreven` **or**
`geweigerd` (Hrb 5, besluit with bezwaarclausule) → `bevestigd` (letter + e-mail) → `afgesloten`.
Extra branches: `afspraak gepland` and `identiteit vastgesteld` for counter procedures; `in onderzoek` for P16/P18/P19.

---

## P01. Inschrijven eenmanszaak (register a sole proprietorship)

- **Started by:** the owner only. Accountants or family may help but may not register on the owner's behalf. One person
  can have only one eenmanszaak (more trade names and activities are allowed; another address is a nevenvestiging).
- **Channel:** online inschrijfformulier (about 15 minutes) with DigiD, then an online booked **afspraak at any KVK
  office** to finalise. Sometimes completed fully digitally without an appointment (criteria not published: UNVERIFIED).
  Waddeneilanden residents may send documents by post instead of visiting.
- **Documents and data:** valid ID (from KVK's list of accepted documents); forms and evidence listed in the confirmation
  e-mail after booking; start date; trade name(s); activities (SBI is derived from the description: UNVERIFIED as a
  separate field the user picks); visiting address (or choose "afschermen bezoekadres", see P15); postal address.
  Living abroad: BSN via RNI registration to get DigiD; for a foreign home address used as visiting address in a border
  area, an original foreign population-register extract no older than two months (Dutch, English, French or German, or a
  certified translation; legalised outside the EU), plus a copy of the lease or usage agreement for the Dutch address.
- **Identity verification:** DigiD to start, book, change or cancel; ID check in person at the appointment.
- **Fee:** €85,15, invoiced by e-mail.
- **Deadlines:** register from one week before to one week after the start date (Hrw 20 lid 1). Appointments bookable
  up to eight weeks ahead; an early visit is possible up to three months before the start date.
- **Process as KVK runs it:** online form prepared ("lopende inschrijving") → appointment booked → registratiemedewerker
  checks ID and data at the counter, corrects errors on the spot → registration → KVK-nummer issued **at the appointment**
  if inside the one-week window, otherwise by post in the week of the start date (or on the takeover date) → invoice →
  data forwarded to Belastingdienst.
- **Outcomes:** ingeschreven (KVK-nummer + vestigingsnummer); geweigerd (Hrb 5); not required (hobby with little income:
  KVK advises no registration is needed).
- **Awb:** refusal is a besluit, bezwaar within 6 weeks (P17). Whether the registration itself is a besluit: UNVERIFIED.
- **Roles:** registratiemedewerker (front office, afspraak), backoffice registratie for exceptions.
- **Statuses:** voorbereid, afspraak gepland, identiteit vastgesteld, ingeschreven (nummer uitgereikt / per post),
  geweigerd.

## P02. Inschrijven vof / maatschap / cv (register a partnership)

- **Started by:** a vennoot logs in with DigiD and becomes KVK's contactpersoon. CV: only the beherend vennoten act;
  commanditaire (silent) partners need not attend.
- **Channel:** online form + afspraak. **Every vennoot who is a natural person must attend with valid ID.** If all
  partners (or all managing partners of a cv) are organisations, registration may be done entirely by post with forms.
- **Documents and data:** BSN of each natural-person vennoot; name or KVK-nummer of each organisation vennoot; ID of all
  attendees; forms listed in the booking e-mail; the vof-contract is not mandatory but recommended (bring it or post it);
  **UBO data are required: the medewerker registers the UBOs at the appointment, and the registration cannot be
  completed without them.** Foreign home address: same extra documents as P01.
- **Identity:** DigiD for the initiator; ID check of all natural-person partners at the counter.
- **Fee:** €85,15. **Deadline:** as P01.
- **Process:** as P01, plus UBO registration in the same visit.
- **Outcomes / Awb / roles:** as P01.
- **Design note:** a multi-party case: one zaak with N betrokkenen (vennoten), each with an "identiteit vastgesteld"
  checkbox; completion blocked until all are checked and UBO data exist.

## P03. Inschrijven bv / nv via notaris (register a limited company)

- **Started by:** the notaris, who prepares the oprichtingsakte (with statuten) and normally registers the bv and its
  UBOs in the Handelsregister. Founders need not visit KVK. Incorporation can be done fully digitally with the notary
  (audio-video).
- **Channel:** notary submission. The notary's digital filing route is **UNVERIFIED** (not described on the pages read).
- **Bv / nv in oprichting (i.o.):** form 7 lets founders register before the deed is signed, which yields a KVK-nummer;
  UBO reporting is mandatory there too and KVK cannot register without it.
- **Documents and data:** oprichtingsakte with statuten; aandeelhoudersregister; bestuurders (form 11 for officers);
  UBO data with ID copy and supporting documents (see P12); addresses.
- **Fee:** €85,15 (invoice by e-mail or post, as the notary specifies); notary costs €500 to €1.500 (kvk.nl).
- **Deadline:** within one week after incorporation (Hrw 20 lid 1, second sentence).
- **Process:** notary files → KVK checks bevoegdheid (notary) and juistheid → registration of rechtspersoon, onderneming,
  vestiging, functionarissen and UBOs → letter with KVK-nummer to the postal address → invoice → Belastingdienst writes
  within two weeks (btw-id / OB-nummer where applicable). An RSIN is issued (section 24).
- **Outcomes / Awb:** as P01. **Roles:** registratiemedewerker backoffice (notarisdesk: UNVERIFIED name).

## P04. Inschrijven stichting, vereniging, vve

- **Stichting, vereniging met volledige rechtsbevoegdheid, coöperatie / owm, Europese rechtsvorm:** set up by notarial
  deed; the notary usually registers; no KVK visit.
- **Vve:** after the notarial deed, either the notary registers it or the board posts the documents to KVK.
- **Vereniging met beperkte rechtsbevoegdheid** (no notarial deed): registration is optional (Hrw 6 lid 2) but reduces
  board members' personal liability. A bestuurder files: **with an onderneming** online forms + afspraak; **without** an
  onderneming forms and evidence by post.
- **UBO:** stichting and vereniging must register UBOs (Hrw 15a); a vve and "overige privaatrechtelijke rechtspersonen"
  are exempt (Hrw 15a lid 1). Bestuur changes go first to the Handelsregister and then to the UBO register, both within
  one week.
- **Fee:** €85,15. **Deadline:** one week after incorporation. **Awb / roles:** as P01.

## P05. Inschrijven buitenlandse rechtspersoon / vennootschap, niet-ingezetene, onderneming zonder vestiging in NL

- **Legal basis:** Hrw 5 sub d (foreign legal entity with a main or branch establishment in NL); Hrb 11a (an onderneming
  without a Dutch establishment may register if its Dutch activities would on their own qualify as an onderneming; the
  address where the owner is physically reachable is recorded).
- **Started by:** a bestuurder of the foreign entity; the beheerder or gevolmachtigde of the Dutch branch (who must also
  be registered, with a Dutch power of attorney signed by the bestuurder(s)); or a Dutch notaris. If a notary signs form 6
  and sends the documents, the client needs to do nothing.
- **Channel:** form 6 by post, or afspraak at a KVK office (a natural-person signer must visit). Forms in Dutch; English
  versions are a help only.
- **Documents:** form 6; signer's ID (or certified copy with photo made unrecognisable); **certified copy of the foreign
  registration (e.g. foreign chamber extract) no older than one month**; certified copy of the deed of incorporation and
  statuten; translations if not in Dutch, English, German or French (originals also required). Certified = stamped and
  signed by a notary, lawyer or competent authority (ministry, municipality, embassy). Apostille / legalisation is not
  mentioned on the form-6 page (UNVERIFIED for non-EU documents; the functionaris page does require legalised ID and
  address extracts for non-EU residents).
- **Linked forms:** 9 (each additional Dutch vestiging), 10 (partners of a foreign partnership), 11 (officers of the
  foreign entity), 13 (gevolmachtigde / handelsagent); 14, 17 or 17a for a takeover from a previous owner.
- **Officer abroad outside the EU:** KVK needs a foreign population-register extract.
- **Niet-ingezetene eenmanszaak:** as P01 with the foreign-address extras.
- **Fee:** €85,15 (fee page covers every first registration; not repeated on the form-6 page). **Awb / roles:** as P01;
  likely handled by a specialist backoffice desk (UNVERIFIED).

## P06. Nevenvestiging inschrijven (add a branch)

- **When:** the same onderneming operates from another address. An eenmanszaak cannot open a second eenmanszaak; it adds a
  nevenvestiging.
- **Forms:** form 9 (vestiging van een onderneming), 9a (vestiging of a vereniging, stichting or publiekrechtelijke
  rechtspersoon without onderneming). Online route via Mijn KVK: UNVERIFIED.
- **Result:** a new 12-digit vestigingsnummer; the KVK-nummer stays the same.
- **Fee:** none found for adding a vestiging (UNVERIFIED). **Deadline:** one week (Hrw 20 lid 2).

## P07. Wijziging doorgeven: adres, handelsnaam, activiteiten (SBI)

- **Started by:** ondernemer or a bestuurder entitled to file.
- **Channel:** Mijn KVK with DigiD or European login (address, trade name and activity changes). By post: form 14
  (wijziging ondernemings- en vestigingsgegevens); form 18 (aanvullen of wijzigen, also used to order multiple trade
  names: the first-listed name tops the uittreksel).
- **Rules:** address must already be correct in BAG and BRP, or KVK cannot record it ("send form 14 only once BAG and
  BRP are correct"). Future ingangsdatum allowed.
- **Fee:** free. **Deadline:** within one week of the change (Hrw 20 lid 2).
- **Process:** submit → automatic and manual checks (Hrb 4, BAG/BRP match) → wijziging ingeschreven → confirmation
  letter and e-mail; or aanvullende informatie / geweigerd (Hrb 5).
- **Outcomes:** gewijzigd; geweigerd; doorgestuurd to another register's beheerder if the error sits in BAG/BRP (Hrb 45
  lid 4 logic, UNVERIFIED for self-reported changes).
- **Roles:** mostly straight-through; registratiemedewerker backoffice for exceptions.

## P08. Functionaris en gevolmachtigde inschrijven, wijzigen of uitschrijven

- **Scope:** bestuurders, commissarissen, vennoten, gevolmachtigden and other functionarissen.
- **Channel:** change or remove an officer in Mijn KVK (DigiD / European login). A **new** officer is registered through
  the online "nieuwe functionaris" route, which shows whether the person must visit a KVK office and which documents are
  needed. Paper forms: 11 (functionarissen van een rechtspersoon), 13 (gevolmachtigde / handelsagent), 16 (wijziging of
  uitschrijving functionarissen).
- **Identity:** the new officer usually visits an office by appointment with a printout and valid ID. **Exempt:** a legal
  entity as officer; a vereffenaar who is already bestuurder; the sole shareholder; a holder of partly paid shares; a
  commissaris; officers of a vereniging or stichting without onderneming, or of a vve.
- **Officers abroad:** legalised copy of valid ID (notary, consulate, embassy or municipality); population-register
  extract no older than two months (EU: multilingual standard form if needed; non-EU: usually legalised, sworn
  translation, also legalised unless translated in NL). Scanned signature accepted.
- **Fee:** free. **Deadline:** one week (Hrw 20 lid 2; KVK states "binnen een week").
- **Linked case:** a new officer who is also a UBO needs a separate UBO-opgave (P12).
- **Also:** a court-ordered bestuursverbod leads KVK to remove the director at once (Hrw 29, see P22).

## P09. Voortzetting, overname, rechtsvormwijziging (other common procedure)

- **Examples on kvk.nl:** eenmanszaak → bv/nv, vof → bv/nv, bv → eenmanszaak, maatschap → eenmanszaak; takeover of an
  existing business.
- **Mechanics:** a new KVK-nummer arises, so the inschrijfvergoeding €85,15 is due. The new number is sent on the
  takeover date. Address shielding of an eenmanszaak lapses on a change of legal form unless requested again with it.
  The previous owner files form 14, 17 or 17a.
- **Channel:** afspraak (natural-person forms) or notary (when a rechtspersoon is created).
- **Design note:** a compound case: one uitschrijving-deelzaak and one inschrijving-deelzaak with a shared ingangsdatum.

## P10. Uitschrijven eenmanszaak of samenwerkingsverband (deregister)

- **Started by:** the owner (eenmanszaak) or the partners.
- **Channel:** Mijn KVK with DigiD or European login: select the eenmanszaak, enter the uitschrijfdatum, sign. Without
  DigiD: form 14 by post, signed, with a copy of ID.
- **Rules:** on the chosen date all activity must have stopped. Deregistration is final; temporary deregistration is not
  possible. Turboliquidatie is not available for an eenmanszaak or vof.
- **Fee:** free. **Deadline:** one week after stopping (Hrw 20 lid 2).
- **Process:** submit → check → uitgeschreven → letter (keep as proof) → KVK informs the Belastingdienst (keep filing tax
  returns until told the final VAT return is due).
- **Reversal:** within six weeks, see P20.

## P11. Ontbinden en uitschrijven rechtspersoon (dissolve and deregister a legal entity)

- **Routes:**
  1. **Turboliquidatie** (no assets left on the dissolution date: no bank balance, receivables, equipment or shares):
     dissolution and deregistration in one filing. **Bv:** online in Mijn KVK with DigiD or European login, only by the
     director designated as bewaarder van boeken en bescheiden; upload scans (pdf/jpg/bmp, max 25 MB each) and explain
     why there were no assets. Usually visible in the register within a few days. **By post:** form 17a + hulpformulier
     turboliquidatie, at least 10 days. Other rechtspersonen: form 17a + hulpformulier.
  2. **Vereffening** (assets remain): dissolve (form 17a), the entity stays "in liquidatie" until the vereffenaars finish,
     then report the end with form 17b by post.
- **Decision-maker:** bv: shareholders decide, directors sign. Stichting: board decides together at a meeting.
  Vereniging: algemene ledenvergadering. Vve: only by notarial deed (send form 17a with a notary-approved copy).
  Dissolution date = decision date or a future date, never a past date. A bewaarder keeps the records for at least seven
  years (the filer of form 17a becomes bewaarder automatically).
- **Documents:** signed ontbindingsbesluit (date, signatures per statuten); balans per decision date; staat van baten en
  lasten for the last financial year. Missing balance or P&L may follow **within 14 days** of the decision (hulpformulier).
  Since November 2023 extra documents must show turboliquidatie was justified (exact list UNVERIFIED). Unfiled annual
  accounts must be deposited first (P13). Holding: deregister the operating company first.
- **After:** KVK deregisters the UBOs, informs the Belastingdienst, sends a confirmation letter. Creditors must be told
  they can request the accounts from KVK.
- **Fee:** free. **Awb:** refusal is a besluit. **Roles:** registratiemedewerker backoffice; juridisch medewerker for
  doubtful turboliquidaties (UNVERIFIED).

## P12. UBO-opgave: inschrijven, wijzigen, uitschrijven (beneficial ownership)

- **Legal basis:** Hrw 15a (data: BSN or foreign TIN; name, birth month and year, country of residence, nationality;
  birth day, place and country, home address; nature and size of the interest in classes). Hrb 35b classes: **>25-50%,
  >50-75%, >75-100%**. Supporting documents deposited (Hrb 35b lid 2): aandeelhoudersregister, statuten,
  certificaathoudersregister, oprichtingsakte, other notarial deed, ledenregister, contract van oprichting,
  Handelsregister registration, organogram, other relevant documents.
- **Who must register:** vennootschappen and other legal entities under Wwft 10a lid 2 registered in the Handelsregister,
  except a vve and overige privaatrechtelijke rechtspersonen (Hrw 15a lid 1). Separate guides per form: G1 bv/nv/SE/SCE,
  G2 stichting, G3 cv/vof/maatschap/EESV/rederij, G4 vereniging/coöperatie/owm, G5 kerkgenootschap.
- **Started by:** someone entitled to make official changes for the organisation; at incorporation the notary, or the
  medewerker at the counter (vof).
- **Channel:** online UBO-opgave (faster) or post. Removing a UBO can be done in Mijn KVK; registering or changing a UBO
  cannot (needs a UBO-opgave). Login method for the opgave (DigiD vs eHerkenning): UNVERIFIED.
- **Documents:** copy of each UBO's ID, **BSN not covered** (KVK compares the BSN entered with the ID copy); evidence of
  nature and size of the interest (above). KVK must re-verify and may not reuse data it already holds.
- **Deadlines:** changes and a person ceasing to be UBO: within **7 days**. **No extension possible**, even in exceptional
  cases. No future effective date for UBO changes.
- **Confirmation:** e-mail receipt (online); e-mail and letter on processing; post filings get a letter to the
  organisation and to every registered UBO.
- **Afscherming UBO data (Hrb 51b):** on request, for persons under police protection (Politiewet 2012 art. 42 lid 1 c)
  and for minors / persons under curatele (lid 2 b, text truncated in extract: UNVERIFIED detail).
- **Access:** UBO data are not public; competent authorities (FIU, etc.) may consult them (Hrw 28 lid 2). Retained up to
  ten years after deregistration (Hrb 51c). Institutions must report discrepancies (Hrw 38a), which triggers P16.
- **Fee:** none found for the opgave (UNVERIFIED). UBO-uittreksel €3,10.
- **Enforcement:** see P21.

## P13. Deponeren jaarrekening (file the annual accounts)

- **Legal basis:** BW2 394: deposit within **8 days after vaststelling**; if not vastgesteld within two months after the
  term for drawing it up, the board deposits the drawn-up accounts marked "nog niet vastgesteld" (lid 2); at the latest
  **12 months after year-end** (lid 3). Exemption by the Minister of EZ (BW2 58/101/210) is deposited instead (lid 5).
- **Term for drawing up:** bv / nv: five months after year-end, extendable by the AV by at most five months (BW2 210 /
  101). Coöperatie (BW2 58) and commercial stichting (BW2 300): six months, extendable by at most four months.
- **Worked calendar-year examples (kvk.nl):** bv without extension: **8 August**; bv with maximum extension:
  **31 December**; bv where all shareholders are directors (signing = vaststelling, BW2 210 lid 5): **8 November**.
- **No extension of the deposit deadline itself.** The duty continues until the entity is dissolved.
- **Channel:** micro and small: SBR (Zelf Deponeren Jaarrekening is no longer available; Digipoort via accounting
  software); medium: SBR; large: SBR or e-mail. From financial year 2025 (from 1 January 2026) all rechtspersonen file
  digitally (kvk.nl/hulp-en-contact/deponeren, via search summary). Legal basis for mandatory digital filing: Hrw 19a.
- **Late filing:** economic offence: BW2 394 lid 3 is listed in WED art. 1; the OM may prosecute and fine. A WED
  overtreding outside art. 1 sub 1 carries at most six months' hechtenis or a 4th-category fine (WED art. 6 lid 1 sub 5);
  **the exact WED sub-category and the current euro amount of the 4th category are UNVERIFIED** (secondary sources cite
  up to €21.750 or higher). In bankruptcy, late filing creates a presumption of mismanagement and personal director
  liability (kvk.nl). One year in default is one of the grounds for ambtshalve ontbinding (P19).
- **KVK's role:** a filing desk, not the enforcer; it receives and publishes. Retention: seven years (BW2 394 lid 6).
- **Design note:** a deadline-driven case with a computed due date (year-end + term + 8 days) and a "te laat" signal that
  can spawn a P19 voornemen after one year. Not an Awb besluit; no bezwaar against the OM fine at KVK.

## P14. Uittreksel / gewaarmerkt uittreksel aanvragen (order an extract)

- **Prices per 1 January 2026 (Tarievenoverzicht, exempt from btw):**
  - Online inzien uittreksel Handelsregister or historie: **€2,95**
  - Digitaal gewaarmerkt uittreksel (download): **€9,60**
  - Papier gewaarmerkt uittreksel: **€19,20**
  - KVK uittreksel UBO-register (online): **€3,10**
  - Gedeponeerd document (download): €3,90; digitaal gewaarmerkt document: €9,60; afschrift offline: €17,25
  - Schriftelijke verklaring of what is registered (offline): €19,20
- **Channel:** kvk.nl search by name, KVK-nummer or address → product → Bestel; no login needed; iDEAL or creditcard;
  anonymous (no invoice). UBO-uittreksel via Mijn KVK, downloadable for 24 hours.
- **Digital certified extract:** pdf by e-mail, qualified electronic seal valid indefinitely; legally equal to paper while
  forwarded digitally; **loses legal validity when printed**. Dutch or partly English.
- **Legal basis:** Hrw 21-22 (anyone may inspect; KVK supplies copies and extracts), Hrw 50 (fees).
- **Design note:** a short self-service case (bestellen → betaald → geleverd), mainly useful as a linked product in the
  other cases. Not a besluit.

## P15. Afschermen bezoekadres en woonadres (privacy shielding)

- **Woonadres:** the address of a natural person cannot be inspected at all (Hrb 51 lid 1), except the address of a
  bewaarder van boeken en bescheiden (lid 2). No request needed.
- **Eenmanszaak bezoekadres:** shielded on request if there is a public postadres (Hrb 51 lid 3). Via Mijn KVK or a tick
  box at registration.
- **Concrete threat (any rechtsvorm):** Hrb 51 lid 5 conditions: a threat that makes shielding necessary for someone's
  safety; the address is not visible via another registration; no public phone number; own steps taken to limit address
  knowledge; a correspondence address is given. Evidence: e.g. a copy of the police report or proof of police
  protection. **Form "Afschermen bij dreiging" (3-page pdf) e-mailed to afschermenadres@kvk.nl, "spoed" in the subject
  for urgent cases. KVK makes the registration invisible, usually within one working day.**
- **Probable threat (profession):** Hrb 51 lid 6, not for a kapitaalvennootschap (bv, nv, SE, SCE: EU law). The
  bezoekadres must equal a functionaris's home address; about 20 convenants with professional bodies (Politie, Douane,
  NOvA, KNB, KBvG and others); form on the convenant page. Ending: requester asks KVK to lift it once the threat ends.
- **Limits:** notaries, lawyers, bailiffs and authorities can still see it; the address stays in the historie.
- **Fee, formal decision term and bezwaar:** not on the pages read (UNVERIFIED). A refusal of a request is by Awb logic a
  besluit (UNVERIFIED as KVK practice).
- **Roles:** privacy / afschermingsteam (UNVERIFIED name), juridisch medewerker for convenant checks.
- **Design note:** a priority flag "spoed" with a 1-working-day target; confidentiality level "zeer geheim" on the case.

## P16. Terugmelding, gegeven in onderzoek, correctieverzoek (report and correct register data)

- **Who reports:** a bestuursorgaan with gerede twijfel **must** report (Hrw 32, via Digimelding); the public via an
  online form (anonymous towards the company); institutions about UBO discrepancies (Hrw 38a); KVK itself when it has
  gerede twijfel (Hrw 38 lid 1); a data subject's AVG art. 16/17 request (rectification/erasure) follows the same route
  (Hrw 38 lid 3).
- **Melding content (Hrb 45):** reporter's number, contact person, relevant numbers, the disputed fact, if possible the
  correct value with evidence, date of report and of discovery. A fact copied from another basisregister (BRP, BAG) is
  forwarded to that register's beheerder **within one working day** (Hrb 45 lid 4, Hrw 33).
- **Process (Hrw 34):** KVK places the aantekening **"in onderzoek"** within a ministerial term (unless it decides
  sooner) → writes to the company asking for evidence (lease, Kadaster proof of ownership, rent statement, income tax
  return, declaration of consent, recent invoices) → company replies to mutatiesignalen@kvk.nl or fixes it in Mijn KVK →
  KVK **decides** on the change (Hrw 34 lid 2) → if changed, written notice to the filer (lid 3); if not, the aantekening
  is removed (lid 4). The reporting bestuursorgaan is told of the decision, any bezwaar and appeal (Hrb 47).
- **Every extract shows** "Voor deze inschrijving is een gegeven in onderzoek" for the affected fact. Bestuursorganen
  may then deviate from the authentic fact (Hrw 30 lid 2).
- **Awb:** the decision under Hrw 34 lid 2 **is a besluit** (Hrw 35). On bezwaar or beroep the aantekening is (re)placed
  until final (Hrw 36).
- **Outcomes:** gegeven gewijzigd (ambtshalve), gegeven gehandhaafd, uitschrijving (sometimes the outcome), doorgestuurd.
- **Roles:** medewerker mutatiesignalen / onderzoeker kwaliteit Handelsregister, juridisch medewerker for the besluit.
- **Timelines:** not published (UNVERIFIED); demo suggestion: 2 weeks for the company to respond.

## P17. Bezwaar en beroep (objection and appeal)

- **Against:** any KVK beschikking, including Handelsregister decisions and failure to decide in time.
- **Step 0:** contact KVK first; often a misunderstanding is fixed without bezwaar.
- **Bezwaar:** written bezwaarschrift to KVK **within six weeks after bekendmaking**. Contents: name and address, KVK-nummer,
  date, description of the decision (copy if possible), grounds, signature. Grounds may follow later (pro-forma). KVK
  model available. KVK re-assesses the information and documents and sends a beslissing op bezwaar.
- **Beroep:** to the **CBb in Den Haag**, six weeks after the beslissing op bezwaar (for Handelsregister decisions).
- **Hoorzitting, decision term, costs:** not on the KVK page. General Awb: hearing in principle required (art. 7:2);
  decision within 6 weeks, 12 with an advisory committee, extendable by 6 (art. 7:10): **UNVERIFIED (from general Awb
  knowledge, not re-read for this file).**
- **Roles:** juridisch medewerker bezwaar; possibly an adviescommissie bezwaarschriften (UNVERIFIED).
- **Statuses:** ontvangen, ontvankelijkheid getoetst, pro-forma (wacht op gronden), hoorzitting gepland, beslissing op
  bezwaar (gegrond / ongegrond / niet-ontvankelijk), beroep ingesteld.
- **Complaints** (not bezwaar) follow Awb titel 9.1 (Hrw 48): a separate klachtbehandeling case type.

## P18. Deregistratie / ambtshalve doorhaling (ex officio removal of inactive businesses)

- **Trigger:** KVK compares registrations with a Belastingdienst file, using a set of criteria to decide who still counts as
  an ondernemer. KVK policy (per CBb 24 Aug 2026, ECLI:NL:CBB:2026:397, voorlopige voorziening): a business inactive for
  more than six months must deregister. Also on tips (e.g. no address: ECLI:NL:CBB:2022:111, deregistration upheld).
- **Applies to:** rechtsvormen without legal personality (eenmanszaak, vof, cv, maatschap) per Ondernemersplein; legal
  entities go via P19.
- **Process:** voornemen letter → **4 weeks** to show activity (income tax returns, recent business bank statements, e-mail
  with KVK-nummer) → no response or insufficient proof: KVK uitschrijving → letter.
- **Awb:** the uitschrijving is a besluit; bezwaar and voorlopige voorziening are used in practice (CBb 2026).
- **Legal basis:** Hrw 40 (KVK keeps the register correct, current and complete), Hrw 34/38 (gerede twijfel).
- **Roles:** handhaving / kwaliteit Handelsregister.
- **Statuses:** geselecteerd, voornemen verzonden, reactie ontvangen, activiteit aangetoond (afgesloten) / doorgehaald.

## P19. Ambtshalve ontbinding rechtspersoon (BW2 19a)

- **Applies to:** nv, bv, coöperatie, owm, and a vereniging or stichting with an onderneming, if **at least two** of:
  (a) for at least a year no bestuurders registered, or every registered bestuurder dead or unreachable at register and
  BRP address; (b) at least a year in default with filing the jaarrekening; (c) at least a year not responding to a
  Belastingdienst reminder to file vennootschapsbelasting; (d) unreachable at the registered address with no change
  filed. A vereniging or stichting without onderneming: (a) and (d).
- **Process:** voornemen by **aangetekende brief** to the entity and registered directors, stating the grounds, and
  recorded in the register; for (a)+(d) also published in the **Staatscourant** → after **8 weeks**, KVK dissolves by
  **beschikking** unless the grounds have gone → beschikking announced to entity and directors (not for a+d) →
  publication in the Staatscourant. If no vereffenaar can be appointed, **KVK acts as vereffenaar**.
- **Remedy:** **beroep at the CBb** (BW2 19a lid 8; KVK records the appeal and its outcome in the register; on annulment,
  a Staatscourant notice). Whether bezwaar comes first: UNVERIFIED.
- **Roles:** handhaving Handelsregister; juridisch medewerker.
- **Statuses:** signaal, voornemen tot ontbinding, wachttermijn (8 weken), ontbonden, voornemen ingetrokken, beroep.

## P20. Uitschrijving terugdraaien (reverse a deregistration)

- **Eenmanszaak:** within **six weeks** of the date on the confirmation letter; proof of uninterrupted activity (invoices or
  order confirmations after the deregistration date, accountant's statement, tax filings); **form 18**. Sufficient: reversed,
  KVK-nummer unchanged. Insufficient: stays deregistered, letter. After six weeks: register anew (new KVK-nummer, new
  btw-id, €85,15). The Belastingdienst is not told of a reversal.
- **Other forms:** contact KVK (no procedure published).

## P21. Handhaving UBO-register: last onder dwangsom en bestuurlijke boete

- **Who enforces:** **the Minister van Financiën, not KVK** (Hrw 47a, 47b). Executing agency: UNVERIFIED (likely Bureau
  Economische Handhaving of the Belastingdienst: UNVERIFIED).
- **Instruments:** last onder dwangsom when the UBO data are not correct and complete (Hrw 47a); bestuurlijke boete up to
  the **4th category** (Hrw 47b lid 2); power to demand information within a reasonable term (Hrw 47c).
- **General register duties:** breach of Hrw 47 (not filing) is a WED economic offence prosecuted by the OM. KVK itself
  has no dwangsom power over ordinary Handelsregister data in the texts read; it uses P16, P18 and P19 instead.
- **Demo framing:** model this as a **signal from KVK to the enforcer** (overdracht handhaving) rather than a KVK case
  type, or label the demo's handhaving team explicitly as fictional.

## P22. Bestuursverbod registreren (other procedure found)

- The court's griffier sends an irrevocable bestuursverbod or civil-court dismissal of a stichting bestuurder to KVK "met
  bekwame spoed"; KVK immediately removes the director (Hrw 29). Data kept per Hrb 41a (name, birth date and place,
  start and end of the ban, the entities, case number); public for its duration. Simple inbound case from a court.

## P23. LEI aanvragen of verlengen (other procedure found)

- Legal Entity Identifier, registered per Hrw 9 sub f. **€80,00** first registration or reopening; **€49,20** yearly
  renewal (Tarievenoverzicht 2026). Can be made inactive (kvk.nl/lei). Product case, yearly renewal deadline.

Other KVK services seen in the tariff list (not Handelsregister case types): in depot houden algemene voorwaarden
€22,45/year, EU-verklaringen €99,75, certificaten van oorsprong €17,70, ATA-carnets €274,00, legalisaties €11,95.

## 24. Reference: KVK-nummer, vestigingsnummer, RSIN

- **KVK-nummer:** 8 digits, identifies the onderneming / rechtspersoon (Hrw 9 sub a). New number on voortzetting,
  overname, splitsing, fusie (fee due).
- **Vestigingsnummer:** 12 digits per vestiging, unrelated to the KVK-nummer. Many verenigingen, stichtingen, vve's and
  some publiekrechtelijke rechtspersonen have none.
- **RSIN:** Rechtspersonen en Samenwerkingsverbanden Informatienummer, issued with registration to every rechtspersoon and
  samenwerkingsverband, **not to an eenmanszaak**; used for data exchange (e.g. Belastingdienst); shown in Mijn KVK and
  on the uittreksel. RSIN is 9 digits (UNVERIFIED on kvk.nl; standard format).
- **Demo rule:** every number below is fictional, 9-prefixed. Never use real KVK numbers or Conduction's own.

---

## 25. KVK staff cast (fictional roles for the demo)

| Role (NL) | English | Handles | Demo persona (fictional) |
|---|---|---|---|
| Registratiemedewerker frontoffice | Registration officer, counter | P01, P02, P05 appointments, ID checks, UBO entry at counter | Sanne Verhoeven |
| Registratiemedewerker backoffice | Registration officer, back office | Notary filings P03/P04, post forms, P07-P11, P20 | Yusuf Demir |
| Medewerker UBO-register | UBO register officer | P12, UBO discrepancy reports, UBO afscherming | Ilse Brouwer |
| Medewerker kwaliteit Handelsregister / mutatiesignalen | Data-quality officer | P16 in onderzoek, Digimelding intake | Marco Hendriks |
| Medewerker handhaving Handelsregister | Enforcement officer | P18 deregistratie, P19 ambtshalve ontbinding, signal to Financiën (P21) | Petra Kwakman |
| Juridisch medewerker | Legal officer | Refusals (Hrb 5), besluiten Hrw 34/35, P17 bezwaar, P19 beschikking | mr. Thomas Akkerman |
| Medewerker afscherming / privacy | Privacy officer | P15 spoed shielding, AVG requests | Noor El Idrissi |
| Teamleider registratie | Team lead | Escalations, workload, four-eyes on refusals | Ruud Hofstede |
| Medewerker deponeringen | Filings officer | P13 receipt, SBR issues | Lotte de Graaf |

Role names are generic descriptions, not confirmed KVK job titles (UNVERIFIED as official titles).

## 26. Fictional demo scenarios

All companies, people, addresses and numbers are invented. KVK-nummers are 9-prefixed 8-digit numbers. Municipality:
Zuiddrecht (the existing fictional demo town).

1. **"Bakkerij De Gouden Korst": eenmanszaak start, then a nevenvestiging.** Ondernemer **Fenna Roelofs** prepares the online
   form 5 days before her start date, books an afspraak at the KVK office, Sanne Verhoeven checks her ID and registers her:
   KVK-nummer **90412736** issued at the counter, invoice €85,15. Three months later she opens a second shop (P06, new
   vestigingsnummer **990000123456**) and changes her trade name order (P07, form 18). Exercises P01, P06, P07, P14 (she
   orders a digitaal gewaarmerkt uittreksel for €9,60 for her bank).

2. **"Groenwerk Van Dijk & Zn. VOF" becomes "Groenwerk Zuiddrecht B.V." via the notary.** Partners **Gerrit van Dijk** and
   **Mila van Dijk** run vof **90587214**. **Notariskantoor Brinkman & Oosterveld** (notaris **mr. Hanneke Oosterveld**)
   incorporates the bv; the notary files registration and UBOs (P03, P12: Gerrit 50% class ">25-50%", Mila 50%), new
   KVK-nummer **90733105**, the vof is uitgeschreven (P09/P10). Backoffice Yusuf Demir finds Mila's ID copy has the BSN
   masked: aanvullende informatie gevraagd (Hrb 4 lid 2), clock paused, resolved in 3 days. Exercises P03, P09, P10, P12.

3. **"Stichting Buurtkracht Zuiddrecht": address in doubt, then ambtshalve ontbinding.** The municipality reports via
   Digimelding that the stichting (**90266480**) is not at its registered address (P16): Marco Hendriks places "in
   onderzoek" and writes to the board; no reply. The stichting also lacks a reachable bestuurder for over a year. Petra
   Kwakman starts P19: aangetekende brief + Staatscourant, 8-week wachttermijn. In week 6 former chair **Joris
   Meulenbelt** responds with a new address and a newly appointed board (P08); the voornemen is withdrawn, the address is
   corrected by besluit (Hrw 35). Exercises P16, P19, P08, P17 (optional: a board member files bezwaar against the
   correction).

4. **"Kwakkel Advies B.V.": late annual accounts and turboliquidatie.** Director-shareholder **Bram Kwakkel** has not
   deposited the 2025 accounts of bv **90918342** (calendar year, all shareholders directors: due 8 November 2026). Lotte
   de Graaf's deadline signal flags it "te laat" (P13). Bram then wants to stop: he tries turboliquidatie in Mijn KVK (P11)
   but must first deposit the accounts; he files the balans later via the hulpformulier within 14 days. Exercises P13, P11,
   and the "te laat" escalation path.

5. **"Nordlicht Handels GmbH" Dutch branch, plus a threat.** German GmbH opens a Rotterdam-area branch in Zuiddrecht:
   notaris mr. Oosterveld signs form 6 with a one-week-old certified Handelsregister extract from Germany, statuten in
   German, forms 11 and 13 for the Geschäftsführer and the Dutch gevolmachtigde **Lars Bergmann** (P05), KVK-nummer
   **90655019**. A month later the branch manager receives threats over social media; she e-mails the "Afschermen bij
   dreiging" form marked **spoed** with a police report; Noor El Idrissi shields the bezoekadres within one working day
   (P15). Exercises P05, P08, P15, P12 (foreign UBO with foreign TIN).

Optional sixth: **ZZP'er "Klusbedrijf Tim Bos"** (**90390827**) gets a deregistratie letter (P18), misses the 4 weeks, is
uitgeschreven, and reverses it within 6 weeks with invoices via form 18 (P20).

---

## 27. Sources (all read 30 Nov 2026 unless noted)

KVK (kvk.nl):
- https://www.kvk.nl/inschrijven/inschrijven-en-afspraak-maken-eenmanszaak/
- https://www.kvk.nl/inschrijven/inschrijven-en-afspraak-maken-vof/
- https://www.kvk.nl/inschrijven/inschrijfvergoeding/ (page updated 11 June 2026)
- https://www.kvk.nl/inschrijven/wie-mag-de-inschrijving-doorgeven/
- https://www.kvk.nl/inschrijven/inschrijven-besloten-vennootschap-of-naamloze-vennootschap/
- https://www.kvk.nl/inschrijven/inschrijven-stichting-vereniging-of-vereniging-van-eigenaars
- https://www.kvk.nl/over-het-handelsregister/formulier-6-inschrijving-buitenlandse-rechtspersoon-of-vennootschap/
- https://www.kvk.nl/wijzigen/functionaris-inschrijven-wijzigen-of-uitschrijven/
- https://www.kvk.nl/ubo/opgave-doen
- https://www.kvk.nl/inschrijven-en-wijzigen/ubo-opgave/alles-voorbereid-voor-ubo-opgave/
- https://www.kvk.nl/deponeren/uiterste-termijn-deponeren-jaarrekening/
- https://www.kvk.nl/hulp-en-contact/bezwaar-en-beroep/
- https://www.kvk.nl/en/about-the-business-register/why-are-your-business-details-under-review/
- https://www.kvk.nl/over-het-handelsregister/twijfel-over-een-bedrijf-of-organisatie-vertel-het-kvk/
- https://www.kvk.nl/over-het-handelsregister/afschermen-van-je-bezoekadres-wat-is-mogelijk/
- https://www.kvk.nl/stoppen-en-uitschrijven/stichting-of-vereniging-uitschrijven/
- https://www.kvk.nl/stoppen-en-uitschrijven/bv-uitschrijven/
- https://www.kvk.nl/stoppen-en-uitschrijven/eenmanszaak-uitschrijven/
- https://www.kvk.nl/over-het-handelsregister/uitschrijving-handelsregister-terugdraaien-dit-kun-je-doen/
- https://www.kvk.nl/wijzigen/deregistratie/
- https://www.kvk.nl/producten-bestellen/uittreksel-handelsregister-digitaal-gewaarmerkt/
- https://www.kvk.nl/tarieven/ and https://www.kvk.nl/pers/kvk-past-tarieven-aan-per-1-januari-2026/ (published 19 Dec 2025, 3.5% index)
- Tarievenoverzicht KVK per 1 januari 2026 (pdf, dated maart 2026):
  https://production-site-nl.kvk.bloomreach.cloud/binaries/content/assets/kvkwebsite-nl/categorie/handelsregister/tarievenoverzicht_1_januari_2026.pdf
- Via search-result summaries only (not opened, treat as lower confidence): kvk.nl/wijzigen/adres-wijzigen,
  kvk.nl/wijzigen/handelsnaam-wijzigen, kvk.nl/hulp-en-contact/deponeren, kvk.nl/over-het-handelsregister/rsin-nummer,
  kvk.nl/over-het-handelsregister/de-nummers-van-het-handelsregister, kvk.nl/stoppen-en-uitschrijven/turboliquidatie-afwikkelen-bij-kvk,
  kvk.nl/over-het-handelsregister/formulier-7-inschrijving-bv-of-nv-in-oprichting, kvk.nl/veilig-zakendoen/bestuurswissel-pas-de-ubo-registratie-aan.

Law (official BWB repository; wetten.overheid.nl itself blocked automated reads with a browser check):
- Handelsregisterwet 2007, BWBR0021777, version 2025-07-16:
  https://repository.officiele-overheidspublicaties.nl/bwb/BWBR0021777/2025-07-16_0/xml/BWBR0021777_2025-07-16_0.xml
- Handelsregisterbesluit 2008, BWBR0024067, version 2026-10-24:
  https://repository.officiele-overheidspublicaties.nl/bwb/BWBR0024067/2026-10-24_0/xml/BWBR0024067_2026-10-24_0.xml
- Burgerlijk Wetboek Boek 2, BWBR0003045, version 2024-03-13 (art. 19a, 58, 101, 210, 300, 394)
- Wet op de economische delicten, BWBR0002063, version 2026-11-10 (art. 1, 6)
- Human-readable equivalents: https://wetten.overheid.nl/BWBR0021777 , https://wetten.overheid.nl/BWBR0024067

Case law and other:
- ECLI:NL:CBB:2026:397 (24 Aug 2026, voorlopige voorziening, deregistratie policy; via search summary only)
- ECLI:NL:CBB:2022:111 (eenmanszaak deregistered for lacking an address; via search summary only)
- https://ondernemersplein.overheid.nl/inschrijven-bij-kvk/ (fee €85,15 confirmed)
