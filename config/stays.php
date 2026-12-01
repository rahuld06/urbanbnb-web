<?php

/*
| What gets checked at the door.
|   check_in   the guest, after scanning the host's QR: is the room as booked?
|   check_out  the host, after scanning the guest's QR: is the room as left?
| A "no" on any item is recorded, flagged to the other side and to admin.
*/
return [
    'check_in' => [
        'matches_photos' => 'The room matches the photos and description',
        'clean' => 'Clean and ready (bed made, bathroom clean)',
        'amenities' => 'The amenities listed are there and working',
        'utilities' => 'Water, electricity and Wi-Fi are working',
        'access' => 'I have the keys / access I need',
    ],

    'check_out' => [
        'clean' => 'Left in normal condition (no unusual mess)',
        'keys' => 'Keys / access cards returned',
        'no_damage' => 'No damage to the room, furniture or fittings',
        'appliances' => 'Appliances and fittings working',
        'nothing_missing' => 'Nothing missing (linen, towels, items listed)',
    ],

    'check_out_max_photos' => 5,
];
