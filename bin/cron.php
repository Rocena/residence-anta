<?php
declare(strict_types=1);

/** Facultatif : crée les échéances chaque nuit. Sinon, la première visite du jour s'en charge. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
Rent::daily();
