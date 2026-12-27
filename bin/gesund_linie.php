<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => '3D-Drucker (Creality2Lox)',
    'bibliothek' => 'html/cr_lib.php',
    'lage' => 'cr_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('creality.json' => '.backup.json'),
    'vorher' => function () { cr_config_erzeugen_erlauben(false); },
);
