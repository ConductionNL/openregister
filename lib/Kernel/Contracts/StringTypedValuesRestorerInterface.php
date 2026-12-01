<?php

/**
 * OpenRegister StringTypedValuesRestorerInterface
 *
 * Puts string-typed values the read decoded back in their stored text form, for callers outside Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Restore untouched string-typed properties that the read decoded into arrays.
 *
 * The port a component outside Core (the lifecycle transition engine) uses, so it
 * does not reach into Core's SchemaTypeConverter directly.
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */
interface StringTypedValuesRestorerInterface {

	/**
	 * Restore untouched string-typed properties that the read decoded into arrays.
	 *
	 * A key without a property definition is left exactly as it is, so a caller that must keep the keys it
	 * was sent passes the definitions without those keys.
	 *
	 * @param array $data       The object data about to be saved.
	 * @param array $properties The property definitions to restore by, keyed by property name.
	 *
	 * @return array The data with untouched string-typed JSON values restored to their stored form.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	public function restoreStringTypedValues(array $data, array $properties): array;
}//end interface
