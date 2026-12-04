<?php

declare(strict_types=1);

$im = imagecreatetruecolor(400, 400);
imagefilledrectangle($im, 0, 0, 399, 399, imagecolorallocate($im, 245, 240, 225));
imagefilledellipse($im, 200, 200, 260, 260, imagecolorallocate($im, 200, 150, 40));
imagepng($im, __DIR__ . '/../temp-upload-test.png', 9);
echo 'written ' . filesize(__DIR__ . '/../temp-upload-test.png') . " bytes\n";
