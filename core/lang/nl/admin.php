<?php

declare(strict_types=1);

// The screens for managing the installation, approved on 22 December 2026 (DS-0).
return [
    'title' => 'Beheer',
    'label' => 'Beheer',
    'back' => 'Terug naar de boekhouding',
    'account' => 'Je account',
    'account_short' => 'Account',
    'sign_out' => 'Uitloggen',
    'nav' => 'Beheer',
    'nav_overview' => 'Overzicht',

    'overview' => [
        'title' => 'Overzicht',
        'intro' => 'Wat voor iedereen op deze server geldt. De boekhouding zelf regel je per administratie.',
        'enabled' => ':name staat aan.',
    ],

    'attention' => [
        'title' => 'Vraagt je aandacht',
        'installed' => ':name is geïnstalleerd',
        'installed_text' => 'Staat uit tot je bekijkt wat ze mag en haar aanzet. Van :maker.',
        'review' => 'Bekijken en aanzetten',
        'nothing' => 'Niets dat op je wacht',
        'nothing_text' => 'Vraagt iets je aandacht, dan zie je het hier.',
    ],

    'parts' => 'Onderdelen',
    'extensions' => 'Extensies',
    'extensions_count' => ':on aan, :off uit',

    'maker' => ':author (:vendor)',
    'openbalans' => 'Openbalans',

    'log' => [
        'title' => 'Laatst in het beveiligingslog',
        'empty' => 'Het beveiligingslog heeft geen inlogs, wijzigingen of weigeringen.',
        'today' => 'Vandaag :time',
        'yesterday' => 'Gisteren :time',
        'date' => 'D MMM YYYY HH:mm',
        'not_done' => ', niet gelukt',
        'events' => [
            'sign_in' => [
                'with_password' => 'Ingelogd met wachtwoord en app-code',
                'with_passkey' => 'Ingelogd met passkey',
                'sign_out' => 'Uitgelogd',
                'confirm' => 'Bevestigd met wachtwoord en app-code',
                'confirm_with_passkey' => 'Bevestigd met passkey',
                'revoke' => 'Een inlog beëindigd',
            ],
            'extensions' => [
                'list' => 'Extensies bekijken',
                'view' => 'Een extensie bekijken: :subject',
                'enable' => 'Extensie aangezet: :subject',
                'disable' => 'Extensie uitgezet: :subject',
            ],
            'account' => [
                'add_passkey' => 'Passkey toegevoegd',
                'remove_passkey' => 'Passkey verwijderd',
                'rename_passkey' => 'Passkey hernoemd',
                'change_password' => 'Wachtwoord gewijzigd',
                'remove_password' => 'Wachtwoord verwijderd',
                'set_app' => 'App voor codes ingesteld',
                'renew_recovery_codes' => 'Nieuwe herstelcodes gemaakt',
            ],
            'users' => [
                'list' => 'Alle mensen bekijken',
                'invite' => 'Iemand uitgenodigd',
                'withdraw_invitation' => 'Uitnodiging ingetrokken',
                'grant_right' => 'Recht gegeven',
                'revoke_right' => 'Recht afgenomen',
                'block' => 'Iemand geblokkeerd',
                'unblock' => 'Blokkade opgeheven',
                'create_recovery_link' => 'Herstellink gemaakt',
                'recover' => 'Toegang hersteld',
            ],
            'administrations' => [
                'list_all' => 'Alle administraties bekijken',
                'create' => 'Administratie aangemaakt',
                'create_for_owner' => 'Administratie aangemaakt voor een eigenaar',
                'assign_owner' => 'Eigenaar toegewezen',
                'invite_owner' => 'Eigenaar uitgenodigd',
                'withdraw_invitation' => 'Uitnodiging voor eigenaar ingetrokken',
                'rename' => 'Administratie hernoemd',
            ],
            'invitations' => [
                'accept' => 'Uitnodiging aangenomen',
                'accept_as_new' => 'Uitnodiging aangenomen met een nieuw account',
            ],
            'installation' => [
                'start' => 'Installatie gestart',
                'view_security_log' => 'Het beveiligingslog bekijken',
                'view_settings' => 'De instellingen bekijken',
            ],
        ],
    ],

    'extension' => [
        'title' => ':name aanzetten',
        'lead' => 'Lees eerst wat deze extensie mag.',
        'back' => 'Overzicht',
        'foreign' => 'Niet van Openbalans',
        'foreign_text' => 'Gemaakt door :maker. Wij hebben deze extensie niet gecontroleerd. Zet haar alleen aan als je de maker vertrouwt.',
        'package' => 'Pakket :package, versie :version',
        'may' => 'Wat ze mag',
        'may_not' => 'Wat ze niet mag',
        'new' => 'Nieuw',
        'new_hint' => 'sinds je haar de vorige keer aanzette',
        'for' => 'Voor welke administraties',
        'all' => 'Alle administraties',
        'all_hint' => 'Ook administraties die later bijkomen',
        'chosen' => 'Alleen gekozen administraties',
        'chosen_hint' => 'Vink hieronder aan voor welke.',
        'none' => 'Er zijn nog geen administraties.',
        'all_ignored' => 'Bij alle administraties tellen deze vinkjes niet.',
        'trust' => 'Ik weet dat deze extensie niet van Openbalans is en vertrouw de maker',
        'enable' => 'Aanzetten',
        'cancel' => 'Annuleren',
        'footnote' => 'Aan- en uitzetten komt in het beveiligingslog.',
    ],

    'refusals' => [
        'untrusted_maker' => [
            'title' => 'Vink aan dat je de maker vertrouwt',
            'meaning' => 'Deze extensie is niet van Openbalans. Ze staat nog uit.',
            'advice' => 'Lees wie haar maakte. Vertrouw je die, vink dat dan aan en zet haar aan.',
        ],
        'choose_administrations' => [
            'title' => 'Kies voor welke administraties',
            'meaning' => 'Er is geen administratie gekozen. De extensie staat nog uit.',
            'advice' => 'Kies alle administraties, of vink er minstens één aan.',
        ],
        'capabilities_changed' => [
            'title' => 'Deze extensie vraagt nu iets anders',
            'meaning' => 'Wat ze mag is veranderd sinds je deze pagina opende, bijvoorbeeld door een update. Ze staat nog uit.',
            'advice' => 'Lees hieronder opnieuw wat ze mag, en zet haar dan aan.',
        ],
        'needs_fresh_sign_in' => [
            'title' => 'Log opnieuw in',
            'meaning' => 'Een extensie aanzetten kan tot vijf minuten nadat je bent ingelogd. Ze staat nog uit.',
            'advice' => 'Log uit en weer in, en kom dan terug naar deze pagina.',
            'button' => 'Uitloggen en opnieuw inloggen',
        ],
        'invalid_input' => [
            'title' => 'Dit formulier klopt niet',
            'meaning' => 'We konden niet lezen wat je koos. De extensie staat nog uit.',
            'advice' => 'Kies opnieuw en probeer het nog eens.',
        ],
    ],
];
