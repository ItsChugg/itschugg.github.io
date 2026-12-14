<?php
// Omniverse login settings. On the server this file is /etc/omniverse/config.php,
// outside the website folder, so nobody can download it. This copy in the repo is only an example.
return [
    // The catchphrase everyone types to log in. Capital letters and spaces at the ends don't matter.
    'catchphrase' => 'CHANGE ME',

    // The names people pick from when logging in (shown in a dropdown). The name is used to
    // show who saved what. Leave the list empty to let people type any name instead.
    'users' => ['ItsChugg'],

    // true = anyone can look at the map without logging in (but not save).
    // false = the whole map is hidden until you log in.
    'public_view' => false,

    // Where the map, its history and logins are kept (outside the website folder).
    'data_dir' => '/var/lib/omniverse',

    // Websites allowed to send saves to this script (where the editor page lives).
    'allowed_origins' => ['https://itschu.gg', 'https://www.itschu.gg'],

    // How many old versions to keep in History.
    'history_keep' => 500,
];
