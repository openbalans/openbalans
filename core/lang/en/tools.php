<?php

declare(strict_types=1);

// What each action does, for agents (MCP-1). Plain language, as for somebody who does not know the screens.
return [
    'accounts' => [
        'list' => 'Gives all accounts of the chart of accounts, also the blocked ones, with code, name, type and RGS codes.',
    ],
    'administrations' => [
        'list' => 'Gives the number and name of each administration you may act in. Give that number as "administration" to every other tool.',
    ],
    'entries' => [
        'delete_draft' => 'Deletes a draft entry. A final entry always stays.',
        'draft' => 'Makes a draft entry. It only counts once a person finalizes it in the app.',
        'list' => 'Gives entries, fifty per page and the newest first, optionally by journal, status or period.',
        'update_draft' => 'Changes a draft entry. A final entry never changes.',
        'view' => 'Gives one entry with all its lines and where it came from.',
    ],
    'journals' => [
        'list' => 'Gives all journals, such as bank, cash and general journal.',
    ],
];
