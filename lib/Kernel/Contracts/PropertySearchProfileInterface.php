<?php

/**
 * PropertySearchProfileInterface: how a property wants to be searched.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The search profile of a schema property: its match type, its input control and
 * whether it takes part in the free-text scan.
 *
 * The Search component owns the rules; the object store, the facet discovery and the
 * schema property validator read them through this contract. Its constants live in
 * the two roles it extends, so a caller that needs only those names a role.
 */
interface PropertySearchProfileInterface extends PropertyMatchTypesInterface, PropertyInputControlsInterface {

	/**
	 * What a property declares about being searched: its match type, input control and whether the type was declared.
	 *
	 * @param array<string, mixed> $property The property definition.
	 *
	 * @return array{matchType: string, inputControl: string, declared: bool}
	 */
	public function declaredBy(array $property): array;

	/**
	 * The match type to apply to this property.
	 *
	 * @param array $property The property definition.
	 *
	 * @phpstan-param array<string, mixed> $property
	 *
	 * @psalm-param array<string, mixed> $property
	 *
	 * @return string One of the MATCH_* constants.
	 */
	public static function matchTypeFor(array $property): string;

	/**
	 * Whether this property takes part in the free-text `_search` scan.
	 *
	 * @param array $property The property definition.
	 *
	 * @phpstan-param array<string, mixed> $property
	 *
	 * @psalm-param array<string, mixed> $property
	 *
	 * @return bool True when the free-text scan should read this column.
	 */
	public static function participatesInFreeText(array $property): bool;
}//end interface
