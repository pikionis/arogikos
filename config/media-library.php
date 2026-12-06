<?php

declare(strict_types=1);

/*
| Only the keys this app changes. The package merges its own defaults
| underneath, so everything not listed here keeps the package value.
*/

return [
    // Short gallery videos go up to 40 MB (see GalleryController); the
    // package default of 10 MB would refuse them after the upload finished.
    'max_file_size' => 1024 * 1024 * 50,
];
