<?php

// Malgache : texte français d'origine => traduction. Les corrections admin (base) passent devant.
// Les repères {1} et <1>…</1> doivent être conservés ; leur place peut changer.
// Premier jet à faire relire par une personne native.
$catalogue = [];
foreach (glob(__DIR__ . '/mg/*.php') as $file) {
    $catalogue += require $file;
}

return $catalogue;
