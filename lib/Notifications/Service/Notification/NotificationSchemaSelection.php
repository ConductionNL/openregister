<?php

/**
 * The schemas a reader's notification preferences are listed for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-preference-list-names-each-rule-once
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;

/**
 * Lists each declared rule once: one schema per owning app and slug, never another organisation's rows.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-preference-list-names-each-rule-once
 */
class NotificationSchemaSelection {

	/**
	 * Ids of the rows the active organisation reads, set by readable(); those win a tie.
	 *
	 * @var array<int, bool>
	 */
	private array $activeIds = [];

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Enumerates the schemas the reader may read.
	 * @param ?ActiveOrganisationReaderInterface $organisations The reader's memberships; null lists the active organisation's schemas only.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ?ActiveOrganisationReaderInterface $organisations,
	) {
	}//end __construct()

	/**
	 * The schemas whose rules a reader is listed: the active organisation's
	 * (multitenancy on), plus those of the reader's other organisations, one
	 * per owning app and slug, the active organisation's copy winning.
	 *
	 * @return array<int, Schema> The schemas to list.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-preference-list-names-each-rule-once
	 */
	public function readable(): array {
		$schemas = $this->schemaMapper->findAll();
		$this->activeIds = [];
		foreach ($schemas as $schema) {
			$this->activeIds[(int)$schema->getId()] = true;
		}

		return $this->onePerSlug(schemas: array_merge($schemas, $this->memberOrganisationSchemas()));
	}//end readable()

	/**
	 * One schema per owning app and slug, the highest version.
	 *
	 * A preference is keyed by the schema slug, so two rows with one slug (an
	 * older version an import left behind) could only list every rule twice.
	 * The highest version wins, then the highest id; another app's schema with
	 * the same slug stays its own row.
	 *
	 * @param iterable<Schema> $schemas The schemas.
	 *
	 * @return array<int, Schema> The schemas to list.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-preference-list-names-each-rule-once
	 */
	private function onePerSlug(iterable $schemas): array {
		$kept = [];
		foreach ($schemas as $schema) {
			$key = self::slugKeyOf(schema: $schema);
			if (isset($kept[$key]) === false || $this->outranks(schema: $schema, than: $kept[$key]) === true) {
				$kept[$key] = $schema;
			}
		}

		return array_values($kept);
	}//end onePerSlug()

	/**
	 * Whether a schema row should be listed instead of another with its slug.
	 *
	 * A row the active organisation reads wins over one only another of the
	 * reader's organisations holds; between equals, the later version wins.
	 *
	 * @param Schema           $schema    The candidate.
	 * @param Schema           $than      The row kept so far.
	 *
	 * @return bool
	 */
	private function outranks(Schema $schema, Schema $than): bool {
		$candidateActive = isset($this->activeIds[(int)$schema->getId()]);
		$keptActive = isset($this->activeIds[(int)$than->getId()]);
		if ($candidateActive !== $keptActive) {
			return $candidateActive;
		}

		return $this->isNewer(schema: $schema, than: $than);
	}//end outranks()

	/**
	 * The schemas the reader's other organisations hold, beyond the active one's.
	 *
	 * An app's schemas belong to the organisation that imported them, so a
	 * reader acting in another of their organisations would otherwise see an
	 * empty list. Only organisations the reader is a member of count (and rows
	 * held by no organisation); never another organisation's rows.
	 *
	 * @return array<int, Schema> The extra schemas.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	private function memberOrganisationSchemas(): array {
		$members = $this->memberOrganisations();
		if ($members === []) {
			return [];
		}

		$extra = [];
		foreach ($this->schemaMapper->findAll(_multitenancy: false) as $schema) {
			$organisation = trim((string)($schema->getOrganisation() ?? ''));
			if ($organisation === '' || isset($members[$organisation]) === true) {
				$extra[] = $schema;
			}
		}

		return $extra;
	}//end memberOrganisationSchemas()

	/**
	 * The reader's organisations, as a set of uuids; none without a membership reader.
	 *
	 * @return array<string, bool> The organisation uuids.
	 */
	private function memberOrganisations(): array {
		if ($this->organisations === null) {
			return [];
		}

		return array_fill_keys($this->organisations->memberOrganisationUuids(), true);
	}//end memberOrganisations()

	/**
	 * The identity a schema is de-duplicated on: its owning app and its slug (or id).
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string The key.
	 */
	private static function slugKeyOf(Schema $schema): string {
		return (string)($schema->getApplication() ?? '').'|'.(string)($schema->getSlug() ?? $schema->getId());
	}//end slugKeyOf()

	/**
	 * Whether a schema row is a later version of another with its slug.
	 *
	 * @param Schema $schema The candidate.
	 * @param Schema $than   The row kept so far.
	 *
	 * @return bool
	 */
	private function isNewer(Schema $schema, Schema $than): bool {
		$order = version_compare((string)($schema->getVersion() ?? '0'), (string)($than->getVersion() ?? '0'));
		if ($order !== 0) {
			return $order > 0;
		}

		return (int)$schema->getId() > (int)$than->getId();
	}//end isNewer()
}//end class
