<?php
/**
 * "Add to calendar" links for one event: Google Calendar, Outlook 365,
 * Outlook Live and the iCal (.ics) download.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Calendar_Links {

	/**
	 * Google Calendar template URL. Times are sent in UTC, so they are right
	 * for every visitor; `ctz` only says which zone Google shows them in, and
	 * Google knows zone names, not offsets such as `+06:00`. An all-day event
	 * has dates without times, the end being the day after the last one.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	public static function google( $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return '';
		}
		$tz    = Event_Writer::timezone( (string) get_post_meta( $id, Ids::eventful( 'META_TIMEZONE' ), true ) );
		$start = (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true );
		$end   = (string) get_post_meta( $id, Ids::eventful( 'META_END' ), true );
		$dates = '/';
		$zone  = '';
		if ( '' !== $start ) {
			$from = new \DateTimeImmutable( $start, $tz );
			$to   = '' === $end ? $from : new \DateTimeImmutable( $end, $tz );
			if ( Event_Writer::truthy( get_post_meta( $id, Ids::eventful( 'META_ALL_DAY' ), true ) ) ) {
				$dates = $from->format( 'Ymd' ) . '/' . $to->modify( '+1 day' )->format( 'Ymd' );
			} else {
				$utc   = new \DateTimeZone( 'UTC' );
				$dates = $from->setTimezone( $utc )->format( 'Ymd\THis\Z' ) . '/' . $to->setTimezone( $utc )->format( 'Ymd\THis\Z' );
				$zone  = 'UTC' === $tz->getName() || false !== strpos( $tz->getName(), '/' ) ? $tz->getName() : '';
			}
		}
		$params = array(
			'action'   => 'TEMPLATE',
			'dates'    => $dates,
			'text'     => rawurlencode( self::plain( get_the_title( $id ) ) ),
			'details'  => rawurlencode( self::description( $post ) ),
			'location' => self::location( $id ),
			'trp'      => 'false',
			'ctz'      => $zone,
			'sprop'    => 'website:' . home_url(),
		);
		$pairs = array();
		foreach ( $params as $k => $v ) {
			if ( '' !== $v ) {
				$pairs[] = $k . '=' . $v;
			}
		}
		return 'https://www.google.com/calendar/event?' . implode( '&', $pairs );
	}

	/**
	 * Outlook (365 or Live) deeplink.
	 *
	 * @param int    $id      Event ID.
	 * @param string $service 'office' (365) or 'live'.
	 * @return string
	 */
	public static function outlook( $id, $service = 'office' ) {
		$start = (string) get_post_meta( $id, Ids::eventful( 'META_START_UTC' ), true );
		$end   = (string) get_post_meta( $id, Ids::eventful( 'META_END_UTC' ), true );
		$base  = 'live' === $service ? 'https://outlook.live.com/calendar/0/deeplink/compose' : 'https://outlook.office.com/calendar/0/deeplink/compose';
		return add_query_arg(
			array(
				'path'     => rawurlencode( '/calendar/action/compose' ),
				'rru'      => 'addevent',
				'subject'  => rawurlencode( self::plain( get_the_title( $id ) ) ),
				'startdt'  => rawurlencode( gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $start . ' UTC' ) ) ),
				'enddt'    => rawurlencode( gmdate( 'Y-m-d\TH:i:s\Z', strtotime( ( '' === $end ? $start : $end ) . ' UTC' ) ) ),
				'allday'   => Event_Writer::truthy( get_post_meta( $id, Ids::eventful( 'META_ALL_DAY' ), true ) ) ? 'true' : 'false',
				'body'     => rawurlencode( wp_trim_words( self::description( get_post( $id ) ), 50, '…' ) ),
				'location' => self::location( $id ),
			),
			$base
		);
	}

	/**
	 * iCal download URL for one event.
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	public static function ical( $id ) {
		return add_query_arg( 'ical', '1', get_permalink( $id ) );
	}

	/**
	 * Plain text from a display string (tags stripped, entities decoded).
	 *
	 * @param string $s Display text.
	 * @return string
	 */
	private static function plain( $s ) {
		return html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * The event's text on one line, at most 1000 characters: a link holds only
	 * so much, and esc_url() drops line breaks. Empty for a password-protected
	 * event, as in the iCal feed.
	 *
	 * @param \WP_Post|null $post Event.
	 * @return string
	 */
	private static function description( $post ) {
		if ( ! $post || '' !== (string) $post->post_password ) {
			return '';
		}
		$text = trim( (string) preg_replace( '/\s+/u', ' ', self::plain( strip_shortcodes( (string) $post->post_content ) ) ) );
		return mb_strlen( $text ) > 1000 ? rtrim( mb_substr( $text, 0, 999 ) ) . '…' : $text;
	}

	/**
	 * Location string: venue name and address parts, URL-encoded and joined
	 * with ", ".
	 *
	 * @param int $id Event ID.
	 * @return string
	 */
	private static function location( $id ) {
		$vid = absint( get_post_meta( $id, Ids::eventful( 'META_VENUE_ID' ), true ) );
		if ( ! $vid || Ids::eventful( 'VENUE' ) !== get_post_type( $vid ) ) {
			return '';
		}
		$parts = array_filter(
			array(
				self::plain( get_the_title( $vid ) ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_ADDRESS' ), true ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_CITY' ), true ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_STATE_PROVINCE' ), true ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_ZIP' ), true ),
				(string) get_post_meta( $vid, Ids::eventful( 'VENUE_COUNTRY' ), true ),
			),
			'strlen'
		);
		return implode( ',%20', array_map( 'rawurlencode', $parts ) );
	}

	/**
	 * "Subscribe to calendar" links for an iCal feed URL.
	 *
	 * @param string $feed Feed URL (http/https).
	 * @return array{google:string,webcal:string,outlook_365:string,outlook_live:string}
	 */
	public static function subscribe( $feed ) {
		$webcal = (string) preg_replace( '#^https?://#i', 'webcal://', $feed );
		$name   = rawurlencode( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$owa    = 'path=/calendar/action/compose&rru=addsubscription&url=' . rawurlencode( $webcal ) . '&name=' . $name;
		return array(
			'google'       => 'https://www.google.com/calendar/render?cid=' . rawurlencode( $webcal ),
			'webcal'       => $webcal,
			'outlook_365'  => 'https://outlook.office.com/owa?' . $owa,
			'outlook_live' => 'https://outlook.live.com/owa?' . $owa,
		);
	}
}
