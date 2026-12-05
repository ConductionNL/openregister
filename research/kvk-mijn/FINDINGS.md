# Mijn KVK: wat het echte portaal is, en wat de beste NL Design "Mijn" omgevingen doen

Lane KMY, 5 december 2026. Bronnen zijn publieke pagina's van kvk.nl (gelezen op 5 december 2026), de
NL Design System community (GitHub discussions "Mijn omgevingen"), gebruikersonderzoeken.nl, Logius en VNG.
Er zijn geen schermafbeeldingen van het ingelogde Mijn KVK gevonden op openbare bronnen: KVK publiceert
ze niet, en de app zelf (`kvk.nl/mijn-kvk/#/portaal/`) laadt pas na DigiD. Alles wat wij tekenen is een
eigen ontwerp in de kvk-tokenset; niets is overgenomen van KVK-beeld of het KVK-merk.

## 1. Wat Mijn KVK is

**Ingang en inloggen.** `kvk.nl/mijn-kvk/` is een single-page app (route `#/portaal/`) achter DigiD of
"European login" (eIDAS, gekoppeld aan een BSN). eHerkenning is niet de ingang van Mijn KVK; die hoort bij
het Zelf Deponeren-portaal en bij de bestelomgeving (toegangscode) ([over Mijn KVK](https://www.kvk.nl/mijn-kvk/over-mijn-kvk/),
[inloggen](https://www.kvk.nl/inloggen/), [hulp bij inloggen](https://www.kvk.nl/hulp-en-contact/hulp-bij-inloggen/)).
Vanaf januari 2027 geldt bij de Belastingdienst: wie volgens de functionarisgegevens in Mijn KVK zelfstandig
bevoegd is, logt met DigiD in op Mijn Belastingdienst Zakelijk ([Belastingdienst](https://www.belastingdienst.nl/wps/wcm/connect/nl/ondernemers/content/vanaf-januari-2027-inloggen-met-digid-op-mijn-belastingdienst-zakelijk-voor-meer-ondernemers)).
Mijn KVK is dus de bron van tekenbevoegdheid voor de hele overheid; dat is een reden om functionarissen en
bevoegdheid prominent te tonen.

**Wie wat ziet.** Je ziet de organisaties waar jij als natuurlijk persoon een functie hebt (eigenaar,
vennoot, bestuurder, gevolmachtigde), bij een holding ook de dochters één niveau diep. Niet zichtbaar:
uitgeschreven organisaties, organisaties onder bewind of faillissement, kerkgenootschappen en
publiekrechtelijke rechtspersonen ([FAQ ingelogd](https://www.kvk.nl/mijn-kvk/veelgestelde-vragen-ingelogd/)).
Meerdere organisaties per persoon is normaal: het portaal heeft een organisatiekeuze.

**Informatiearchitectuur (de drie registers plus zaken).** De pagina Over Mijn KVK ordent het portaal in
Handelsregister, UBO-register, LEI-registratie, plus "doorgegeven wijzigingen en uitschrijvingen":

| Onderdeel | Wat je kunt | Wat niet (en waar wel) |
|---|---|---|
| Handelsregister: gegevens bekijken | de volledige inschrijving: handelsnamen, vestigingen, functionarissen, activiteiten en SBI, werkzame personen, adressen, contactgegevens | gegevens van andere bedrijven (bestel een uittreksel) |
| Handelsregister: wijzigen | handelsnaam en vestigingsnaam, activiteiten en SBI, werkzame personen, functionarissen, bezoek- en postadres, telefoon, website, e-mail, Berichtenboxnaam, afschermen bezoekadres eenmanszaak | statutaire naam, statuten, zetel, kapitaal (formulier 15 per post); reclamepost-afscherming (e-mail) |
| Handelsregister: uitschrijven | vestiging, functionaris, bv zonder bezittingen, eenmanszaak, rechtspersoon in oprichting, Nederlandse vestiging van buitenlandse rechtsvorm, UBO's | andere rechtsvormen (Stoppen en uitschrijven) |
| Handelsregister: inschrijven | vestiging, functionaris, eenmanszaak, maatschap, vof, cv (alleen Nederlands) | bv, nv, stichting, vereniging (via notaris) |
| Doorgegeven wijzigingen en uitschrijvingen | de status van alles wat online is doorgegeven | per post doorgegeven; gearchiveerde wijzigingen (product Handelsregister Historie) |
| UBO-register | eigen UBO-gegevens als je UBO bent; alle UBO's van organisaties waar je tekenbevoegd bent; UBO's uitschrijven; UBO-uittreksel bestellen (digitaal, gewaarmerkt, Nederlands, 24 uur te downloaden) | UBO's inschrijven of wijzigen (UBO-opgave) |
| LEI | de LEI-registratie bekijken | aanvragen of beëindigen (kvk.nl/lei) |
| Uittreksel Handelsregister | niet in Mijn KVK | kvk.nl/producten; digitaal gewaarmerkt als pdf per e-mail binnen 10 minuten, papier binnen 5 werkdagen ([producten en bestellingen](https://www.kvk.nl/hulp-en-contact/producten-en-bestellingen/)) |
| Facturen | niet in Mijn KVK | betaalportaal via knop in de e-mail of QR-code in de brief; digitale factuur aanvragen op Mijn account (toegangscode) |
| Jaarrekening | niet in Mijn KVK | Zelf Deponeren-portaal (ZDJ): e-mail en wachtwoord met machtiging, eHerkenning EH2+, of toegangscode ([zelf deponeren](https://www.kvk.nl/deponeren/zelf-deponeren-jaarrekening/)) |

**Statusmodel van een online doorgegeven wijziging.** Uit de FAQ: "Doorgegeven" (tot de ingangsdatum die je
zelf hebt ingevuld) → "In behandeling" (vanaf de ingangsdatum; blijft zo staan bij drukte) → verwerkt in het
Handelsregister. De bevestiging komt per brief; die brief is het bewijs van de wijziging ([adres wijzigen](https://www.kvk.nl/wijzigen/adres-wijzigen/)).
Een bestuurswissel zie je pas als iedereen online heeft ondertekend. Verwerkingstijden staan op een aparte
pagina ("actuele verwerkingstijden"), niet bij de zaak zelf. Dat is precies wat ons ontwerp beter doet: de
termijn, de volgende stap en de verwachte datum staan bij de zaak.

**Mijn inschrijvingen** (eenmanszaak, vof, cv, maatschap): een nieuwe organisatie inschrijven, "de status en
voortgang van je inschrijving bekijken", een afspraak bij een KVK-kantoor maken of wijzigen (identiteitscontrole,
je krijgt direct je KVK-nummer), de gegevens van je bedrijf bekijken of wijzigen
([mijn inschrijvingen](https://www.kvk.nl/inschrijven/mijn-inschrijvingen/)). Een afspraak is dus een vast
onderdeel van een inschrijvingszaak.

**Het Zelf Deponeren-portaal** (handleiding "Zelf deponeren jaarrekening, micro en klein", KVK april 2025,
[pdf](https://production-site-nl.kvk.bloomreach.cloud/binaries/content/assets/kvkwebsite-nl/categorie/deponeren/0325-kvk-handleiding-deponeren-jaarrekening-micro-en-klein_wr.pdf)).
Het dashboard na inloggen heeft drie blokken: "Een jaarrekening opstellen en definitief maken", "Te verzenden
jaarrekening" en "Status van aanlevering" (met een ververs-icoon). Na verzenden: een ontvangstbevestiging met
een verzendnummer (PI-kenmerk) om te bewaren. Een machtiging loopt via een brief met machtigingscode aan de
financiële administratie, zes weken geldig. De schermafbeeldingen in de handleiding (pagina 6 en 7) tonen de
navigatieknoppen van het portaal: magenta afgeronde knoppen (Navigatie inschakelen, Dashboard, Naar
volledig scherm, Opslaan, Volg je voortgang) en een magenta balk met een plus. Het portaal gebruikt de
kvk.nl-huisstijl: petrol koppen, magenta knoppen, veel wit.

**Veiligheid en toon.** KVK benadrukt phishing (altijd zelf kvk.nl intypen, incognito werken) en gebruikt
overal de je-vorm, korte zinnen en concrete werkwoorden ("Log in", "Kies het bedrijf", "Pas het adres aan,
controleer of alles klopt en verstuur naar KVK"). Statuslabels zijn kort: Doorgegeven, In behandeling.
"Check regelmatig of je inschrijving nog klopt" is een eigen campagne: derdenwerking (wat in het register
staat geldt), vijf gegevens om te controleren (activiteiten, vestiging, tekenbevoegdheid, werkzame personen,
handelsnaam) ([check je registratie](https://www.kvk.nl/veilig-zakendoen/check-regelmatig-je-registratie-bij-kvk/)).
Dat is een goede kandidaat voor een "klopt je inschrijving nog?" blok op de startpagina.

**KVK en NL Design System.** KVK heeft een eigen intern design system en heeft in november 2026 zijn tokens
naar nl-design-system/themes gebracht om te experimenteren ([themes PR #1709](https://github.com/nl-design-system/themes/pull/1709)).
Alleen de basis-laag is gepubliceerd (basis.color.action-1, accent-1, info ...), geen componenttokens;
Roboto is meegeleverd, Ciutadella (de kopletter) niet vanwege de licentie. Thematiq draagt die set als
`css/tokens/kvk.css` (primary #00526e petrol, accent-1 subtle #e6f2f5, radius default 0.5rem; Ruben besliste
op 5 december: in de KvK-demo overal vierkant).

**Wat er nog niet is in Mijn KVK (de kansen).** Geen berichtenbox (de bevestiging komt per brief); geen
uittreksel van je eigen organisatie; geen facturen; geen jaarrekening; geen machtigingen beheren; geen
termijn of verwachte datum bij een zaak; geen vaste "wat moet je regelen" lijst. MijnOverheid Zakelijk (Logius
tekende in juli 2026 een intentieverklaring met negen organisaties) en de Berichtenbox voor Burgers en
Ondernemers (BBO, beheer gegund aan Info Support op 3 december 2026) wijzen dezelfde kant op: één plek
voor berichten, zaken en machtigingen van de ondernemer ([Logius MijnOverheid](https://www.logius.nl/domeinen/interactie/mijnoverheid)).
Ons ontwerp laat zien hoe Mijn KVK eruitziet als die dingen er wel zijn.

## 2. De lat: wat de beste Mijn-omgevingen doen

### 2.1 NL Design System, de Mijn omgeving-templates (community, 2025-2026)

De community van NL Design System (VNG, Den Haag, Utrecht, Groningen, Amsterdam, Open Inwoner) heeft een
set templates en patronen voor Mijn-omgevingen uitgewerkt, onderbouwd met de workshop "Mijn Mijn Mijn" en
gebruikersonderzoek. Uitgangspunt: "duidelijkheid, rust en vertrouwen" ([overzicht #386](https://github.com/orgs/nl-design-system/discussions/386)).

- **Startpagina** ([#392](https://github.com/orgs/nl-design-system/discussions/392)): page header, breadcrumb,
  side navigation, optionele alert (alleen bij onderhoud en dergelijke), footer; dan de kop "Wat kan ik
  regelen" met uitleg, "Wat moet ik regelen" met een takenlijst (maximaal 4, dichtstbijzijnde deadline
  bovenaan, altijd een "Bekijk alle (x)" link), "Mijn zaken" met kaarten voor lopende zaken (maximaal 4,
  anders "Bekijk alle zaken (x)"), thema's alleen op kleine schermen. Bij minder dan 10 taken en zaken toon je
  alles direct. Inwoners verwachten op de startpagina vooral lopende zaken; afgesloten zaken zoeken ze onder
  "alle zaken". Gekleurde labels bij openstaande acties maken urgentie duidelijk. Bij een notificatie link je
  direct naar de zaak. Den Haag (mei 2025): een net afgeronde zaak verdwijnt niet meteen van de startpagina.
- **Overzicht taken** ([#393](https://github.com/orgs/nl-design-system/discussions/393)): tot 10 taken een
  lijst, daarboven zoeken, filter op type of status en paginering; gesorteerd op deadline; lege staat is een
  zin ("U heeft momenteel geen taken"). Groningen (maart 2026): "taken" en "acties" lopen door elkaar; mensen
  willen één term, voldoende context (welke documenten), en de taak ook bij de zaak zelf zien.
- **Overzicht zaken** ([#394](https://github.com/orgs/nl-design-system/discussions/394)): tot 10 zaken kaarten,
  daarboven een tabel met zoekbalk, filter, aantal ("44 zaken"), per rij naam, datum en open of gesloten.
  MijnOverheid (nov 2025): open en gesloten zijn voor burgers niet hetzelfde als voor de organisatie; gesloten
  zaken "verdwijnen" en tabs ervoor worden slecht gevonden. Open Inwoner: kaarten met meer informatie, status
  in configureerbare kleuren. Groningen: een attentiebalk bij de zaak die actie nodig heeft werkt.
- **Overzicht berichten** ([#395](https://github.com/orgs/nl-design-system/discussions/395)): kop "Mijn
  berichten" gelijk aan het label in de navigatie; ongelezen vet plus een dot badge; maximaal 10 per pagina,
  zoeken, filter en paginering pas daarboven; lege staat "Er zijn geen berichten". Inwoners zien het als een
  officiële berichtenbox met statusupdates; sommigen verwachten chat.
- **Detail zaak** ([#396](https://github.com/orgs/nl-design-system/discussions/396)): titel (naam van de
  aanvraag), task navigation (de actieknop, boven én onder voor mobiel), status met een progress list,
  details als description list (datum aanvraag, zaaknummer), documenten (maximaal 4, anders "Alle
  documenten"), contactmomenten als tijdlijn. Den Haag toont bij een afgeronde zaak het resultaat en de
  toelichting in de details plus een alert met het besluit. Groningen: maak zichtbaar wie een document heeft
  geüpload (jij of de organisatie).
- **Detail bericht** ([#397](https://github.com/orgs/nl-design-system/discussions/397)): titel, ontvangen op
  (datum en tijd), actieknop, gegevens als data summary list, de tekst, bijlagen met download. E-mail
  notificaties bevatten geen links (phishing, Wmebv); Logius en Den Haag doen dat ook niet.
- **Objectweergave** ([#387](https://github.com/orgs/nl-design-system/discussions/387)): toon altijd hoeveel
  objecten er zijn, consistente kaarten of tabellen, duidelijke feedback bij geen resultaten.
- **Page header** ([#388](https://github.com/orgs/nl-design-system/discussions/388)): logo, naam van de
  ingelogde gebruiker met initialen als avatar, uitklapmenu met alleen "Mijn gegevens" en "Uitloggen",
  taalwissel. Iedereen kijkt rechtsboven voor accountopties.
- **Side navigation** ([#390](https://github.com/orgs/nl-design-system/discussions/390)): Overzicht;
  thema's; Berichten, Zaken, Taken; gegevens of instellingen onderaan, gescheiden; number badge rechts naast
  het label, alleen als er iets te melden is; Amsterdam houdt het zijmenu op desktop altijd in beeld.
  Groningen: het woord "Mijn" in elk label is verwarrend, de omgeving is al persoonlijk.
- **Componenten** die hierbij horen op nldesignsystem.nl: [Progress List](https://www.nldesignsystem.nl/progress-list/)
  (Den Haag `process-steps`, Amsterdam `progress-list`), [Task List](https://www.nldesignsystem.nl/task-list/),
  Task Navigation (uitgebreid met vinkjes), Tabs met number badge, Plan Card, Task Wrapper, Product Card,
  Status component (Utrecht), Description List, Alert, Table, File, Contact Timeline. De templates staan
  in [nl-design-system/mijn-services](https://github.com/nl-design-system/mijn-services) (Storybook, work in progress).

### 2.2 Gebruikersonderzoek Den Haag en Utrecht (VNG, 14 inwoners, nadruk op minder digivaardig)

[Rapport](https://gebruikersonderzoeken.nl/docs/onderzoek-bekijken/mijn-zaken/denhaag-mijn-omgeving/).
Getest: notificatie, Mijn berichten (categorieën links, berichten rechts, ongelezen vet), Taken onder de kop
"Wat moet ik regelen", Contactmomenten (datum, type, titel). Wat werkte: zelf taken uitvoeren (vooral
betalen), een bevestigingsmail na een afgeronde taak, een lijst contactmomenten. Wat niet: uploaden was
niet voor iedereen makkelijk, mensen willen vooraf weten wat er gevraagd wordt en waarom, weinig
vertrouwen en veel phishing-bewustzijn. Aanbevelingen: veel bevestiging, notificaties meteen concreet
(doel en actie in de eerste zin, als korte stappen), herkenbaar onderwerp, bij uploaden uitleg en een
alternatief per post, contactmomenten herkenbaar maken ("tijdlijn"), andere kanalen vindbaar houden.

### 2.3 MijnOverheid en MijnZaken (Logius, VNG)

MijnOverheid ([mijn.overheid.nl](https://mijn.overheid.nl/)) bestaat uit Berichtenbox, Uw gegevens en
Lopende zaken; per 1 juni 2026 vervangt MijnZaken de Lopende zaken, volgens de zaakgerichte werkafspraken
van VNG ([Logius](https://www.logius.nl/domeinen/interactie/mijnoverheid)). De VNG Startgids MijnZaken
([pdf](https://vng.nl/media/50353)) legt de inhoud van statusinformatie vast: A zaaknummer, B omschrijving
van de zaak, C datum aanvraag, D verwachte einddatum (de wettelijke termijn), E statussen (fasen uit het
zaaktype), F documenten (van de organisatie en van de aanvrager); en de klantreis Intake → Behandelen →
Besluiten → Bekendmaken. Een status moet de vraag "waar staat mijn aanvraag" beantwoorden zonder te bellen.
Een statuswijziging geeft een e-mail zonder link.

### 2.4 Mijn Belastingdienst Zakelijk, Mijn Amsterdam, Open Inwoner

- **Mijn Belastingdienst Zakelijk**: sinds 1 juli 2024 het enige ondernemersportaal; inloggen met DigiD,
  eHerkenning of een Europees middel afhankelijk van rechtsvorm; nieuwe inlogschermen per 6 augustus 2026
  die duidelijker maken welke route je nodig hebt; aangiftehistorie van 2 naar 6 jaar; brieven komen
  digitaal ([Belastingdienst](https://www.belastingdienst.nl/mijnzakelijk), [Taxlive](https://www.taxlive.nl/nl/documenten/nieuws/nieuwe-inlogschermen-mijn-belastingdienst-zakelijk/)).
  Les: de inlogroute per rechtsvorm uitleggen op de inlogpagina zelf (KPD's PtSignIn).
- **Mijn Amsterdam** ([mijn.amsterdam.nl](https://mijn.amsterdam.nl/), [broncode](https://github.com/Amsterdam/mijn-amsterdam-frontend)):
  een React-app met DigiD of eHerkenning, opgebouwd uit thema's (elk thema een configuratie plus een
  rendering), zijmenu altijd zichtbaar op desktop, Amsterdam Design System (`ams-progress-list`). Les: de
  startpagina is een verzameling thema-blokken met per thema de lopende items en één link.
- **Open Inwoner** ([docs](https://docs.openinwoner.nl/)): kaarten met meer informatie, geen "mapjes",
  filter als dropdown, statuskleuren per status configureerbaar, een linkermenu met onderwerpen en een
  profielmenu rechts. Les: status als tekst in een kleur, niet als icoon alleen.

## 3. Wat dit betekent voor de boards (de ontwerpbeslissingen van KMY)

1. **Startpagina = "wat moet je regelen", dan "waar staat je zaak", dan "wat wil je regelen".** Begroeting
   met naam, organisatie en KVK-nummer en een organisatiekeuze (Mijn KVK toont meerdere organisaties).
   Een attentieblok met de taken die een deadline hebben (maximaal 4, deadline bovenaan, met de datum en
   één knop). Lopende zaken als kaarten (maximaal 4) met de status als gekleurd label, de stap "x van y" en
   de verwachte datum: de vier VNG-contentdelen op één kaart. Daarna een tegelraster met de taken van Over
   Mijn KVK: Wijziging doorgeven, Uittreksel bestellen, Jaarrekening deponeren, UBO-opgave, Machtigingen,
   Berichten; en "klopt je inschrijving nog?" als rustig blok met de vijf te controleren gegevens.
2. **Zaakpagina volgens #396 en VNG A-F.** Status, zaaknummer en zaaktype boven de titel; de actieknop als
   task navigation boven en onder; een progress list met de stappen (klaar, nu, volgt) en per stap de datum
   of wat er nog moet gebeuren; "Wat gebeurt er nu" in één alinea; details als description list; documenten
   met wie ze toevoegde en wat nog volgt; de afspraak op het KVK-kantoor; contact bij de zaak.
3. **Berichten volgens #395 en #397.** Een lijst met ongelezen vet plus stip, afzender altijd KVK, zaaknummer
   als context, en het bericht zelf met de pdf als bijlage. De brief die de ontvangstbevestiging is, is hier
   een bericht: dat is de kans ten opzichte van het echte Mijn KVK.
4. **Mijn gegevens = het uittreksel als pagina.** De indeling van een uittreksel Handelsregister
   (onderneming, vestiging, eigenaar of functionarissen, activiteiten en SBI, werkzame personen,
   contactgegevens), per blok een "Wijzigen" dat de juiste wijzigingsroute start, en bij wat niet online kan
   de uitleg waar wel (formulier 15, notaris).
5. **Vorm.** Vierkant overal (Ruben, 5 december), nooit een gekleurde rand om een afgeronde hoek, één raster
   van 1212 px met 24 px goot (gelijk aan PtStart), kaarten met een haarlijn #d9d9d9 op wit, de pagina op
   #efefef, koppen in petrol #00526e, knoppen magenta #aa418c, statuskleuren uit de set (petrol voor lopend,
   oranje #8a4b00 op #fff3e0 voor wacht op jou, groen #1e6b34 op #e7f4ea voor afgerond), tekst #343434
   op 16 px Roboto, B1 Nederlands in de je-vorm, zinnen onder de 16 woorden, geen em-dashes, sentence case.
