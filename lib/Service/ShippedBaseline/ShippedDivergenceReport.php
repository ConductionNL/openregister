<?php

/**
 * Where an app-shipped schema differs from what its app shipped (REQ-LCA-002).
 *
 * Reads the stored baseline and the live schema and lists, part by part, what
 * the instance changed. Only the parts the baseline holds are compared: a
 * baseline recorded before the annotations part was guarded has none, and
 * comparing the live annotations against nothing would report every one of
 * them as a local change. An untouched schema reports an empty list.
 *
 * Each local change names who made it and when (`changedBy`, `changedByName`,
 * `changedAt`, `changedCause`), read from the schema's edits on the audit trail
 * (task 2.2). A change the trail does not explain carries none of those fields:
 * absent, never a `null` actor that would read as "nobody".
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ConfigurationDeployment\ShippedDivergenceSourceInterface;
use Throwable;

/**
 * The divergence of one app-shipped schema from its baseline.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class ShippedDivergenceReport implements ShippedDivergenceSourceInterface {

	/**
	 * The subject prefix of a schema.
	 *
	 * @var string
	 */
	private const SCHEMA_PREFIX = 'schema:';

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas    Where the live schema is read.
	 * @param ShippedBaselineStore  $baselines  Where the baseline is kept.
	 * @param DivergenceComparator  $comparator Lists the parts that differ.
	 * @param LocalEditAttribution|null $attribution Names who changed each part and when; null reports without.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly ShippedBaselineStore $baselines,
		private readonly DivergenceComparator $comparator,
		private readonly ?LocalEditAttribution $attribution=null,
	) {
	}//end __construct()

	/**
	 * Where a schema subject differs from what its app shipped.
	 *
	 * @param string $subject The subject reference, `schema:<slug>`.
	 *
	 * @return array{schema: string, shipped: bool, found: bool, app: string|null, appVersion: string|null,
	 *     recordedAt: string|null, divergences: list<array<string, mixed>>}|null
	 *     The report, or null for a subject that is not a schema.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function forSubject(string $subject): ?array {
		if (str_starts_with($subject, self::SCHEMA_PREFIX) === false) {
			return null;
		}

		$slug     = substr($subject, strlen(self::SCHEMA_PREFIX));
		$baseline = $this->baselines->read(subject: $subject);
		if ($this->comparator->hasBaseline(baseline: ($baseline['definition'] ?? null)) === false) {
			return self::emptyReport(slug: $slug);
		}

		return $this->shippedReport(slug: $slug, baseline: $baseline);
	}//end forSubject()

	/**
	 * The report of a schema its app shipped: the baseline's origin and, when the schema is still there, its divergences.
	 *
	 * @param string               $slug     The schema slug.
	 * @param array<string, mixed> $baseline The stored baseline.
	 *
	 * @return array{schema: string, shipped: bool, found: bool, app: mixed, appVersion: mixed,
	 *     recordedAt: mixed, divergences: list<array<string, mixed>>} The report.
	 */
	private function shippedReport(string $slug, array $baseline): array {
		$report = array_merge(self::emptyReport(slug: $slug), self::shippedFields(baseline: $baseline));
		$schema = $this->schema(slug: $slug);
		if ($schema === null) {
			return $report;
		}

		$report['found']       = true;
		$report['divergences'] = $this->divergences(schema: $schema, definition: $baseline['definition']);
		return $report;
	}//end shippedReport()

	/**
	 * The report of a schema that was not shipped (or not found): every field at its default.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array{schema: string, shipped: bool, found: bool, app: null, appVersion: null,
	 *     recordedAt: null, divergences: array{}} The empty report.
	 */
	private static function emptyReport(string $slug): array {
		return [
			'schema' => $slug,
			'shipped' => false,
			'found' => false,
			'app' => null,
			'appVersion' => null,
			'recordedAt' => null,
			'divergences' => [],
		];
	}//end emptyReport()

	/**
	 * The report fields a stored baseline supplies.
	 *
	 * @param array<string, mixed> $baseline The stored baseline.
	 *
	 * @return array{shipped: true, app: mixed, appVersion: mixed, recordedAt: mixed} The fields.
	 */
	private static function shippedFields(array $baseline): array {
		return [
			'shipped' => true,
			'app' => $baseline['app'],
			'appVersion' => $baseline['appVersion'],
			'recordedAt' => $baseline['recordedAt'],
		];
	}//end shippedFields()

	/**
	 * The parts of the live schema that differ from the baseline, attributed where possible.
	 *
	 * @param Schema               $schema     The live schema.
	 * @param array<string, mixed> $definition The baseline definition.
	 *
	 * @return list<array<string, mixed>> The divergences.
	 */
	private function divergences(Schema $schema, array $definition): array {
		$divergences = $this->comparator->report(
			baseline: $definition,
			live: array_intersect_key(LiveDescriptor::of(schema: $schema), $definition)
		);
		if ($this->attribution === null || $schema->getId() === null) {
			return $divergences;
		}

		return $this->attribution->attribute(schemaId: (int)$schema->getId(), divergences: $divergences);
	}//end divergences()

	/**
	 * The live schema, or null when it is gone.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return Schema|null The schema.
	 */
	private function schema(string $slug): ?Schema {
		if ($slug === '') {
			return null;
		}

		try {
			return $this->schemas->find(id: $slug, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end schema()
}//end class
