<?php

/**
 * What one audit-trail read is for: an object, and optionally one entry of its trail.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

/**
 * The object an audit-trail step reads, and the one entry it narrows to, if any.
 */
final class AuditTrailTarget
{

	/**
	 * Constructor.
	 *
	 * @param string      $object The object uuid or id.
	 * @param string|null $entry  The audit-trail entry uuid, or null for the whole trail.
	 */
	public function __construct(
		public readonly string $object,
		public readonly ?string $entry=null,
	) {
	}//end __construct()

	/**
	 * The filters of the trail read: the one entry, or none.
	 *
	 * @return array<string, string> The filters.
	 */
	public function filters(): array {
		if ($this->entry === null) {
			return [];
		}

		return ['uuid' => $this->entry];
	}//end filters()
}//end class
