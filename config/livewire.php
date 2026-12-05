<?php

/*
| Only what differs from Livewire's defaults; the rest is merged in from the
| package. Uploads in the admin panel go through here first, so this is the
| ceiling for any one file. Each field still sets its own, smaller limit
| (the bulk import's photo ZIP is the largest at 100 MB, which is also the
| server's PHP and nginx limit).
*/
return [
    'temporary_file_upload' => [
        'disk' => null,
        'rules' => ['required', 'file', 'max:102400'],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 15,
        'cleanup' => true,
    ],
];
