<?php

declare(strict_types=1);

// What an extension may and may not do, as the screen shows it before turning it on (ADR-0017).
return [
    'may' => [
        'read' => 'Gegevens inzien in de administraties waarvoor ze aan staat, ook de namen van de leden.',
        'propose' => 'Voorstellen doen, die iemand nog moet goedkeuren.',
        'post' => 'Definitief boeken.',
        'manage' => 'Instellingen van de administratie beheren, zoals rekeningen en dagboeken.',
        'internet' => 'Contact maken met een dienst op internet.',
    ],
    'may_not' => [
        'read' => 'Geen gegevens inzien.',
        'propose' => 'Geen voorstellen doen.',
        'post' => 'Niet definitief boeken.',
        'manage' => 'Geen instellingen van de administratie beheren.',
        'internet' => 'Geen contact maken met een dienst op internet.',
        'people' => 'Nooit mensen toevoegen, wijzigen of verwijderen.',
        'rights' => 'Nooit rechten of rollen geven of afnemen.',
        'extensions' => 'Nooit andere extensies aan- of uitzetten.',
    ],
];
