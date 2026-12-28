<?php

/**
 * OpenRegister Gdpr CaseObjectAccessor
 *
 * Thin shared helper the case-engine services use to load and persist a
 * data-subject-request case through {@see ObjectService} under RBAC +
 * multitenancy (ADR-001 — no custom Entity/Mapper), pinning every write to the
 * DSAR processing activity so the immutable, hash-chained audit trail records it
 * (ADR-022). Centralised here so the harvest, redaction, bundle and sweep
 * services do not each re-implement the load/pin/save dance (ADR-011).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Case;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Db\DoesNotExistException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\DsarService;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Load + audited-save helper for data-subject-request case objects.
 */
class CaseObjectAccessor implements CaseObjectAccessorInterface {

	/**
	 * The findAll() config selecting every case object.
	 *
	 * @var array{filters: array{register: string, schema: string}}
	 */
	private const CASE_QUERY = ['filters' => ['register' => self::REGISTER_SLUG, 'schema' => self::SCHEMA_SLUG]];

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService RBAC + tenant scoped object store.
	 * @param DsarService $dsarService Resolves the DSAR processing activity for audit pinning.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly DsarService $dsarService,
	) {
	}//end __construct()

	/**
	 * Load a case object by uuid under the caller's RBAC + tenant scope.
	 *
	 * @param string $caseUuid The case object uuid/id.
	 *
	 * @return ObjectEntity|null The case, or null when absent or unauthorised.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	#[\Override]
	public function load(string $caseUuid): ?ObjectEntity {
		try {
			return (new WriteCause())->asLookup(fn () => $this->objectService->find(
				id: $caseUuid,
				options: new ObjectFindOptions(register: self::REGISTER_SLUG, schema: self::SCHEMA_SLUG),
				_rbac: true,
				_multitenancy: true
			));
		} catch (DoesNotExistException) {
			// The object layer throws for an id no table holds; every caller reads
			// null as "absent or not yours" and answers 404, never a 500.
			return null;
		}
	}//end load()

	/**
	 * Load every case object in the register/schema as ObjectEntity instances.
	 *
	 * Used by the retention sweep, which needs the entities (not rendered
	 * arrays) so it can consult RetentionService legal-hold / immutability on
	 * each. Queries via ObjectService (RBAC + tenant scoped), then re-loads each
	 * result by uuid so the sweep operates on live entities.
	 *
	 * @return ObjectEntity[] The case entities (possibly empty).
	 *
	 * @spec openspec/specs/dsar-retention-sweep/spec.md
	 */
	#[\Override]
	public function findAllCaseEntities(): array {
		$rendered = $this->objectService->findAll(config: self::CASE_QUERY, _rbac: true, _multitenancy: true);

		$entities = [];
		foreach ($rendered as $row) {
			$entity = $this->reload(row: $row);
			if ($entity !== null) {
				$entities[] = $entity;
			}
		}

		return $entities;
	}//end findAllCaseEntities()

	/**
	 * Re-load one rendered row as a live entity, by its `@self.uuid` or `id`.
	 *
	 * @param mixed $row One rendered findAll() row.
	 *
	 * @return ObjectEntity|null The entity, or null when the row names no case or it cannot be loaded.
	 */
	private function reload(mixed $row): ?ObjectEntity {
		// FindAll() hands back ObjectEntity rows already; a rendered array is re-loaded by its uuid.
		if ($row instanceof ObjectEntity) {
			return $row;
		}

		$uuid = '';
		if (is_array($row) === true) {
			$uuid = (string)($row['@self']['uuid'] ?? ($row['id'] ?? ''));
		}

		if ($uuid === '') {
			return null;
		}

		return $this->load(caseUuid: $uuid);
	}//end reload()

	/**
	 * Delete a case dossier via ObjectService, flagged as a retention sweep.
	 *
	 * The retention-sweep flag lets the delete pass the archival-annotation
	 * guard that rejects user-driven deletes; the delete is still RBAC + tenant
	 * scoped and audited.
	 *
	 * @param string $caseUuid The case object uuid.
	 *
	 * @return bool True when the dossier was deleted.
	 *
	 * @spec openspec/specs/dsar-retention-sweep/spec.md
	 */
	#[\Override]
	public function deleteForSweep(string $caseUuid): bool {
		return $this->objectService->deleteObject(
			deletion: new ObjectDeletion(
				uuid: $caseUuid,
				target: new ObjectFindTarget(register: self::REGISTER_SLUG, schema: self::SCHEMA_SLUG)
			),
			_rbac: true,
			_multitenancy: true,
			_retentionSweep: true
		);
	}//end deleteForSweep()

	/**
	 * Persist a mutated case, pinned to the DSAR processing activity so the
	 * immutable audit trail records the write under that activity.
	 *
	 * @param ObjectEntity $case The loaded case entity.
	 * @param array<string, mixed> $data The full replacement payload for the case.
	 *
	 * @return ObjectEntity The saved case.
	 *
	 * @spec openspec/specs/dsar-case-api/spec.md
	 */
	#[\Override]
	public function save(ObjectEntity $case, array $data): ObjectEntity {
		$case->setObject($data);
		$this->pinToDsarActivity(case: $case);

		return $this->objectService->saveObject(
			object: $case,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER_SLUG, schema: self::SCHEMA_SLUG),
				uuid: $case->getUuid()
			),
			_rbac: true,
			_multitenancy: true
		);
	}//end save()

	/**
	 * Pin a case to the DSAR processing activity, when one is configured.
	 *
	 * @param ObjectEntity $case The case about to be saved.
	 *
	 * @return void
	 */
	private function pinToDsarActivity(ObjectEntity $case): void {
		$activity = $this->dsarService->getDsarProcessingActivityUuid();
		if ($activity !== null) {
			$case->setProcessingActivityId($activity);
		}
	}//end pinToDsarActivity()
}//end class
