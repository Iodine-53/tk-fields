<?php
/*
 * This file is part of TK Fields.
 *
 * TK Fields is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 *
 * See LICENSE in the plugin root for the full license text.
 */
/**
 * Options storage adapter — Round 3 Hard tier, flexible_content / clone batch.
 *
 * Lets Fields::get()/update() address site-wide option fields by passing
 * the string 'option' as the object (Fields::resolve_object() maps it to
 * type 'option', id 0). One option row per field, named with the
 * `tkfi_` prefix (see Storage_Options::PREFIX).
 *
 * Zero-pointer contract: get_option() with a sentinel default is the
 * arbiter, so a stored false/''/0 reads back as itself, not as "unset".
 *
 * @package TKFields
 */

declare(strict_types=1);

namespace TKFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * get_/update_/delete_option wrapper behind the Storage_Adapter interface.
 */
final class Storage_Options implements Storage_Adapter {

	/**
	 * Option-name prefix. Field values stored as site options must not
	 * squat on the bare field name in the global options namespace
	 * (collision with core/other plugins, and a wordpress.org review
	 * requirement): a field named `site_title` is stored as the
	 * `tkfi_site_title` option.
	 */
	public const PREFIX = 'tkfi_';

	private static function option_name( string $key ): string {
		return str_starts_with( $key, self::PREFIX ) ? $key : self::PREFIX . $key;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Only the tkfi_-prefixed option name is ever read. There is no
	 * fallback to the bare field name: a field name could collide with
	 * a core or another plugin's option (for example an AI provider
	 * key), and reading it would leak that value as a field value.
	 */
	public function get( int $id, string $object_type, string $key ): mixed {
		$sentinel = new \stdClass();
		$value    = get_option( self::option_name( $key ), $sentinel );

		if ( $sentinel === $value ) {
			return Unset_Value::get();
		}

		return $value;
	}

	/**
	 * {@inheritDoc}
	 */
	public function set( int $id, string $object_type, string $key, mixed $value ): bool {
		$name     = self::option_name( $key );
		$sentinel = new \stdClass();
		if ( $sentinel === get_option( $name, $sentinel ) ) {
			$result = add_option( $name, $value, '', false );
		} else {
			$result = update_option( $name, $value );
		}
		// Never touch the bare field name as an option: it may belong
		// to core or another plugin.
		return $result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function delete( int $id, string $object_type, string $key ): bool {
		// Only the prefixed row is ours to delete.
		return delete_option( self::option_name( $key ) );
	}
}
