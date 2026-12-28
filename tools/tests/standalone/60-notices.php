<?php
/**
 * Plan v2 G5: Calendar Mode notices can be dismissed per user: "Remind me in
 * 30 days" on both, "No thanks" (for good) on the onboarding notice only.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page;

$orig_state = get_option( Mode::OPTION, false );
$me         = get_current_user_id();
$other      = wp_insert_user( array( 'user_login' => 'evft_admin2', 'user_pass' => wp_generate_password(), 'role' => 'administrator', 'user_email' => 'evft2@example.invalid' ) );
delete_user_meta( $me, Mode_Page::DISMISS_META );

$s             = Mode::state();
$s['provider'] = Mode::PENDING;
update_option( Mode::OPTION, $s );
set_current_screen( 'dashboard' );
$notice = static function () {
	ob_start();
	Mode_Page::notices();
	return ob_get_clean();
};

$html = $notice();
evft_ok( 'onboarding notice shown, Standalone marked beta', false !== strpos( $html, 'Choose now' ) && false !== strpos( $html, '(Standalone, beta)' ) );
evft_ok( 'notice says nothing changes until a choice', false !== strpos( $html, 'Until you choose, nothing changes.' ) );
evft_ok( 'notice: "Remind me in 30 days" link with nonce', false !== strpos( $html, 'Remind me in 30 days' ) && false !== strpos( $html, 'action=eventful_notice_dismiss' ) && false !== strpos( $html, 'how=snooze' ) && false !== strpos( $html, '_wpnonce=' ) );
evft_ok( 'notice: "No thanks" link', false !== strpos( $html, 'No thanks' ) && false !== strpos( $html, 'how=forever' ) );
Mode_Page::init(); // Core's Bootstrap does this on every admin request (incl. admin-post.php); WP-CLI is not admin.
evft_ok( 'dismiss handler registered',false !== has_action( 'admin_post_eventful_notice_dismiss', array( Mode_Page::class, 'handle_dismiss' ) ) );
evft_ok( 'nonce in the link verifies', (bool) preg_match( '/_wpnonce=([0-9a-f]+)/', html_entity_decode( $html, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ), $m ) && false !== wp_verify_nonce( $m[1], 'eventful_notice_dismiss_onboarding' ) );

// Snooze.
evft_ok( 'snooze accepted', Mode_Page::dismiss( 'onboarding', 'snooze' ) );
$until = get_user_meta( $me, Mode_Page::DISMISS_META, true )['onboarding'];
evft_ok( 'snooze lasts 30 days', abs( $until - ( time() + 30 * DAY_IN_SECONDS ) ) < 60 );
evft_ok( 'snoozed: notice hidden', '' === trim( $notice() ) );
evft_ok( 'other admins still see it', ! Mode_Page::is_dismissed( 'onboarding', $other ) );
update_user_meta( $me, Mode_Page::DISMISS_META, array( 'onboarding' => time() - 1 ) );
evft_ok( 'snooze over: notice back', false !== strpos( $notice(), 'Choose now' ) );

// For good.
evft_ok( 'no thanks accepted', Mode_Page::dismiss( 'onboarding', 'forever' ) );
evft_ok( 'no thanks: stored as 0 (no expiry)', 0 === get_user_meta( $me, Mode_Page::DISMISS_META, true )['onboarding'] );
evft_ok( 'no thanks: notice hidden', '' === trim( $notice() ) );
evft_ok( 'dismissing changes no mode', Mode::PENDING === Mode::provider() );
evft_ok( 'Calendar Mode page still offers the choice', (bool) ( function () {
	ob_start();
	Mode_Page::render();
	return false !== strpos( ob_get_clean(), 'eventful_mode_choose' );
} )() );

// The conflict warning: snooze only.
$links = Mode_Page::dismiss_links( 'tec-still-active' );
evft_ok( 'TEC-still-active: snooze link only', false !== strpos( $links, 'how=snooze' ) && false === strpos( $links, 'how=forever' ) );
evft_ok( 'TEC-still-active: "for good" refused', false === Mode_Page::dismiss( 'tec-still-active', 'forever' ) && ! Mode_Page::is_dismissed( 'tec-still-active' ) );
evft_ok( 'TEC-still-active: snooze works', Mode_Page::dismiss( 'tec-still-active', 'snooze' ) && Mode_Page::is_dismissed( 'tec-still-active' ) );

// Bad input.
evft_ok( 'unknown notice refused', false === Mode_Page::dismiss( 'bogus', 'snooze' ) );
evft_ok( 'unknown option refused', false === Mode_Page::dismiss( 'onboarding', 'later' ) );
evft_ok( 'logged out: nothing stored, nothing hidden', (bool) ( function () use ( $me ) {
	wp_set_current_user( 0 );
	$r = false === Mode_Page::dismiss( 'onboarding', 'snooze' ) && false === Mode_Page::is_dismissed( 'onboarding' );
	wp_set_current_user( $me );
	return $r;
} )() );

// Restore.
delete_user_meta( $me, Mode_Page::DISMISS_META );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $other );
if ( false === $orig_state ) {
	delete_option( Mode::OPTION );
} else {
	update_option( Mode::OPTION, $orig_state );
}
evft_done( 'notices' );
