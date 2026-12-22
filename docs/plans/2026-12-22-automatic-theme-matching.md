# Automatische themakoppeling

Doel: de bestaande achterstand verwerken en nieuwe fiches automatisch koppelen. Frederik koos op 22 december 2026 voor automatische verwerking, ter vervanging van de verplichte git-review uit het eerdere vervalplan.

De kalender en geredigeerde koppelingen blijven in themes.json. Automatische aanvullingen en de verwerkingsstatus staan in de database en overleven releases. Een fiche krijgt één beoordeling tegen de volledige themacatalogus. Een hash van die catalogus maakt herbeoordeling na themawijzigingen mogelijk. Publicatie en inhoudelijke wijzigingen zetten de beoordeling opnieuw open.

## Uitvoering

- [x] Regressietests laten falen voor verwerking, geldige lege uitkomsten, fouten, concepten, herhaling en veranderde thema's.
- [x] Kolommen toevoegen voor beoordeling en herkomst van koppelingen; een matcher en begrensd consolecommando bouwen met de bestaande Anthropic-integratie.
- [x] Import bewaart automatische aanvullingen; gezondheidscontrole telt werkelijke achterstand en negeert legitieme aanvullingen bij driftcontrole.
- [x] Elk uur verwerken, zonder overlappende rondes; bestaande koppelingen behouden en mislukkingen opnieuw proberen.
- [x] Gerichte tests en formatter uitvoeren; controleer ook cache-invalidatie, herpublicatie en deploybestendigheid.
- [ ] Productieachterstand verwerken en gezondheidscontrole opnieuw uitvoeren na deployment. SSH werkt inmiddels; Forge CLI geeft Forbidden.

Geen destructieve databasecommando's, geen wijzigingen aan andere projecten, geen geheimen in uitvoer. De oude handmatige suggestieroute blijft bruikbaar maar mag geen onvolledige ronde als voltooid markeren.

## Ingebruikname

De gewone deploy moet de nieuwe migratie uitvoeren en nieuwe scheduler-code activeren. Draai daarna `php artisan themes:match-fiches --limit=1000` om de eerste beoordeling van de volledige catalogus af te ronden. Dit beoordeelt ook oude fiches eenmalig; bestaande koppelingen blijven behouden. Draai vervolgens `php artisan themes:match-fiches --dry-run` en `php artisan themes:health-check` om de resterende achterstand en de nieuwe gezondheidssnapshot te controleren. Het normale uurritme verwerkt maximaal 50 fiches per ronde.

Een lege matchlijst geldt als geslaagd. API-fouten, onbekende thema-slugs en fiches die tijdens de beoordeling wijzigen blijven open. Een gewijzigd thema of een gewijzigde/geherpubliceerde fiche komt opnieuw aan de beurt. De import verwijdert alleen geredigeerde koppelingen die uit het bronbestand verdwenen zijn; automatische aanvullingen blijven ook voor fiches in de prullenbak bewaard.

De onafhankelijke review vond twee reproduceerbare randgevallen: koppelingverlies bij prullenbak → import → terugzetten, en een wijziging via een eerder geladen fiche-object. Beide hebben een regressietest en zijn hersteld. De import beperkt verwijderingen in de SQL zelf tot geredigeerde koppelingen, zodat ook gelijktijdige automatische aanvullingen onder READ COMMITTED behouden blijven.

## Productiecontrole op 22 december 2026

SSH: `forge@167.71.72.117`; applicatie: `/home/forge/hartverwarmers.on-forge.com/current`. Actieve release: `5d52877` in `releases/84005348`. De nieuwe code is nog niet gedeployd. De bestaande gezondheidscontrole telt inmiddels 36 fiches na de datumstempel; horizon, lege aankomende thema's en drift zijn gezond.

PHP 8.5.14 is als CLI aanwezig. Website, queue worker `707400` en scheduler `1968094` gebruiken nog expliciet PHP 8.4. De huidige hoofdbranch bevat al `dcf78ad`, die PHP 8.5 vereist. Zet vóór deployment de site, worker en scheduler in Forge op PHP 8.5. De browserbesturing kan het overzicht lezen maar loopt vast op lege vervolgpagina's; SSH als forge heeft geen wachtwoordloze sudo voor deze configuratiebestanden. Er zijn geen runtime-instellingen of productiecode gewijzigd.
