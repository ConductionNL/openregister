<?php

/**
 * The quota tallies of one bulk save, one per register, schema and organisation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-a-create-past-an-organisations-cap-is-refused-req-oqp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObjects;

use Closure;

/**
 * Opens each scope's tally once per bulk save and hands the same tally back for every later row of
 * that scope, so the creates of one batch count against each other.
 *
 * @spec openspec/specs/tenant-quotas/spec.md#requirement-a-create-past-an-organisations-cap-is-refused-req-oqp-002
 */
final class BulkQuotaTallies {

	/**
	 * The tallies opened so far, keyed on register, schema and organisation; null for an uncapped scope.
	 *
	 * @var array<string, BulkQuotaTally|null>
	 */
	private array $tallies = [];

	/**
	 * Constructor.
	 *
	 * @param Closure(array<string, mixed>): (BulkQuotaTally|null) $open Opens the tally of a scope, null when it has no cap.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-a-create-past-an-organisations-cap-is-refused-req-oqp-002
	 */
	public function __construct(
		private readonly Closure $open,
	) {
	}//end __construct()

	/**
	 * The tally a row of this scope counts against; null when the row is not counted or the scope has no cap.
	 *
	 * @param array<string, mixed>|null $scope The row's register, schema and organisation, null when it is not counted.
	 *
	 * @return BulkQuotaTally|null The tally.
	 *
	 * @spec openspec/specs/tenant-quotas/spec.md#requirement-a-create-past-an-organisations-cap-is-refused-req-oqp-002
	 */
	public function for(?array $scope): ?BulkQuotaTally {
		if ($scope === null) {
			return null;
		}

		$key = implode('|', $scope);
		if (array_key_exists($key, $this->tallies) === false) {
			$this->tallies[$key] = ($this->open)($scope);
		}

		return $this->tallies[$key];
	}//end for()
}//end class
