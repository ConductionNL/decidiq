# Het mandaatregister voor andere apps

Doelgroep: beheerders en ontwikkelaars van apps die handelingen laten afhangen
van een mandaat, zoals Dossiq bij het nemen van een beschikking.

Decidiq houdt het delegatie- en mandaatregister bij: wie mag welke handeling
verrichten, tot welk bedrag, in welke periode, en onder welk besluit. Andere apps
houden geen eigen mandaatmatrix meer bij, maar vragen het hier na. Decidiq geeft
antwoord; de vragende app beslist wat ze met dat antwoord doet. Decidiq houdt zelf
geen besluit tegen op grond van het register.

## Wat een andere app kan vragen

Een app op dezelfde Nextcloud vraagt het register rechtstreeks, zonder API-aanroep
over het netwerk.

- **Mag deze persoon deze handeling verrichten?** Het antwoord is ja of nee, met de
  reden (geen toedeling, boven het plafond, register niet leesbaar) en de toedeling
  die het toestaat.
- **Welke bevoegdheden heeft deze persoon?** Een lijst van de toedelingen die nu
  gelden voor de persoon, direct of via een groep, met de handelingen, het plafond
  en de einddatum. Zo toont een app wat iemand mag zonder het zelf bij te houden.
- **Wie mag deze handeling wél verrichten?** Als de aanvrager het niet mag, noemt
  het register de personen en groepen die het wel mogen voor dat bedrag. De app kan
  het verzoek dan als taak bij hen neerleggen.
- **Leg vast dat een bevoegdheid is gebruikt.** Het register schrijft één regel:
  wie, welke handeling, op welk dossier of object, welk bedrag, onder welke
  toedeling, wanneer.

## Elke toedeling wordt op dezelfde manier beoordeeld

Alle vier de antwoorden passen dezelfde regels toe. Een toedeling telt alleen mee
als de status `effective` is, de datum binnen de geldigheidsperiode valt (begin- en
einddag tellen mee), de handeling in de lijst `acts` staat en het bedrag niet boven
het plafond uitkomt. Bij een ondermandaat moet ook de bovenliggende toedeling
ondermandaat toestaan en zelf gelden.

Bij twijfel is het antwoord nee. Een lege lijst met handelingen dekt niets, een
datum die niet te lezen is dekt niets, en een register dat niet te lezen is geeft
geen lege lijst maar zegt dat het niet te lezen is.

## Het gebruikslogboek verandert niet meer

Een gebruik wordt alleen vastgelegd als de toedeling het op dat moment toestond.
Een gebruik dat niet mocht, komt er dus niet in. Eenmaal geschreven regels worden
niet aangepast of verwijderd: niemand kan ze via de objecten-API wijzigen, ook een
beheerder niet. De griffie en beheerders kunnen het logboek lezen, per dossier of
per toedeling.
