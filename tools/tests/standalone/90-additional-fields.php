<?php
/**
 * Additional fields. Core: the data model in both editions (definitions, keys
 * never reused, values per type), which the migration fills from The Events
 * Calendar Pro (D-65; migration/51). The Pro feature (Calendar → Additional
 * Fields, the event form card, "Other" on the event page, the layouts' picker;
 * D-66) was removed by the owner (2026-12-18, D-79): neither edition shows or
 * edits the fields, and the stored values are left alone.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Additional_Fields as AF;
use ThemeAtelier\EventfulCore\Standalone\Records;

$pro  = 'pro' === getenv( 'EVF_EDITION' );
$orig = get_option( AF::OPTION );
delete_option( AF::OPTION );

// Definitions.
$s = AF::save(
	array(
		array( 'label' => 'Dress code', 'type' => 'dropdown', 'options' => "Casual\nFormal\n\nFormal" ),
		array( 'label' => 'Perks', 'type' => 'checkbox', 'options' => array( 'Food|Drink', 'Parking' ) ),
		array( 'label' => '  ', 'type' => 'text' ),
		array( 'label' => 'Notes', 'type' => 'bogus', 'options' => 'ignored' ),
		array( 'label' => 'Site', 'type' => 'url', 'key' => 77 ),
	)
);
evft_ok( 'new fields get keys 1..n in order; empty label dropped; unknown key not taken', array( 1, 2, 3, 4 ) === wp_list_pluck( $s, 'key' ), wp_json_encode( $s ) );
evft_ok( 'options: one per line, empty and repeated dropped; "|" removed for checkbox', array( 'Casual', 'Formal' ) === $s[0]['options'] && array( 'FoodDrink', 'Parking' ) === $s[1]['options'] );
evft_ok( 'unknown type → text, no options', 'text' === $s[2]['type'] && array() === $s[2]['options'] );
$s2 = AF::save( array( $s[1], $s[0], $s[0] ) ); // Reorder, drop Notes and Site, duplicate Dress code.
evft_ok( 'reorder keeps keys; a duplicated row gets a new key', array( 2, 1, 5 ) === wp_list_pluck( $s2, 'key' ), wp_json_encode( wp_list_pluck( $s2, 'key' ) ) );
$s3 = AF::save( array_merge( $s2, array( array( 'label' => 'Again', 'key' => 3 ) ) ) );
evft_ok( 'a removed key is never reused', 6 === end( $s3 )['key'] );
AF::save( array( $s3[0], $s3[1], array( 'label' => 'Age', 'type' => 'text' ), array( 'label' => 'Link', 'type' => 'url' ), array( 'label' => 'About', 'type' => 'textarea' ), array( 'label' => 'Level', 'type' => 'radio', 'options' => "Beginner\nAdvanced" ) ) );
$by = wp_list_pluck( AF::all(), 'key', 'label' );

// Values.
$e = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => 'AF event', 'post_status' => 'publish' ) );
AF::save_values(
	$e,
	array(
		$by['Perks']      => array( 'Parking', 'Fo|od', 'Parking' ),
		$by['Dress code'] => '<b>Formal</b>',
		$by['Link']       => 'javascript:alert(1)',
		$by['About']      => "Line 1\nA & B <b>bold</b>",
		$by['Age']        => '',
		999               => 'not a field',
	)
);
evft_ok( 'checkbox stored joined by "|", cleaned, de-duplicated', 'Parking|Food' === get_post_meta( $e, AF::meta_key( $by['Perks'] ), true ) );
evft_ok( 'text cleaned of tags', 'Formal' === get_post_meta( $e, AF::meta_key( $by['Dress code'] ), true ) );
evft_ok( 'unsafe URL dropped, empty value not stored, unknown key ignored', '' === get_post_meta( $e, AF::meta_key( $by['Link'] ), true ) && ! metadata_exists( 'post', $e, AF::meta_key( $by['Age'] ) ) && ! metadata_exists( 'post', $e, '_eventful_field_999' ) );
AF::save_values( $e, array( $by['Dress code'] => '' ) );
evft_ok( 'an emptied value is deleted', ! metadata_exists( 'post', $e, AF::meta_key( $by['Dress code'] ) ) );
AF::save_values( $e, array( $by['Link'] => 'https://example.com/a?b=1&c=2' ) );
evft_ok( 'html(): url as a link, textarea with line breaks and escaped, checkbox as a list', false !== strpos( AF::html( AF::get( $by['Link'] ), AF::value( $e, AF::get( $by['Link'] ) ) ), 'href="https://example.com/a?b=1&#038;c=2"' )
	&& "Line 1<br />\nA &amp; B bold" === AF::html( AF::get( $by['About'] ), AF::value( $e, AF::get( $by['About'] ) ) )
	&& 'Parking, Food' === AF::html( AF::get( $by['Perks'] ), AF::value( $e, AF::get( $by['Perks'] ) ) ) );

$details = Records::event_details( $e );
evft_ok( 'no additional_fields in the event details', ! array_key_exists( 'additional_fields', $details ) );
evft_ok( 'no Calendar → Additional Fields menu item', ! array_key_exists( 'fields', apply_filters( 'eventful_calendar_admin_menu', array() ) ) );
evft_ok( 'no additional fields in the admin config', ! array_key_exists( 'additionalFields', apply_filters( 'eventful_calendar_admin_config', array() ) ) );
evft_ok( 'no /admin/fields REST route', ! array_key_exists( '/eventful/v1/admin/fields', rest_get_server()->get_routes() ) );
ob_start();
do_action( 'eventful_standalone_single_meta', $e );
$single = (string) ob_get_clean();
evft_ok( 'the event page has no "Other" section', false === strpos( $single, '<h2>Other</h2>' ) && false === strpos( $single, 'Dress code' ), substr( $single, 0, 200 ) );
Records::save_event_details( $e, array( 'additional_fields' => array( $by['Age'] => '30' ) ) );
evft_ok( 'additional_fields input is ignored; stored values stay', ! metadata_exists( 'post', $e, AF::meta_key( $by['Age'] ) ) && 'Parking|Food' === get_post_meta( $e, AF::meta_key( $by['Perks'] ), true ) );
if ( $pro ) {
	$rc      = new ReflectionMethod( \ThemeAtelier\EventfulPro\Admin\Rest\LayoutsRest::class, 'custom_field_choices' );
	$rc->setAccessible( true );
	$choices = $rc->invoke( new \ThemeAtelier\EventfulPro\Admin\Rest\LayoutsRest() );
	$js = (string) file_get_contents( EVENTFUL_PRO_DIR_PATH . 'src/Admin/assets/app/eventful-pro-admin-app.js' );
	evft_ok( 'Pro app: no Additional Fields screen or card; an old #/fields link opens Events', false === strpos( $js, 'Additional Fields' ) && false === strpos( $js, 'additional-fields' ) && 1 === preg_match( '~path:"/fields",slug:`\\$\\{\\w+\\}#/events`~', $js ) );
	evft_ok( 'Pro layouts: no "Additional field:" choices', ! preg_grep( '/^Additional field:/', array_values( $choices ) ) );
	$cf = new \ThemeAtelier\EventfulPro\Frontend\Helpers\EventfulCustomField( AF::meta_key( $by['Perks'] ), get_post( $e ), true, 'auto' );
	evft_ok( 'Pro layouts: a field value shows as plain custom field data', 'Parking|Food' === $cf->field_value, wp_json_encode( array( $cf->field_value, $cf->field_name ?? null ) ) );
}

wp_delete_post( $e, true );
false === $orig ? delete_option( AF::OPTION ) : update_option( AF::OPTION, $orig );
evft_done( 'additional fields' );
