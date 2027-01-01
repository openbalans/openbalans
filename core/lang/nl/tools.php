<?php

declare(strict_types=1);

// What each action does, for agents (MCP-1). Plain language, as for somebody who does not know the screens.
return [
    'accounts' => [
        'list' => 'Geeft alle rekeningen van het rekeningschema, ook de geblokkeerde, met code, naam, soort en RGS-codes.',
    ],
    'administrations' => [
        'list' => 'Geeft het nummer en de naam van elke administratie waarin je mag werken. Geef dat nummer als "administration" mee aan elke andere tool.',
    ],
    'entries' => [
        'delete_draft' => 'Verwijdert een concept-boeking. Een definitieve boeking blijft altijd staan.',
        'draft' => 'Maakt een concept-boeking. Die telt pas mee nadat een mens haar in de app definitief maakt.',
        'list' => 'Geeft boekingen, vijftig per pagina en de nieuwste eerst, eventueel per dagboek, status of periode.',
        'update_draft' => 'Wijzigt een concept-boeking. Een definitieve boeking verandert nooit.',
        'view' => 'Geeft één boeking met al haar regels en waar ze vandaan komt.',
    ],
    'journals' => [
        'list' => 'Geeft alle dagboeken, zoals bank, kas en memoriaal.',
    ],
];
