# KvK demo: the shared cast (set id `kvk`)

One source for names, user ids, BSNs, KVK numbers and vestigingsnummers. Written by lane C2 (pipelinq) on 30 Nov
because no cast existed yet; C1 (dossiq) adopts it. Machine form: OpenRegister `lib/Settings/example-sets/kvk.json`
(the loader refuses a set unless OpenRegister ships `<set>.json` with a cast). Every app fragment refers to people as
`{{cast:<key>.<field>}}`. Add a person here first, then to OpenRegister's `kvk.json`.

Rules: everything is fictional. KVK numbers are 9-prefixed 8-digit numbers; vestigingsnummers are 12 digits starting
990000; BSNs are 11-proof numbers from the BRP test block (this set uses 999997xxx, a block no other shipped set uses).
E-mail addresses end in `.example`. Addresses: fictional streets and postcodes in real Dutch cities (Amersfoort, Zwolle, Utrecht, Arnhem, 's-Hertogenbosch, Groningen); BRP rows carry the real municipality code. Nothing in the KvK demo refers to Zuiddrecht (Ruben, 30 Nov), the separate municipality demo; the only mention left is this rule and the uid note. Seed dates are offsets
(`{{date:-n}}`, `{{datetime:-n HH:MM}}`), never literal dates, except long-past founding dates.

Why `iris` and not Ilse Brouwer (procedures.md section 25): the other shipped example set already has an account `ilse.brouwer`.
Every uid below is unique against the other shipped example set, so both sets can share one instance.

## Groups

| key | gid | displayName |
|---|---|---|
| medewerkers | kvk-medewerkers | KVK medewerkers |
| kcc | kvk-kcc | Klantcontactcentrum |
| registratie | kvk-registratie | Registratie Handelsregister |
| ubo | kvk-ubo-register | UBO-register |
| kwaliteit | kvk-kwaliteit | Kwaliteit Handelsregister |
| handhaving | kvk-handhaving | Handhaving Handelsregister |
| juridisch | kvk-juridische-zaken | Juridische zaken |
| afscherming | kvk-afscherming | Afscherming en privacy |
| deponeringen | kvk-deponeringen | Deponeringen |

Sub-admin of every group: `ruud`.

## Staff (role employee, all have an account, all in `medewerkers`)

| key | uid | name | function | groups |
|---|---|---|---|---|
| sanneverhoeven | sanne.verhoeven | Sanne Verhoeven | Registratiemedewerker frontoffice | registratie |
| yusuf | yusuf.demir | Yusuf Demir | Registratiemedewerker backoffice | registratie |
| iris | iris.brouwer | Iris Brouwer | Medewerker UBO-register | ubo |
| marco | marco.hendriks | Marco Hendriks | Medewerker kwaliteit Handelsregister | kwaliteit |
| petra | petra.kwakman | Petra Kwakman | Medewerker handhaving Handelsregister | handhaving |
| thomas | thomas.akkerman | mr. Thomas Akkerman | Juridisch medewerker | juridisch |
| noor | noor.elidrissi | Noor El Idrissi | Medewerker afscherming en privacy | afscherming |
| ruud | ruud.hofstede | Ruud Hofstede | Teamleider registratie | registratie, kcc |
| lotte | lotte.degraaf | Lotte de Graaf | Medewerker deponeringen | deponeringen |
| esmee | esmee.vos | Esmée Vos | Klantadviseur KCC (pipelinq) | kcc |
| bas | bas.wolters | Bas Wolters | Klantadviseur KCC (pipelinq) | kcc |

## Ondernemers and contacts (no account; BSN only for natural persons living in NL)

| key | name | role | BSN | organisation | address |
|---|---|---|---|---|---|
| fenna | Fenna Roelofs | eigenaar | 999997002 | goudenkorst | Kerkpad 7, 3814BC Amersfoort |
| gerrit | Gerrit van Dijk | vennoot, later bestuurder | 999997014 | groenwerkvof (and groenwerkbv) | Polderweg 3, 8021PD Zwolle |
| mila | Mila van Dijk | vennoot, later bestuurder | 999997026 | groenwerkvof (and groenwerkbv) | Polderweg 3, 8021PD Zwolle |
| hanneke | mr. Hanneke Oosterveld | notaris | 999997038 | notariskantoor | Nieuwe Havenkade 14, 3511NH Utrecht |
| daphne | Daphne Kroes | notarieel medewerker (pipelinq) | 999997051 | notariskantoor | Molenkade 22, 3532MK Utrecht |
| joris | Joris Meulenbelt | oud-voorzitter | 999997063 | buurtkracht | Wilgenlaan 9, 6824WL Arnhem |
| bram | Bram Kwakkel | directeur-grootaandeelhouder | 999997075 | kwakkel | Esdoornstraat 18, 5223ES 's-Hertogenbosch |
| lars | Lars Bergmann | gevolmachtigde | 999997087 | nordlicht | Havenstraat 40, 9711HS Groningen |
| katja | Katja Lindner | vestigingsmanager | 999997099 | nordlicht | Rozengracht 5, 9712RG Groningen |
| henrik | Henrik Albers | Geschäftsführer (lives in Hamburg, no BSN) | none | nordlicht | Speicherstadt 12, 20457 Hamburg, Duitsland |
| tim | Tim Bos | eigenaar | 999997105 | klusbedrijf | Lijsterbeslaan 11, 3523LB Utrecht |
| sem | Sem de Bruijn | starter, wil zzp'er worden (pipelinq) | 999997117 | none | Beatrixstraat 30, 3581BS Utrecht |

## Organisations

| key | name | KVK-nummer | vestigingsnummer | legalForm (cast) | contact | address | SBI |
|---|---|---|---|---|---|---|---|
| goudenkorst | Bakkerij De Gouden Korst | 90412736 (reserved, issued at the appointment) | 990000412701 (reserved; no nevenvestiging in the set) | Eenmanszaak | fenna | Broodmarkt 12, 3811KX Amersfoort | 10711 Brood- en banketbakkerijen |
| groenwerkvof | Groenwerk Van Dijk & Zn. VOF | 90587214 | 990000587201 | Vennootschap onder firma | gerrit | Polderweg 5, 8021PD Zwolle | 81301 Hoveniers |
| groenwerkbv | Groenwerk Van Dijk B.V. | 90733105 | 990000733101 | Besloten Vennootschap | gerrit | Veenbloemweg 5, 3812ZX Amersfoort | 81301 Hoveniers |
| notariskantoor | Notariskantoor Brinkman & Oosterveld | 90148253 | 990000148201 | Besloten Vennootschap | hanneke | Nieuwe Havenkade 14, 3511NH Utrecht | 69102 Notariaat |
| buurtkracht | Stichting Buurtkracht Oost | 90266480 | 990000266401 | Stichting | joris | Oostplein 2, 6826OP Arnhem | 94991 Ideële organisaties |
| kwakkel | Kwakkel Advies B.V. | 90918342 | 990000918301 | Besloten Vennootschap | bram | Esdoornstraat 18, 5223ES 's-Hertogenbosch | 70221 Organisatieadviesbureaus |
| nordlicht | Nordlicht Handels GmbH | 90655019 | 990000655001 | Buitenlandse rechtspersoon | lars | Industrieweg 88, 9723IW Groningen | 46900 Niet-gespecialiseerde groothandel |
| klusbedrijf | Klusbedrijf Tim Bos | 90390827 | 990000390801 | Eenmanszaak | tim | Lijsterbeslaan 11, 3523LB Utrecht | 43999 Gespecialiseerde bouw |

Founding dates (cast `registeredOn`, long past, literal): goudenkorst NONE (not registered yet: its inschrijving is the live dossiq case HR-2026-0412, so the KVK register has no row for it), groenwerkvof 2011-05-16,
notariskantoor 1998-09-01, buurtkracht 2014-02-10, kwakkel 2017-06-19, nordlicht 2026-06-01 (Dutch branch),
klusbedrijf 2021-04-12. groenwerkbv is incorporated during the demo: fragments write its registration date as an
offset (`{{date:-21}}`), not from the cast.

## Scenario map (procedures.md section 26)

1. goudenkorst / fenna: P01 start, P06 nevenvestiging, P07 handelsnaam, P14 uittreksel. Handled by sanneverhoeven.
2. groenwerkvof -> groenwerkbv / gerrit, mila, hanneke, daphne: P03, P09, P10, P12. yusuf, iris.
3. buurtkracht / joris: P16 in onderzoek (marco), P19 ambtshalve ontbinding (petra), P08, P17 (thomas).
4. kwakkel / bram: P13 te laat (lotte), P11 turboliquidatie (yusuf).
5. nordlicht / lars, katja, henrik, hanneke: P05, P08, P15 spoed (noor), P12 foreign UBO (iris).
6. klusbedrijf / tim: P18 deregistratie (petra), P20 terugdraaien (yusuf), plus a P15 home-address question at the KCC.
KCC (pipelinq): esmee and bas take the questions; sem is a starter with no company yet.
