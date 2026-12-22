<?php
/**
 * ObjectWriteValidationInterface: whether the object save would refuse an object, and why.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Validates an object against its schema as the real save does, without saving, for an area above Core.
 *
 * A flow dry run uses it to report the write the save would refuse, with the save's own reason.
 *
 * @spec openspec/specs/flow-object-write-node/spec.md
 */
interface ObjectWriteValidationInterface {

	/**
	 * Why the save would refuse this object, or null when it would accept it.
	 *
	 * @param array       $object The object as it would be saved.
	 * @param SchemaCheck $check  The schema and the properties excused from being required.
	 *
	 * @return string|null The refusal, in the save's own words, or null.
	 *
	 * @spec openspec/specs/flow-object-write-node/spec.md
	 */
	public function refusal(array $object, SchemaCheck $check): ?string;
}//end interface
