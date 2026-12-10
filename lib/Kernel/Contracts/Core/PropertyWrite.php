<?php

/**
 * Core port value: one write whose properties the property rules check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The stored object (empty for a create), whether the write creates it, and the incoming data.
 *
 * Taken by {@see PropertyAccessInterface::unauthorizedWrites()}, so a caller outside Core
 * asks for the refused properties of a write without naming Core's own write-check values.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class PropertyWrite {

	/**
	 * Describe the write.
	 *
	 * @param array<string, mixed> $stored   The stored object's match envelope; empty for a create.
	 * @param bool                 $isCreate Whether the write creates the object.
	 * @param array<string, mixed> $incoming The incoming data.
	 */
	public function __construct(
		public readonly array $stored,
		public readonly bool $isCreate,
		public readonly array $incoming,
	) {
	}//end __construct()
}//end class
