<?php

/**
 * MagicMapperFields: tests reach a MagicMapper's private fields, wherever the mapper keeps them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicHandlerSlots;
use OCA\OpenRegister\Db\MagicMapper\MagicRequestMemo;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Sets and reads a mapper field by name: a handler slot on the mapper's MagicHandlerSlots, a
 * request memo on its MagicRequestMemo, any other field on the mapper itself, so a test does not need to know which object holds it.
 */
final class MagicMapperFields {

	/**
	 * Set a field of the mapper.
	 *
	 * @param string $name   The field name.
	 * @param object|null $mapper The mapper, or a mock of it; null for a static field.
	 * @param mixed  $value  The value.
	 *
	 * @return void
	 */
	public static function set(string $name, ?object $mapper, mixed $value): void {
		[$class, $holder] = self::holder(name: $name, mapper: $mapper);
		(new ReflectionProperty($class, $name))->setValue($holder, $value);
	}//end set()

	/**
	 * Read a field of the mapper.
	 *
	 * @param string $name   The field name.
	 * @param object|null $mapper The mapper, or a mock of it; null for a static field.
	 *
	 * @return mixed The value.
	 */
	public static function get(string $name, ?object $mapper=null): mixed {
		[$class, $holder] = self::holder(name: $name, mapper: $mapper);
		return (new ReflectionProperty($class, $name))->getValue($holder);
	}//end get()

	/**
	 * The class that declares the field and the object that holds it.
	 *
	 * @param string $name   The field name.
	 * @param object|null $mapper The mapper; null for a static field.
	 *
	 * @return array{0: class-string, 1: object|null}
	 */
	private static function holder(string $name, ?object $mapper): array {
		if ($mapper !== null && property_exists(MagicHandlerSlots::class, $name) === true) {
			return [MagicHandlerSlots::class, (new ReflectionMethod(MagicMapper::class, 'slots'))->invoke($mapper)];
		}

		if ($mapper !== null && property_exists(MagicRequestMemo::class, $name) === true) {
			return [MagicRequestMemo::class, (new ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)];
		}

		return [MagicMapper::class, $mapper];
	}//end holder()
}//end class
