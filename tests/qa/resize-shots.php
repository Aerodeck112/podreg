<?php

// Reduce capturile mai late de 1200 px la 1200 px (JPEG q55). Rulare: php tests/qa/resize-shots.php
foreach (glob(__DIR__.'/../../docs/screenshots/qa/*.jpg') as $f) {
    [$w, $h] = getimagesize($f);
    if ($w > 1200) {
        imagejpeg(imagescale(imagecreatefromjpeg($f), 1200, (int) round($h * 1200 / $w)), $f, 55);
        echo "redus: $f\n";
    }
}
