<?php
/**
 * Test Jahr des Abrufs je Termin (Sintoora Kalender ab 1.9.1), nur mit erfundenen Daten.
 *   wp eval-file tests/sintoora-jahr-test.php
 * Schreibt nichts in die Datenbank und fragt Sintoora nicht: Optionen kommen aus Filtern, das Speichern
 * wird abgefangen, Transients liegen nur im Arbeitsspeicher, HTTP-Anfragen beantwortet der Test selbst.
 */
$ok = 0; $f = 0;
$t = function ( $n, $b, $i = '' ) use ( &$ok, &$f ) { if ( $b ) { $ok++; WP_CLI::log( "  OK     $n" ); } else { $f++; WP_CLI::log( "  FEHLER $n $i" ); } };

if ( ! function_exists( 'sintoora_kalender_mit_jahr' ) ) {
	WP_CLI::error( 'Sintoora Kalender ab Version 1.9.1 ist nicht aktiv.' );
}

global $wpdb;
$db_stand = function () use ( $wpdb ) {
	return md5( serialize( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '%sintoora\\_kalender%' ORDER BY option_name", ARRAY_N ) ) );
};
$db_vorher = $db_stand();

// Erfundene Kalender, gespeicherte Werte und Antworten.
$url    = 'https://app.sintoora.com/screen/calendar/screen?t=' . '00000000' . '-0000-4000-8000-00000000000';
$zeilen = array(
	array( 'name' => 'test_a', 'bezeichnung' => 'Test A', 'url' => $url . '1' ),
	array( 'name' => 'test_b', 'bezeichnung' => 'Test B', 'url' => $url . '2' ),
);
$letzter_stand = array();
$geschrieben   = array();
$antworten     = array();
add_filter( 'pre_option_' . SINTOORA_KALENDER_OPTION_QUELLEN, function () use ( $zeilen ) { return $zeilen; } );
add_filter( 'pre_option_' . SINTOORA_KALENDER_OPTION_STATUS, function () { return array(); } );
add_filter( 'pre_option_' . SINTOORA_KALENDER_LETZTER_STAND, function () use ( &$letzter_stand ) { return $letzter_stand; } );
add_filter( 'pre_update_option', function ( $wert, $option, $alt ) use ( &$geschrieben ) {
	if ( 0 !== strpos( $option, 'sintoora_kalender' ) ) { return $wert; }
	$geschrieben[ $option ] = $wert;
	return $alt; // Unveränderter Wert: WordPress speichert nicht.
}, PHP_INT_MAX, 3 );
add_filter( 'pre_http_request', function ( $vorher, $args, $adresse ) use ( &$antworten ) {
	return isset( $antworten[ $adresse ] )
		? array( 'headers' => array(), 'body' => wp_json_encode( $antworten[ $adresse ] ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null )
		: new WP_Error( 'test_gesperrt', 'Im Test keine Anfragen nach außen.' );
}, PHP_INT_MAX, 3 );
// Keine Cron-Ereignisse planen.
add_filter( 'pre_get_scheduled_event', function () { return (object) array( 'timestamp' => time() + 900 ); } );
add_filter( 'pre_schedule_event', '__return_false', PHP_INT_MAX );

$roh = function ( $datum, $titel = 'Testtermin', $klassen = '1a' ) {
	return array( 'titel' => $titel, 'raum' => 'R1', 'klassen' => $klassen, 'klassenpart' => null, 'html' => '<span style="color:#666666">' . $datum . '</span> <b>' . $titel . '</b>' );
};
$mit   = function ( $datum, $jahr, $titel = 'Testtermin' ) use ( $roh ) { return $roh( $datum, $titel ) + array( 'jahr' => $jahr ); };
$zeit  = function ( $text ) { return ( new DateTimeImmutable( $text, wp_timezone() ) )->getTimestamp(); };
$jahre = function ( $liste ) { return array_column( $liste, 'jahr' ); };
$stand = function ( $quellen, $z ) {
	return array( 'schluessel' => sintoora_kalender_schluessel( array_keys( $quellen ) ), 'zeit' => $z, 'vollstaendig' => true, 'quellen' => $quellen );
};
$silvester = $zeit( '2026-12-31 23:59:30' );
$neujahr   = $zeit( '2027-01-01 00:00:30' );

WP_CLI::log( 'Bereinigung: Jahr des Abrufs' );
$fremd          = $roh( 'Di. 17.11. 3. UE' );
$fremd['jahr']  = 1999;
$fremd['extra'] = 'x';
$sauber         = sintoora_kalender_bereinigen( array( 'appointments' => array( $fremd, $roh( 'Fr. 08.01.2027' ) ) ), $silvester );
$t( 'Abruf 31.12.2026, 23:59 Uhr (Zeitzone der Website) → 2026', array( 2026, 2026 ) === $jahre( $sauber ), wp_json_encode( $sauber ) );
$t( 'Nur erlaubte Felder und jahr; Wert aus der Antwort zählt nicht', array( 'titel', 'raum', 'klassen', 'klassenpart', 'html', 'jahr' ) === array_keys( $sauber[0] ), implode( ',', array_keys( $sauber[0] ) ) );
$t( 'Datumsfeld im html bleibt unverändert', false !== strpos( $sauber[0]['html'], '>Di. 17.11. 3. UE</span>' ), $sauber[0]['html'] );
$sauber = sintoora_kalender_bereinigen( array( 'appointments' => array( $roh( 'Di. 17.11.' ) ) ), $neujahr );
$t( 'Abruf 1.1.2027, 0:00 Uhr → 2027', array( 2027 ) === $jahre( $sauber ) );
$sauber = sintoora_kalender_bereinigen( array( 'appointments' => array( $roh( 'Di. 17.11.' ) ) ) );
$t( 'Ohne Zeitangabe → jetzt', array( (int) wp_date( 'Y' ) ) === $jahre( $sauber ) );
$t( 'Falsches Format bleibt ein Fehler', is_wp_error( sintoora_kalender_bereinigen( array(), $silvester ) ) );

WP_CLI::log( 'Ältere Stände ohne jahr' );
$t( 'Fehlendes oder unplausibles jahr ergänzt, vorhandenes bleibt', array( 2026, 2026, 2026, 2025 ) === $jahre( sintoora_kalender_mit_jahr( array( $roh( 'Di. 17.11.' ), $mit( 'Di. 17.11.', 0 ), $mit( 'Di. 17.11.', 'x' ), $mit( 'Di. 17.11.', 2025 ) ), $silvester ) ) );
$alt = $stand( array( 'test_a' => array( $roh( 'Di. 17.11. 3. UE' ) ), 'test_b' => array( $roh( 'Do. 24.12. - Mi. 06.01.2027', 'Testferien' ) ) ), $zeit( '2020-12-31 12:00:00' ) );
$t( 'Alter Stand ist weiterhin gültig', sintoora_kalender_ist_gueltig( $alt ) );
$aus = sintoora_kalender_ausgabe( $alt );
$t( 'Ausgabe: Jahr des Standes, nicht das laufende', array( 2020, 2020 ) === $jahre( $aus['appointments'] ), wp_json_encode( $aus ) );
$t( 'Ausgabe: Format unverändert (zeit, frisch, appointments)', array( 'zeit', 'frisch', 'appointments' ) === array_keys( $aus ) && $aus['zeit'] === $alt['zeit'] && false === $aus['frisch'] );
$t( 'Kein Stand → null', null === sintoora_kalender_ausgabe( null ) );

WP_CLI::log( 'Zusammenführen' );
$anzahl = function ( $a, $b ) { return count( sintoora_kalender_zusammenfuehren( array( 'test_a' => array( $a ), 'test_b' => array( $b ) ) ) ); };
$t( '„17.11.“ (2026) und „17.11.2026“ (2027) → ein Termin', 1 === $anzahl( $mit( 'Di. 17.11. 3. UE', 2026 ), $mit( 'Di. 17.11.2026 3. UE', 2027 ) ) );
$t( '„06.01.2027“ (2026) und „06.01.“ (2027) → ein Termin', 1 === $anzahl( $mit( 'Mi. 06.01.2027', 2026 ), $mit( 'Mi. 06.01.', 2027 ) ) );
$t( 'Ferien über den Jahreswechsel, 2026 und 2027 geholt → ein Termin', 1 === $anzahl( $mit( 'Do. 24.12. - Mi. 06.01.2027', 2026 ), $mit( 'Do. 24.12.2026 - Mi. 06.01.', 2027 ) ) );
$t( '„17.11.“ aus 2026 und aus 2027 → zwei Termine', 2 === $anzahl( $mit( 'Di. 17.11.', 2026 ), $mit( 'Di. 17.11.', 2027 ) ) );
$t( 'Gleicher Termin, gleiches Jahr → ein Termin (wie bisher)', 1 === $anzahl( $mit( 'Di. 17.11.', 2026 ), $mit( 'Di. 17.11.', 2026 ) ) );
$t( 'Andere Stunde → zwei Termine (wie bisher)', 2 === $anzahl( $mit( 'Di. 17.11. 3. UE', 2026 ), $mit( 'Di. 17.11. 4. UE', 2026 ) ) );
$t( 'Ohne jahr wie bisher vergleichbar', 1 === $anzahl( $roh( 'Di. 17.11.' ), $roh( 'Di. 17.11.' ) ) );
$t( 'Stunden und Uhrzeiten bekommen kein Jahr', 'Di. 17.11.2026 9. - 10. UE' === sintoora_kalender_datum_mit_jahr( 'Di. 17.11. 9. - 10. UE', 2026 ) && 'Di. 17.11.2026 10:00 - 13:00' === sintoora_kalender_datum_mit_jahr( 'Di. 17.11. 10:00 - 13:00', 2026 ) );

WP_CLI::log( 'REST-Antwort und Teilausfall' );
if ( wp_using_ext_object_cache() ) {
	WP_CLI::log( '  Übersprungen: Mit dauerhaftem Objektcache würden Transients verändert.' );
} else {
	wp_using_ext_object_cache( true ); // Transients nur im Arbeitsspeicher dieses Aufrufs.

	$letzter_stand = $alt;
	set_transient( SINTOORA_KALENDER_SPERRE, time(), 60 ); // „Abruf läuft“: Es wird der letzte Stand geliefert.
	$rest = sintoora_kalender_rest_antwort();
	$data = $rest->get_data();
	$t( 'REST: jeder Termin mit jahr, auch bei altem Stand', 200 === $rest->get_status() && array( 2020, 2020 ) === $jahre( $data['appointments'] ), wp_json_encode( $data ) );
	$t( 'REST: übrige Felder unverändert', array( 'appointments', 'stand', 'veraltet' ) === array_keys( $data ) );

	// Kalender A antwortet, B fällt aus: B behält das Jahr seines Abrufs, obwohl „zeit“ neu ist.
	$antworten = array( $url . '1' => array( 'appointments' => array( $roh( 'Mo. 01.02.', 'Neuer Termin' ) ) ) );
	$aus       = sintoora_kalender_holen( $alt );
	$neu       = isset( $geschrieben[ SINTOORA_KALENDER_LETZTER_STAND ] ) ? $geschrieben[ SINTOORA_KALENDER_LETZTER_STAND ] : array();
	$t( 'Teilausfall: neuer Termin mit neuem, alter mit altem Jahr', isset( $neu['zeit'] ) && array( (int) wp_date( 'Y', $neu['zeit'] ), 2020 ) === $jahre( $aus['appointments'] ), wp_json_encode( $aus ) );
	$t( 'Teilausfall: Jahre stehen auch im gespeicherten Stand', isset( $neu['quellen']['test_b'][0]['jahr'] ) && 2020 === $neu['quellen']['test_b'][0]['jahr'] && sintoora_kalender_ist_gueltig( $neu ) );
	$t( 'Teilausfall: „zeit“ ist neu', isset( $neu['zeit'] ) && abs( time() - $neu['zeit'] ) < 60 );

	// Alle fallen aus: letzter Stand mit altem Jahr.
	$antworten   = array();
	$geschrieben = array();
	$aus         = sintoora_kalender_holen( $alt );
	$t( 'Gesamtausfall: letzter Stand mit altem Jahr, nicht neu gespeichert', array( 2020, 2020 ) === $jahre( $aus['appointments'] ) && ! isset( $geschrieben[ SINTOORA_KALENDER_LETZTER_STAND ] ) );

	wp_using_ext_object_cache( false );
}

$t( 'Datenbank unverändert', $db_vorher === $db_stand() );
WP_CLI::log( "Ergebnis: $ok bestanden, $f fehlgeschlagen" );
