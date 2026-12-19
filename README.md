<p align="center">
  <a href="https://openbalans.nl"><img src="https://github.com/openbalans.png" alt="Logo van Openbalans" width="160"></a>
</p>

<h1 align="center">Openbalans</h1>

<p align="center">Gratis, open boekhoudsoftware voor ondernemers en boekhouders in Nederland.</p>

<p align="center">
  <a href="https://openbalans.nl">Website</a> ·
  <a href="https://openbalans.nl/manifest">Manifest</a> ·
  <a href="https://github.com/openbalans/openbalans/issues">Issues</a>
</p>

> [!NOTE]
> Openbalans is in de ontwerpfase. Deze repository bevat alleen de technische basis, nog zonder functies. De bouw van de kern staat gepland voor januari 2027.

Wat Openbalans voor je doet en hoe het zich verhoudt tot andere pakketten, lees je op [openbalans.nl](https://openbalans.nl). Deze README gaat over de techniek.

## Uitgangspunten

- **Kleine kern, de rest is een extensie.** Grootboek, btw, relaties, openstaande posten en documenten zitten in de kern. Facturen, bank, webshops en aangifte komen als extensies.
- **Definitief is definitief.** Een definitieve boeking wijzigt of verdwijnt nooit. Corrigeren doe je met een tegenboeking.
- **Eén actie, drie ingangen.** Scherm, API en MCP gebruiken dezelfde acties met dezelfde rechten.
- **AI doet voorstellen, een mens beslist.** AI staat uit tot de beheerder een dienst kiest. Dat kan ook een lokaal model zijn.
- **Mobiel eerst.** Elke handeling werkt op een scherm van 360 pixels breed.

## Techniek

| Onderdeel | Keuze |
| --- | --- |
| Taal en framework | PHP 8.4 of nieuwer, Laravel 13 |
| Schermen | Blade, htmx 4 en een eigen design system op Tailwind CSS 4 |
| Database | PostgreSQL 17 of nieuwer aanbevolen; MySQL, MariaDB, SQL Server en SQLite ook ondersteund |
| API, MCP en AI | Laravel Passport, `laravel/mcp` en `laravel/ai` |
| Tests | Pest, Larastan en Playwright |

Zelf draaien kan straks op een server met PHP, een database, cron en een achtergrondproces. Eenvoudige webhosting zonder SSH-toegang, of waar geen achtergrondproces mag blijven draaien, is niet genoeg.

### Opbouw

De kern bestaat uit losse Composer-pakketten in `packages/`. Ze zijn nu nog leeg; dit komt erin:

| Pakket | Inhoud |
| --- | --- |
| `platform` | Accounts, rechten, instellingen, extensies, beheer en updates |
| `ui` | Design tokens, componenten en stijlgids |
| `contracts` | Gebeurtenissen, interfaces en testset voor extensies |
| `ledger` | Grootboek, btw, relaties, openstaande posten en periodes |
| `api` en `mcp` | Twee ingangen op dezelfde acties |

Een extensie praat alleen via `contracts` met de kern en raakt nooit rechtstreeks de tabellen van `ledger`.

### Lokaal draaien

Je hebt PHP 8.4 met BCMath, GMP en SQLite, Composer 2.10 en Node 24 of nieuwer nodig.

```bash
composer setup
composer check
```

`composer setup` installeert alles en maakt een SQLite-database aan. `composer check` draait de codecontroles en de tests.

## Zo bouwen we

AI-agents schrijven een groot deel van de code. Daarom gelden vanaf de eerste commit deze regels:

- Een agent keurt nooit eigen werk goed. Een mens keurt elke pull request goed, en bij boekregels en btw ook een boekhouder.
- De volledige testset van de kern draait op elke ondersteunde database.
- Testgegevens zijn verzonnen of onherkenbaar gemaakt, nooit rechtstreeks uit een echte administratie.

## Meedoen

Code bijdragen kan nog niet, meedenken wel. Vertel in een [issue](https://github.com/openbalans/openbalans/issues) wat je mist in je huidige pakket, of [meld je aan](https://openbalans.nl/#aanmelden) voor nieuws. Vooral ervaring van boekhouders en fiscalisten is welkom.

Zet geen echte administratiegegevens in een issue.

## Licentie

Openbalans komt uit onder de [MIT-licentie](LICENSE). De naam Openbalans en het logo vallen daar niet onder.
