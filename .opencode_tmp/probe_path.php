<?php
// Throwaway probe #4: literal copy of caBundle()'s tail, to find the mismatch.
$base = 'E:\wamp64\www\methofresh.com';
$asFunction = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'storage'
    . DIRECTORY_SEPARATOR . 'certs' . DIRECTORY_SEPARATOR . 'cacert.pem';

$asLiteral = 'E:\wamp64\www\methofresh.com' . DIRECTORY_SEPARATOR . 'storage'
    . DIRECTORY_SEPARATOR . 'certs' . DIRECTORY_SEPARATOR . 'cacert.pem';

$asDq = "E:\wamp64\www\methofresh.com" . DIRECTORY_SEPARATOR . 'storage'
    . DIRECTORY_SEPARATOR . 'certs' . DIRECTORY_SEPARATOR . 'cacert.pem';

echo 'function: ', var_export($asFunction, true), "\n";
echo 'literal : ', var_export($asLiteral, true), "\n";
echo 'dq      : ', var_export($asDq, true), "\n";
echo 'f===l: ', var_export($asFunction === $asLiteral, true), "\n";
echo 'f===d: ', var_export($asFunction === $asDq, true), "\n";
echo 'l===d: ', var_export($asLiteral === $asDq, true), "\n";
echo 'len f/l/d: ', strlen($asFunction), '/', strlen($asLiteral), '/', strlen($asDq), "\n";
echo 'bytes f: ', bin2hex(substr($asFunction, 0, 12)), "\n";
echo 'bytes l: ', bin2hex(substr($asLiteral, 0, 12)), "\n";
