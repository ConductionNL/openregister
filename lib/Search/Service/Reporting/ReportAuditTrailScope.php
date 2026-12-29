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
	 * @param SchemaLookupInterface        $lookup     Resolves a register or schema reference.
	 * @param ReportReferencedEntries|null $referenced The entries a reference scope counts; null where it cannot be checked.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function __construct(
		private readonly SchemaLookupInterface $lookup,
		private readonly ?ReportReferencedEntries $referenced=null,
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
			return $this->resolved(source: $source);
		} catch (Exception $e) {
			// Not found, as an object source reports it: the controller answers 404 with this message.
			throw new RuntimeException($e->getMessage(), 0, $e);
		}
	}//end ids()

	/**
	 * The entries a source with a reference scope counts for the signed-in reader.
	 *
	 * @param ReportSectionRun     $run     The section run; its source MUST carry a reference scope.
	 * @param array<string, mixed> $filters The column filters.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws RuntimeException When the scope cannot be checked here or its register or schema is not found.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function referenced(ReportSectionRun $run, array $filters): array {
		if ($this->referenced === null) {
			throw new RuntimeException('A reference scope cannot be checked here.');
		}

		return $this->referenced->entries(filters: $filters, target: $this->target(source: $run->source));
	}//end referenced()

	/**
	 * The scope's recorded field with the register and schema ids of the object it points at.
	 *
	 * @param ReportSectionSource $source The source with a reference scope.
	 *
	 * @return array{field: string, register: int, schema: int}
	 *
	 * @throws RuntimeException When the register or schema is not found.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function target(ReportSectionSource $source): array {
		$reference = (array)$source->reference;
		try {
			$pair = $this->lookup->resolvePair(registerRef: $reference['register'], schemaRef: $reference['schema']);
		} catch (Exception $e) {
			throw new RuntimeException($e->getMessage(), 0, $e);
		}

		return ['field' => $reference['field'], 'register' => (int)$pair['register']->getId(), 'schema' => (int)$pair['schema']->getId()];
	}//end target()

	/**
	 * The ids, looked up: a schema within its register when both are named.
	 *
	 * @param ReportSectionSource $source The source.
	 *
	 * @return array<string, int>
	 *
	 * @throws Exception When a reference does not resolve.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function resolved(ReportSectionSource $source): array {
		if ($source->register !== '' && $source->schema !== '') {
			$pair = $this->lookup->resolvePair(registerRef: $source->register, schemaRef: $source->schema);
			return ['register' => (int)$pair['register']->getId(), 'schema' => (int)$pair['schema']->getId()];
		}

		if ($source->register !== '') {
			return ['register' => (int)$this->lookup->resolveRegister(registerRef: $source->register)->getId()];
		}

		if ($source->schema !== '') {
			return ['schema' => (int)$this->lookup->resolveSchema(schemaRef: $source->schema)->getId()];
		}

		return [];
	}//end resolved()
}//end class
