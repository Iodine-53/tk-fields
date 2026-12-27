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
 * type 'option', id 0). One option row per field, named inside the
 * dedicated `tkfi_opt_` namespace (see Storage_Options::PREFIX), which
 * is distinct from every internal plugin option (`tkfi_content_types`,
 * `tkfi_flush_rewrites`, `tkfi_abilities_enabled`,
 * `tkfi_acf_compat_enabled`): a field named `content_types` is stored
 * as `tkfi_opt_content_types` and can never overwrite, read or delete
 * the content-type snapshot or any other internal option.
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
	 * Option-name prefix for field VALUES. Deliberately a sub-namespace
	 * (`tkfi_opt_`) of the plugin prefix, not the bare `tkfi_` prefix:
	 * internal plugin options live directly under `tkfi_` (for example
	 * the `tkfi_content_types` snapshot), so prefixing a field name with
	 * plain `tkfi_` let a field named `content_types` map onto that
	 * internal row. With `tkfi_opt_` always prepended — even when the
	 * field name itself starts with `tkfi_` — no field name can produce
	 * an internal option name. Internal options must therefore never be
	 * added under the `tkfi_opt_` prefix.
	 */
	public const PREFIX = 'tkfi_opt_';

	/**
	 * Internal plugin options that live under the plain `tkfi_` prefix.
	 * The pre-0.20.13 storage scheme (`tkfi_` . field name) could map a
	 * field onto one of these rows, so the legacy fallback below must
	 * never read, write or delete them as field values.
	 *
	 * @var string[]
	 */
	private const INTERNAL_OPTIONS = array(
		'tkfi_content_types',
		'tkfi_flush_rewrites',
		'tkfi_abilities_enabled',
		'tkfi_acf_compat_enabled',
	);

	private static function option_name( string $key ): string {
		return self::PREFIX . $key;
	}

	/**
	 * The option name the pre-0.20.13 scheme used for this field, or
	 * null when that name must not be touched as a field value: either
	 * it is an internal plugin option, or it falls inside the new
	 * `tkfi_opt_` namespace (a field named `opt_foo` or `tkfi_opt_foo`
	 * would otherwise alias the new row of the field `foo`). Values
	 * stored under a null legacy name are orphaned, never read or
	 * deleted, because they cannot be told apart from internal data or
	 * from another field's value.
	 */
	private static function legacy_option_name( string $key ): ?string {
		$legacy = str_starts_with( $key, 'tkfi_' ) ? $key : 'tkfi_' . $key;
		if ( in_array( $legacy, self::INTERNAL_OPTIONS, true ) ) {
			return null;
		}
		if ( str_starts_with( $legacy, self::PREFIX ) ) {
			return null;
		}
		return $legacy;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Reads the `tkfi_opt_`-namespaced row. When that row is unset, a
	 * value stored by an earlier version under the legacy `tkfi_`
	 * name is still read (see legacy_option_name() for the names that
	 * are excluded), so existing option-field values survive the
	 * namespace change. There is no fallback to the bare field name:
	 * it could collide with a core or another plugin's option.
	 */
	public function get( int $id, string $object_type, string $key ): mixed {
		$sentinel = new \stdClass();
		$value    = get_option( self::option_name( $key ), $sentinel );

		if ( $sentinel !== $value ) {
			return $value;
		}

		$legacy = self::legacy_option_name( $key );
		if ( null !== $legacy ) {
			$value = get_option( $legacy, $sentinel );
			if ( $sentinel !== $value ) {
				return $value;
			}
		}

		return Unset_Value::get();
	}

	/**
	 * {@inheritDoc}
	 *
	 * Writes only the `tkfi_opt_`-namespaced row. On success, a legacy
	 * pre-0.20.13 row for the same field is removed so the value has
	 * exactly one home; internal plugin options are never touched
	 * (legacy_option_name() returns null for them).
	 */
	public function set( int $id, string $object_type, string $key, mixed $value ): bool {
		$name     = self::option_name( $key );
		$sentinel = new \stdClass();
		if ( $sentinel === get_option( $name, $sentinel ) ) {
			$result = add_option( $name, $value, '', false );
		} else {
			$result = update_option( $name, $value );
		}
		if ( $result ) {
			$legacy = self::legacy_option_name( $key );
			if ( null !== $legacy && $sentinel !== get_option( $legacy, $sentinel ) ) {
				delete_option( $legacy );
			}
		}
		return $result;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Deletes the namespaced row and, when present, the same field's
	 * legacy row, so a deleted value cannot resurface through the
	 * legacy read fallback. Internal plugin options are never deleted.
	 */
	public function delete( int $id, string $object_type, string $key ): bool {
		$deleted = delete_option( self::option_name( $key ) );
		$legacy  = self::legacy_option_name( $key );
		if ( null !== $legacy ) {
			$deleted = delete_option( $legacy ) || $deleted;
		}
		return $deleted;
	}
}
