<?php

/**
 * The schemas whose notifications a reader is offered.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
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
use Psr\Log\LoggerInterface;

/**
 * Reads the schemas a reader may see and keeps one row per owning app and slug.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-preference-list-names-each-rule-once
 */
class ListableSchemas {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface                $schemaMapper  Mapper used to enumerate accessible schemas.
	 * @param LoggerInterface                      $logger        Logger for diagnostics.
	 * @param ActiveOrganisationReaderInterface|null $organisations The reader's memberships; null lists the active organisation's schemas only.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly LoggerInterface $logger,
		private readonly ?ActiveOrganisationReaderInterface $organisations = null,
	) {
	}//end __construct()

	/**
	 * The schemas to list, one per owning app and slug, or null when they cannot be read.
	 *
	 * @return array<int, Schema>|null The schemas.
	 */
	public function find(): ?array {
		$readable = $this->readableSchemas();
		if ($readable === null) {
			return null;
		}

		return $this->onePerSlug(schemas: $readable['schemas'], activeIds: $readable['activeIds']);
	}//end find()

	/**
	 * One schema per owning app and slug, the highest version.
	 *
	 * A preference is keyed by the schema slug, so two rows with one slug (an
	 * older version an import left behind) could only list every rule twice.
	 * The highest version wins, then the highest id; another app's schema with
	 * the same slug stays its own row.
	 *
	 * @param iterable<Schema> $schemas The schemas.
	 * @param array<int, bool> $activeIds Ids of the rows the active organisation reads; those win a tie.
	 *
	 * @return array<int, Schema> The schemas to list.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-preference-list-names-each-rule-once
	 */
	private function onePerSlug(iterable $schemas, array $activeIds = []): array {
		$kept = [];
		foreach ($schemas as $schema) {
			$key = self::slugKeyOf(schema: $schema);
			if (isset($kept[$key]) === false || $this->outranks(schema: $schema, than: $kept[$key], activeIds: $activeIds) === true) {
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
	 * @param array<int, bool> $activeIds Ids of the rows the active organisation reads.
	 *
	 * @return bool
	 */
	private function outranks(Schema $schema, Schema $than, array $activeIds): bool {
		$candidateActive = isset($activeIds[(int)$schema->getId()]);
		$keptActive = isset($activeIds[(int)$than->getId()]);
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
		if ($this->organisations === null) {
			return [];
		}

		$members = array_fill_keys($this->organisations->memberOrganisationUuids(), true);
		if ($members === []) {
			return [];
		}

		return $this->schemasOwnedBy(members: $members);
	}//end memberOrganisationSchemas()

	/**
	 * Every schema, across tenants, that has no organisation or belongs to one of these.
	 *
	 * @param array<string, true> $members The member organisation uuids, as keys.
	 *
	 * @return array<int, Schema>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	private function schemasOwnedBy(array $members): array {
		$extra = [];
		foreach ($this->schemaMapper->findAll(_multitenancy: false) as $schema) {
			$organisation = trim((string)($schema->getOrganisation() ?? ''));
			if ($organisation === '' || isset($members[$organisation]) === true) {
				$extra[] = $schema;
			}
		}

		return $extra;
	}//end schemasOwnedBy()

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

	/**
	 * The schemas a reader's notifications come from, or null when they cannot be read.
	 *
	 * The active organisation's schemas (multitenancy on), plus those of the
	 * reader's other organisations: an app's schemas belong to the
	 * organisation that imported them, and a member acting in another of
	 * their organisations still gets those notifications. Never another
	 * organisation's rows; a copy the active organisation reads wins.
	 *
	 * @return array{schemas: array<int, Schema>, activeIds: array<int, true>}|null The schemas, and the ids of the active organisation's.
	 */
	private function readableSchemas(): ?array {
		try {
			$schemas   = $this->schemaMapper->findAll();
			$activeIds = [];
			foreach ($schemas as $schema) {
				$activeIds[(int)$schema->getId()] = true;
			}

			return ['schemas' => array_merge($schemas, $this->memberOrganisationSchemas()), 'activeIds' => $activeIds];
		} catch (\Throwable $e) {
			$this->logger->warning('[NotificationPreferenceService] schema enumeration failed: ' . $e->getMessage());
			return null;
		}
	}//end readableSchemas()
}//end class
