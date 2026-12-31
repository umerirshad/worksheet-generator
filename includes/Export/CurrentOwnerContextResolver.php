<?php
/** Resolve the current WordPress user or guest owner without accepting caller identity. @package WorksheetGenerator */

namespace WorksheetGenerator\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CurrentOwnerContextResolver {
	public function __construct( private KeyDerivation $keys ) {}

	/** Return null when this request has no valid snapshot owner context. */
	public function resolve(): ?OwnerContext {
		if ( ! function_exists( 'is_user_logged_in' ) ) {
			throw new \RuntimeException( 'Owner context is unavailable.' );
		}

		$has_logged_in_cookie = defined( 'LOGGED_IN_COOKIE' ) &&
			isset( $_COOKIE ) &&
			is_array( $_COOKIE ) &&
			array_key_exists( LOGGED_IN_COOKIE, $_COOKIE );
		$logged_in = is_user_logged_in();
		if ( $has_logged_in_cookie && ! $logged_in ) {
			return null;
		}
		if ( $logged_in ) {
			return OwnerContext::current_user( $this->keys );
		}

		if ( ! function_exists( 'get_current_blog_id' ) ) {
			throw new \RuntimeException( 'Owner context is unavailable.' );
		}
		$this->keys->derive( 'csrf-proof' );
		$cookie = isset( $_COOKIE ) && is_array( $_COOKIE ) &&
			isset( $_COOKIE['wsg_guest_owner'] ) && is_string( $_COOKIE['wsg_guest_owner'] )
			? $_COOKIE['wsg_guest_owner']
			: null;
		if ( null === $cookie ) {
			return null;
		}

		$owner = OwnerContext::guest( $cookie, (int) get_current_blog_id(), $this->keys );
		return $owner->guest_cookie_value() === $cookie ? $owner : null;
	}
}
