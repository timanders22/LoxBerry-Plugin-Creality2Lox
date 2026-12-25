<?php
/** Schaubild der Linie: was gezeigt und bedient wird. Zeichnen, Pruefen und Senden macht schaubild.php. */
if (!function_exists('cr_config')) {
    $cr_schau_ort = basename(dirname(__DIR__)) === 'plugins' ? dirname(__DIR__, 3) . '/html/plugins/' . basename(__DIR__) : dirname(__DIR__) . '/html';
    require_once $cr_schau_ort . '/cr_lib.php';
}
if (PHP_SAPI !== 'cli' && realpath((string) $_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) { http_response_code(403); exit; }

if (!function_exists('cr_schaubild')) {

function cr_schaubild()
{
    $c = cr_config(false);
    $st = cr_zustand_lesen();
    $lauf = cr_lauf_lesen();
    $w = cr_werte($st, $lauf);
    $status = $w['STATUS'];
    $laeuft = in_array($status, array(1, 2), true);
    $ts = $st === null ? null : (int) $st['ts'];
    $ende = $laeuft && $w['RESTZEIT'] !== null && $w['RESTZEIT'] > 0 ? $ts + 60 * (int) $w['RESTZEIT'] : null;
    $ring = function ($name, $ist, $soll, $heiz, $max) {
        $an = $soll !== null && $soll > 0;
        return array('name' => $name, 'wert' => $ist, 'einheit' => '°C', 'min' => 0, 'max' => max($max, (float) $ist, (float) $soll),
            'art' => $an && $ist !== null && abs($ist - $soll) <= 3 ? 'gut' : '',
            'unter' => $an ? ($heiz === null ? '' : sprintf(cr_t('BILD.HEIZT'), (int) $heiz)) : ($soll === null ? '' : cr_t('BILD.HEIZUNG_AUS')),
            'marken' => $an ? array(array('name' => cr_t('BILD.SOLL'), 'wert' => $soll)) : array());
    };
    $ringe = array();
    $karten = array();
    $spuren = array();
    if ($st !== null) {
        $ringe[] = array('name' => cr_feld_kachel('FORTSCHRITT'), 'wert' => $w['FORTSCHRITT'], 'einheit' => '%', 'min' => 0, 'max' => 100,
            'art' => (int) $w['FEHLER'] === 1 ? 'schlecht' : ($status === 2 ? 'warn' : (in_array($status, array(1, 3), true) ? 'gut' : 'grau')),
            'unter' => $w['STATUSTEXT'] . ($ende !== null ? ', ' . sprintf(cr_t('BILD.NOCH'), schaubild_dauer(60 * (int) $w['RESTZEIT'], cr_schaubild_linie())) : ''));
        $ringe[] = $ring(cr_feld_kachel('DUESE'), $w['DUESE'], $w['DUESESOLL'], $w['DUESELEISTUNG'], 300);
        $ringe[] = $ring(cr_feld_kachel('BETT'), $w['BETT'], $w['BETTSOLL'], $w['BETTLEISTUNG'], 120);
        if ($w['KAMMER'] !== null) { $ringe[] = $ring(cr_feld_kachel('KAMMER'), $w['KAMMER'], $w['KAMMERSOLL'], $w['KAMMERHEIZUNG'], 80); }
        $x = array(
            array(cr_feld_kachel('AUFTRAG'), (string) $w['AUFTRAG'] === '' ? '–' : (string) $w['AUFTRAG']),
            array(cr_feld_kachel('SCHICHT'), $w['SCHICHT'] === null || $w['SCHICHTEN'] === null ? '–' : sprintf(cr_t('BILD.VON'), $w['SCHICHT'], $w['SCHICHTEN'])),
            array(cr_feld_kachel('DRUCKZEIT'), $w['DRUCKZEIT'] === null ? '–' : schaubild_dauer(60 * (int) $w['DRUCKZEIT'], cr_schaubild_linie())),
            array(cr_feld_kachel('FILAMENT'), schaubild_mit($w['FILAMENT'], array('einheit' => 'm', 'stellen' => 2), cr_schaubild_linie())));
        $karten[] = array('name' => cr_t('BILD.K_DRUCK'), 'text' => (string) $w['STATUSTEXT'], 'lage' => (int) $w['FEHLER'] === 1 ? 'fehler' : ($status === 2 ? 'warn' : ($status === 1 ? 'an' : 'aus')),
            'werte' => $x, 'regler' => array('pause', 'fortsetzen', 'abbrechen'));
        $l = array();
        foreach (array('LHOTEND', 'LFAN0', 'LFAN1', 'LFAN2', 'LKAMMER') as $k) { if ($w[$k] !== null) { $l[] = array(cr_feld_kachel($k), schaubild_mit((float) $w[$k], array('einheit' => '%'), cr_schaubild_linie())); } }
        $karten[] = array('name' => cr_t('BILD.K_GERAET'), 'text' => $lauf['ok'] ? cr_t('BILD.ERREICHBAR') : cr_t('BILD.STUMM'), 'lage' => $lauf['ok'] ? 'an' : 'weg', 'werte' => $l, 'regler' => array('licht', 'notaus'));
        for ($n = 1; $n <= CR_CFS_MAX; $n++) {
            if ((int) $w['CFS' . $n . 'VERB'] !== 1) { continue; }
            $f = array();
            foreach (array('A', 'B', 'C', 'D') as $k) {
                $b = $w['CFS' . $n . $k . 'BELEGT'];
                $r = $w['CFS' . $n . $k . 'REST'];
                $f[] = array(sprintf(cr_t('BILD.FACH'), $k), $b === null ? '–' : ((int) $b === 1 ? $w['CFS' . $n . $k . 'TYP'] . ($r === null ? '' : ', ' . sprintf(cr_t('BILD.REST'), $r)) : cr_t('BILD.FACH_LEER')));
            }
            $karten[] = array('name' => sprintf(cr_t('BILD.K_BOX'), $n), 'lage' => 'an', 'werte' => $f, 'text' => schaubild_mit($w['CFS' . $n . 'TEMP'], array('einheit' => '°C', 'stellen' => 1), cr_schaubild_linie())
                . ' · ' . sprintf(cr_t('BILD.FEUCHTE'), schaubild_zahl($w['CFS' . $n . 'FEUCHTE'], 0, cr_schaubild_linie())));
        }
        if ($laeuft && $w['GESAMTZEIT'] !== null) {
            $start = $ts - 60 * (int) $w['GESAMTZEIT'];
            $s = array(array('von' => $start, 'bis' => $ts, 'art' => $status === 2 ? 'warn' : 'gut', 'text' => cr_t('BILD.GEDRUCKT')));
            if ($ende !== null) { $s[] = array('von' => $ts, 'bis' => $ende, 'art' => 'plan', 'text' => cr_t('BILD.ERWARTET')); }
            $spuren[] = array('name' => cr_t('BILD.K_DRUCK'), 'unter' => $ende === null ? cr_t('BILD.ENDE_OFFEN') : sprintf(cr_t('BILD.ENDE'), schaubild_wochentag($ende, cr_schaubild_linie()) . ' ' . date('H:i', $ende)), 'strecken' => $s);
        }
    }
    $von = $spuren ? $spuren[0]['strecken'][0]['von'] - 900 : 0;
    $teile = array(
        array('art' => 'ring', 'id' => 'druck', 'titel' => cr_t('BILD.T_DRUCK'), 'text' => cr_t('BILD.X_DRUCK'), 'ringe' => $ringe, 'leer' => cr_t('BILD.LEER')),
        array('art' => 'zeitleiste', 'id' => 'ablauf', 'titel' => cr_t('BILD.T_ABLAUF'), 'text' => cr_t('BILD.X_ABLAUF'), 'von' => $von, 'bis' => max((int) $ende, (int) $ts) + 900,
            'jetzt' => time(), 'spuren' => $spuren, 'leer' => cr_t($st === null ? 'BILD.LEER' : 'BILD.LEER_ABLAUF')),
        array('art' => 'karten', 'id' => 'geraet', 'titel' => cr_t('BILD.T_GERAET'), 'text' => cr_t('BILD.X_GERAET'), 'karten' => $karten, 'leer' => cr_t('BILD.LEER')));
    $hinweis = (string) $c['drucker_host'] === '' ? cr_grund_text('KEINE_ADRESSE') : ($lauf['ts'] > 0 && !$lauf['ok'] ? cr_grund_text($lauf['grund']) : '');
    if ($hinweis === '' && (int) $w['FEHLER'] === 1) { $hinweis = sprintf(cr_t('BILD.FEHLER'), $w['FEHLERTEXT']); }
    $basis = 'http://' . cr_host() . cr_endpunkt_pfad(array('token' => (string) $c['aktionstoken']));
    $regler = array(
        array('id' => 'pause', 'name' => cr_t('BEFEHL.K_PAUSE'), 'befehl' => 'pause', 'frage' => cr_t('BILD.F_PAUSE'), 'rueckmeldung' => false, 'http' => $basis . '&cmd=pause'),
        array('id' => 'fortsetzen', 'name' => cr_t('BEFEHL.K_FORTSETZEN'), 'befehl' => 'fortsetzen', 'rueckmeldung' => false, 'http' => $basis . '&cmd=fortsetzen'),
        array('id' => 'abbrechen', 'name' => cr_t('BEFEHL.K_ABBRECHEN'), 'befehl' => 'abbrechen', 'gefahr' => true, 'frage' => cr_t('BILD.F_ABBRECHEN'), 'rueckmeldung' => false, 'http' => $basis . '&cmd=abbrechen'),
        array('id' => 'licht', 'name' => cr_t('BEFEHL.K_LICHT'), 'befehl' => 'licht', 'wert' => $w['LICHT'], 'rueckmeldung' => (int) $c['abfragetakt'] <= 10, 'http' => $basis . '&cmd=licht&wert={w}'),
        array('id' => 'notaus', 'name' => cr_t('BEFEHL.K_NOTAUS'), 'befehl' => 'notaus', 'gefahr' => true, 'frage' => cr_t('BILD.F_NOTAUS'), 'rueckmeldung' => false, 'http' => $basis . '&cmd=notaus'));
    return array('stand' => $ts, 'alt_ab' => cr_lauf_grenze(), 'hinweis' => $hinweis, 'teile' => $teile, 'regler' => $regler);
}

function cr_schaubild_speichern($block)
{
    $c = cr_config();
    $c['schaubild'] = $block;
    return cr_config_speichern($c) ? true : cr_t('TEXT.SICH_SCHREIBFEHLER');
}

function cr_schaubild_sperre($befehl, $wert)
{
    $c = cr_config(false);
    $alle = cr_befehle();
    $b = isset($alle[$befehl]) ? $alle[$befehl] : null;
    if ($b === null) { return ''; }
    if ((string) $c['drucker_host'] === '') { return cr_grund_text('KEINE_ADRESSE'); }
    if (empty($c[$b['freigabe']])) { return cr_t('BILD.G_FREIGABE'); }
    $st = cr_zustand_lesen();
    $alter = cr_lauf_alter();
    if ($b['status'] === null || $st === null || $alter < 0 || $alter > cr_lauf_grenze() || in_array($st['status'], $b['status'], true)) { return ''; }
    return sprintf(cr_t('BILD.G_ZUSTAND'), cr_status_text($st['status']));
}

function cr_schaubild_linie()
{
    static $L = null;
    if ($L !== null) { return $L; }
    $L = array(
        't' => 'cr_t',
        'titel' => cr_t('TEXT.TITEL'),
        'bild' => 'cr_schaubild',
        'cfg' => function () { return cr_config(false); },
        'speichern' => 'cr_schaubild_speichern',
        'befehle' => function () {
            $bin = cr_bin_dir();
            if ($bin === '') { return array(); }
            $z = require $bin . '/befehle_zuordnung.php';
            foreach (array_keys($z['befehle']) as $n) {
                $z['befehle'][$n]['tun'] = function ($w, $t) use ($n) {
                    $q = cr_befehl_quittung(cr_befehl_ausfuehren($n, $w, 'oberflaeche'));
                    return array($q[0], $q[1] === '' ? '' : cr_grund_text($q[1]));
                };
            }
            return $z;
        },
        'sperre' => 'cr_schaubild_sperre',
    );
    return $L;
}

}
return cr_schaubild_linie();
