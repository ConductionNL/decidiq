# Parafering langs een route

Doelgroep: beheerders die paraferingsroutes inrichten, en medewerkers die een
stap in zo'n route moeten zetten.

Een paraferingsroute is een rij stappen langs een besluit, een agendapunt, een
document of een zaak. Elke stap wijst iemand aan, en pas als die stap gezet is
gaat de route verder.

Een route loopt op de flow-engine van OpenRegister. Versturen start één run met
het onderwerp als onderwerp van die run, en elke stap is een taak in die run.
De taak staat in de takenlijst van OpenRegister en in de parafeerkaart bij het
onderwerp, en wie de taak afrondt, zet de stap.

## 1. Een route versturen

Een route kan op twee manieren ontstaan:

- uit een sjabloon (`origin: template`): de stappen staan vast, en waar een stap
  een keuze laat, noemt degene die verstuurt de goedkeurder;
- uit genoemde mensen (`origin: adhoc`): één paraafstap per persoon, in de
  volgorde waarin ze genoemd zijn.

Een onderwerp heeft één route tegelijk. Wie opnieuw verstuurt terwijl er nog een
stap open staat, krijgt een melding die die stap noemt. Na afloop kan het
onderwerp opnieuw verstuurd worden; de eerdere run en zijn uitkomsten blijven
leesbaar.

## 2. Wie een stap zet

- Een stap voor een persoon is een taak voor die persoon.
- Een stap voor een orgaan of een rol is een taak voor iedereen die dat orgaan of
  die rol nu vervult; de eerste die de taak afrondt, zet de stap.
- Is de persoon afwezig en heeft hij een vervanger opgegeven, dan mogen beiden de
  stap zetten. Wie het eerst afrondt, sluit hem.
- Wie in mandaat tekent, noemt de persoon voor wie hij tekent en het mandaat. Een
  mandaat uit het mandaatregister moet van kracht zijn, binnen de geldigheid
  vallen en deze gemandateerde noemen. De taak gaat dan naar de gemandateerde en
  houdt vast voor wie en onder welk mandaat er getekend is.

Iemand die de stap niet aanwijst, kan hem niet zetten, ook een beheerder niet.

## 3. Wat een stap kan

| Soort stap | Akkoord | Verder |
| --- | --- | --- |
| Advies (`advisory`) | `advised` (geadviseerd) | `rejected`, `returned` |
| Paraaf (`endorsement`) | `endorsed` (geparafeerd) | `rejected`, `returned` |
| Beslissend (`decisive`) | `approved` (akkoord) | `rejected`, `returned` |

- Akkoord brengt de route naar de volgende stap.
- Afwijzen sluit de route als afgewezen; er opent geen latere stap.
- Terugsturen gaat naar een eerdere stap als die genoemd wordt, en anders terug
  naar degene die verstuurde. De eerdere uitkomst blijft staan.

Afwijzen en terugsturen vragen altijd een reden. Een advies vraagt de tekst van
het advies.

Stappen met dezelfde volgorde lopen naast elkaar. De route gaat pas verder als ze
allemaal akkoord zijn.

Wie de stap zet, hoeft het onderwerp zelf niet te mogen wijzigen: de run schrijft
de stand van de route op het onderwerp.

### Ontvankelijkheid

Een stap van het soort intake vraagt een oordeel: `ontvankelijk` of
`niet-ontvankelijk`, met een grond. Niet-ontvankelijk beëindigt de route bij de
intake, en het oordeel komt op het onderwerp te staan.

### Een stap voor een commissie

Een commissiestap (`stepKind: committee`, met `committeeBody`) wacht niet op een
persoon maar op een vergadering. Het onderwerp komt als agendapunt op de eerstvolgende
gewone vergadering van de commissie die nog punten aanneemt. Is er nog geen
vergadering gepland, dan probeert de route het opnieuw tot er een is. Neemt de
commissie op dat agendapunt een besluit, dan zet aangenomen de stap op akkoord en
verworpen op afgewezen.

## 4. Is dit onderwerp rond

Een andere app die een zaak of een dossier wil sluiten, stelt decidiq één vraag:
is alles wat moest tekenen, getekend. Het antwoord is ja of nee, en bij nee noemt
het de route, de stap en de persoon of de commissie waarop gewacht wordt.

```
GET /apps/decidiq/api/approval-routes/clearance?subject=<uuid>&subjectSchema=<slug>
```

Een route draagt `required`, standaard `true`. Een route die op `false` staat,
blokkeert nooit. Een route waarvan niets bekend is, blokkeert wel: een route die
iemand de moeite waard vond om te starten, is een route waarop iemand wacht.

Een app die decidiq niet kan bereiken, behandelt het onderwerp als niet rond. Het
ontbreken van een antwoord is geen goedkeuring.

De stappen zelf, open en afgerond, met de taak die bij een open stap hoort:

```
GET /apps/decidiq/api/approval-routes/steps?subject=<uuid>&subjectSchema=<slug>
```

## 5. Het einde van een route

Als de run eindigt, meldt decidiq dat één keer met `ApprovalRouteConcludedEvent`
aan de app die de route aanvroeg, met de uitkomst (`approved`, `rejected`,
`returned` of `ended-at-intake`), wie de laatste stap zette, het verloop van de
stappen en het antwoord op de vraag of het onderwerp rond is. Dat gebeurt
hetzelfde, of de laatste stap nu in de takenlijst, in de parafeerkaart of door de
aanvragende app gezet is.

## 6. Routes van voor de flow-engine

Tot 7 december 2026 liepen routes op een eigen motor in decidiq, met stappen als
`decision-stage`-rijen. Die motor bestaat niet meer. De rijen blijven leesbaar als
geschiedenis. Een onderwerp dat halverwege zo'n route stond, beweegt niet meer
vanzelf: verstuur het opnieuw, en de nieuwe run neemt het over. Tot dat gebeurt,
houdt een open oude stap het onderwerp nog vast bij de vraag of het rond is.

---

# Approval routes (English)

An approval route is a series of steps along a decision, an agenda item, a
document or a case. It runs on OpenRegister's flow engine: sending it starts one
run on the subject, and every step is a task of that run, shown in OpenRegister's
task list and in the approval card on the subject.

- **Sending**: from a template, or from named people (one endorsement step each).
  One open route per subject; a subject can be sent again once its route ended.
- **Who acts**: the person a step names; for a body or role, whoever holds it now;
  an absent person's substitute; a delegate signing under an effective mandate
  for the named person. Nobody else, an administrator included.
- **Verbs**: an advisory step completes with `advised`, an endorsement with
  `endorsed`, a decisive step with `approved`; every step can be `rejected` or
  `returned` (to an earlier step, or to the sender), always with a reason. Steps
  sharing an order run side by side and all must agree.
- **Intake**: `ontvankelijk` or `niet-ontvankelijk` with a ground; the latter ends
  the route at intake.
- **Committee step**: the subject goes on the committee's next regular meeting;
  the committee's decision there (adopted or rejected) settles the step.
- **Clearance**: `GET /apps/decidiq/api/approval-routes/clearance` answers whether
  every required route has concluded and, if not, what it waits on;
  `GET /apps/decidiq/api/approval-routes/steps` lists the steps.
- **Conclusion**: `ApprovalRouteConcludedEvent` is raised once when the run ends.
- **Older routes**: the stage engine that ran routes before 7 December 2026 is
  gone. Its `decision-stage` rows stay readable as history; a subject half-way on
  it is sent again to continue.
