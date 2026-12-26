<?php

/**
 * The register and schema an audit trail report section is narrowed to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use RuntimeException;

/**
 * Turns the register and schema a template names (slug, uuid or id) into
 * the numeric ids the audit trail stores.
 */
class ReportAuditTrailScope {
	/**
	 * Constructor.
	 *
	 * @param SchemaLookupInterface $lookup Resolves a register or schema reference.
	 */
	public function __construct(
		private readonly SchemaLookupInterface $lookup,
	) {
	}//end __construct()

	/**
	 * The register and schema ids the trail stores, for the ones the source names.
	 *
	 * @param ReportSectionSource $source The source.
	 *
	 * @return array<string, int> `register` and `schema` where named.
	 *
	 * @throws RuntimeException When the named register or schema does not exist.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function ids(ReportSectionSource $source): array {
		try {
			$scope = [];
			$register = null;
			if ($source->register !== '') {
				$register = $this->lookup->resolveRegister(registerRef: $source->register);
				$scope['register'] = (int)$register->getId();
			}

			if ($source->schema !== '' && $register !== null) {
				$scope['schema'] = (int)$this->lookup->resolveSchemaWithin(register: $register, schemaRef: $source->schema)->getId();
			}

			if ($source->schema !== '' && $register === null) {
				$scope['schema'] = (int)$this->lookup->resolveSchema(schemaRef: $source->schema)->getId();
			}
		} catch (Exception $e) {
			// Not found, as an object source reports it: the controller answers 404 with this message.
			throw new RuntimeException($e->getMessage(), 0, $e);
		}

		return $scope;
	}//end ids()

}//end class
