<?php
// Omniverse login settings. This file runs on the server, so visitors cannot read it.
// After editing, upload it next to index.html and api.php.
return [
    // The catchphrase everyone types to log in. Capital letters and spaces at the ends don't matter.
    'catchphrase' => 'CHANGE ME',

    // Usernames allowed to log in. Leave the list empty to allow any name (the name is
    // only used to show who saved what).
    'users' => ['Russell'],

    // true = anyone can look at the map without logging in (but not save).
    // false = the whole map is hidden until you log in.
    'public_view' => false,

    // Where the map, its history and logins are kept. On evolutionary.wiki this is a
    // Docker volume outside the website folder. The files are also written so they
    // cannot be downloaded even if the folder were reachable from the web.
    'data_dir' => getenv('OMNIVERSE_DATA') ?: (__DIR__ . '/data'),

    // How many old versions to keep in History.
    'history_keep' => 500,
];
