<?php

declare(strict_types=1);

// The screens for managing the installation, approved on 22 December 2026 (DS-0).
return [
    'title' => 'Admin',
    'label' => 'Admin',
    'back' => 'Back to the books',
    'account' => 'Your account',
    'account_short' => 'Account',
    'sign_out' => 'Sign out',
    'nav' => 'Admin',
    'nav_overview' => 'Overview',

    'overview' => [
        'title' => 'Overview',
        'intro' => 'What applies to everybody on this server. The bookkeeping itself is arranged per administration.',
        'enabled' => ':name is on.',
    ],

    'attention' => [
        'title' => 'Needs your attention',
        'installed' => ':name is installed',
        'installed_text' => 'Stays off until you see what it may do and turn it on. By :maker.',
        'review' => 'Review and turn on',
        'nothing' => 'Nothing waiting for you',
        'nothing_text' => 'When something needs your attention, you will see it here.',
    ],

    'parts' => 'Sections',
    'extensions' => 'Extensions',
    'extensions_count' => ':on on, :off off',

    'maker' => ':author (:vendor)',
    'openbalans' => 'Openbalans',

    'log' => [
        'title' => 'Latest in the security log',
        'empty' => 'The security log holds no sign-ins, changes or refusals.',
        'today' => 'Today :time',
        'yesterday' => 'Yesterday :time',
        'date' => 'D MMM YYYY HH:mm',
        'not_done' => ', did not succeed',
        'events' => [
            'sign_in' => [
                'with_password' => 'Signed in with password and app code',
                'with_passkey' => 'Signed in with passkey',
                'sign_out' => 'Signed out',
                'confirm' => 'Confirmed with password and app code',
                'confirm_with_passkey' => 'Confirmed with passkey',
                'revoke' => 'Ended a sign-in',
            ],
            'extensions' => [
                'list' => 'Viewing the extensions',
                'view' => 'Viewing an extension: :subject',
                'enable' => 'Extension turned on: :subject',
                'disable' => 'Extension turned off: :subject',
            ],
            'account' => [
                'add_passkey' => 'Passkey added',
                'remove_passkey' => 'Passkey removed',
                'rename_passkey' => 'Passkey renamed',
                'change_password' => 'Password changed',
                'remove_password' => 'Password removed',
                'set_app' => 'App for codes set up',
                'renew_recovery_codes' => 'New recovery codes made',
            ],
            'users' => [
                'list' => 'Viewing all people',
                'invite' => 'Somebody invited',
                'withdraw_invitation' => 'Invitation withdrawn',
                'grant_right' => 'Right given',
                'revoke_right' => 'Right taken away',
                'block' => 'Somebody blocked',
                'unblock' => 'Block lifted',
                'create_recovery_link' => 'Recovery link made',
                'recover' => 'Access recovered',
            ],
            'administrations' => [
                'list_all' => 'Viewing all administrations',
                'create' => 'Administration created',
                'create_for_owner' => 'Administration created for an owner',
                'assign_owner' => 'Owner assigned',
                'invite_owner' => 'Owner invited',
                'withdraw_invitation' => 'Invitation for owner withdrawn',
                'rename' => 'Administration renamed',
            ],
            'invitations' => [
                'accept' => 'Invitation accepted',
                'accept_as_new' => 'Invitation accepted with a new account',
            ],
            'installation' => [
                'start' => 'Installation started',
                'view_security_log' => 'Viewing the security log',
                'view_settings' => 'Viewing the settings',
            ],
        ],
    ],

    'extension' => [
        'title' => 'Turn on :name',
        'lead' => 'First read what this extension may do.',
        'back' => 'Overview',
        'foreign' => 'Not from Openbalans',
        'foreign_text' => 'Made by :maker. We have not checked this extension. Only turn it on if you trust its maker.',
        'package' => 'Package :package, version :version',
        'may' => 'What it may do',
        'may_not' => 'What it may not do',
        'new' => 'New',
        'new_hint' => 'since you last turned it on',
        'for' => 'For which administrations',
        'all' => 'All administrations',
        'all_hint' => 'Also administrations that are added later',
        'chosen' => 'Only chosen administrations',
        'chosen_hint' => 'Tick the ones below.',
        'none' => 'There are no administrations yet.',
        'all_ignored' => 'With all administrations, these ticks do not count.',
        'trust' => 'I know this extension is not from Openbalans and I trust its maker',
        'enable' => 'Turn on',
        'cancel' => 'Cancel',
        'footnote' => 'Turning on and off goes into the security log.',
    ],

    'refusals' => [
        'untrusted_maker' => [
            'title' => 'Tick that you trust the maker',
            'meaning' => 'This extension is not from Openbalans. It is still off.',
            'advice' => 'Read who made it. If you trust them, tick that and turn it on.',
        ],
        'choose_administrations' => [
            'title' => 'Choose for which administrations',
            'meaning' => 'No administration was chosen. The extension is still off.',
            'advice' => 'Choose all administrations, or tick at least one.',
        ],
        'capabilities_changed' => [
            'title' => 'This extension now asks for something else',
            'meaning' => 'What it may do changed since you opened this page, for example after an update. It is still off.',
            'advice' => 'Read again below what it may do, then turn it on.',
        ],
        'needs_fresh_sign_in' => [
            'title' => 'Sign in again',
            'meaning' => 'You can turn on an extension up to five minutes after signing in. It is still off.',
            'advice' => 'Sign out and in again, then come back to this page.',
            'button' => 'Sign out and sign in again',
        ],
        'invalid_input' => [
            'title' => 'This form is not right',
            'meaning' => 'We could not read what you chose. The extension is still off.',
            'advice' => 'Choose again and try once more.',
        ],
    ],
];
