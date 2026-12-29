<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * The audit trail entries a reference scope keeps for the signed-in reader.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Db\MagicMapper\MagicRbacPredicateInterface;
use OCA\OpenRegister\Kernel\Contracts\ReferencedAuditTrailInterface;

/**
 * Walks the trail by column filters and keeps the entries whose referenced object the reader may read.
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
class ReportReferencedEntries {

	/**
	 * Constructor.
	 *
	 * @param ReferencedAuditTrailInterface $walk   The trail walked by column filters.
	 * @param MagicRbacPredicateInterface   $access Tells which referenced objects the signed-in user may read.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function __construct(
		private readonly ReferencedAuditTrailInterface $walk,
		private readonly MagicRbacPredicateInterface $access,
	) {
	}//end __construct()

	/**
	 * The entries that count for a scope.
	 *
	 * @param array<string, mixed> $filters The column filters.
	 * @param array                $target  The scope: its recorded `field` and the `register` and `schema` ids of the referenced object.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function entries(array $filters, array $target): array {
		$access = $this->access;
		$scope  = new ReportReferenceScope(
			field: $target['field'],
			readable: static fn (array $uuids): ?array => $access->readableUuidsOrNull(
				registerId: $target['register'],
				schemaId: $target['schema'],
				uuids: $uuids
			)
		);

		return $scope->keep(entries: $this->walk->referenced(filters: $filters));
	}//end entries()
}//end class
