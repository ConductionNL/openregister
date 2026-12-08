<?php
/**
 * ExplicitRevealMaskerInterface: masks explicit-reveal values, for readers outside Core.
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
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Masks every explicit-reveal value of an object, with no grant.
 *
 * Implemented by \OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks (Core); other components reach
 * it only through this contract (ADR-013 Rule 1).
 */
interface ExplicitRevealMaskerInterface {

	/**
	 * The object with every explicit-reveal value masked.
	 *
	 * @param SchemaInterface|null $schema The object's schema.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<string, mixed> The object, masked.
	 */
	public function masked(?SchemaInterface $schema, array $object): array;
}//end interface
