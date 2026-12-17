<?php

/*
| Shooting a 360° photo with the phone's camera, inside the app. The photos are
| stitched on this server with the free Hugin tools, which must be installed.
| Off, the feature is hidden everywhere.
*/

return [
    'enabled' => (bool) env('CAMERA_360_ENABLED', false),

    // Folder holding the Hugin programs, when they are not on the system path.
    'bin' => env('HUGIN_BIN_PATH'),

    // Width of the finished panorama; its height is always half.
    'width' => (int) env('CAMERA_360_WIDTH', 6000),

    // Fewest and most photos in one capture. The app asks for 34 directions,
    // and leaving any out leaves a hole in the panorama.
    'min_frames' => 34,
    'max_frames' => 40,

    // Sideways angle one upright phone photo covers, in degrees. Hugin refines it.
    'field_of_view' => 45,
];
