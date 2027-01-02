<?php

/**
 * ExportProfileService — administering the profiles, and running one.
 *
 * A profile is an object with an owner, a name and a history (design D-3), so
 * this is where it is validated on the way in and resolved on the way out. The
 * export verb is checked here as well as at the controller, because the
 * scheduled runner and the whole-set job reach this service without passing a
 * controller at all.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Export
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use Symfony\Component\Uid\Uuid;
use Throwable;
use OCA\OpenRegister\Exception\RefusalAnswer;

/**
 * Creates, validates and runs export profiles.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A profile run needs the
 *     register, the schema, the selection, the writer, the verb and the trail.
 *     Splitting the run across two classes would move the collaborators, not
 *     reduce them.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ExportProfileService implements ExportProfileServiceInterface {

	/**
	 * Wire the collaborators.
	 *
	 * @param ExportProfileStores $stores       Profile, register and schema lookups.
	 * @param ExportProfileSteps  $steps        Selection, projection and file writing, and profile validation.
	 * @param ExportRightServiceInterface  $rightService The export verb.
	 * @param ExportAuditRecorder $recorder     The audit trail.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExportProfileStores $stores,
		private readonly ExportProfileSteps $steps,
		private readonly ExportRightServiceInterface $rightService,
		private readonly ExportAuditRecorder $recorder,
	) {
	}//end __construct()

	/**
	 * Find a profile by id.
	 *
	 * @param int $id The profile id.
	 *
	 * @return ExportProfile The profile.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no row matches.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function find(int $id): ExportProfile {
		return $this->stores->mapper->find($id);
	}//end find()

	/**
	 * The profiles a caller may list.
	 *
	 * @param string $callerUid     The caller.
	 * @param bool   $callerIsAdmin Whether the caller is an administrator.
	 *
	 * @return ExportProfile[] The profiles.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The admin listing is the
	 *     same listing with a wider scope, not a second method.
	 */
	#[\Override]
	public function listFor(string $callerUid, bool $callerIsAdmin): array {
		if ($callerIsAdmin === true) {
			return $this->stores->mapper->findAll();
		}

		return $this->stores->mapper->findByOwner($callerUid);
	}//end listFor()

	/**
	 * Create a profile.
	 *
	 * @param array<string, mixed> $data     The submitted profile.
	 * @param string               $ownerUid The owning user.
	 *
	 * @return ExportProfile The persisted profile.
	 *
	 * @throws InvalidArgumentException When the submission does not make sense.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 is the standard Symfony UID
	 *     pattern, as AuditTrailMapper::createToolInvocationEntry().
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function create(array $data, string $ownerUid): ExportProfile {
		$this->steps->validator->validate(data: $data, partial: false);

		$profile = new ExportProfile();
		$profile->setUuid((string)Uuid::v4());
		$profile->setOwner($ownerUid);
		$profile->setCreatedAt(new DateTime());
		$profile->setUpdatedAt(new DateTime());
		$this->apply(profile: $profile, data: $data);

		return $this->stores->mapper->insert($profile);
	}//end create()

	/**
	 * Update a profile.
	 *
	 * @param ExportProfile        $profile The profile to change.
	 * @param array<string, mixed> $data    The submitted changes.
	 *
	 * @return ExportProfile The persisted profile.
	 *
	 * @throws InvalidArgumentException When the submission does not make sense.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function update(ExportProfile $profile, array $data): ExportProfile {
		$this->steps->validator->validate(data: $data, partial: true);
		$this->apply(profile: $profile, data: $data);
		$profile->setUpdatedAt(new DateTime());

		return $this->stores->mapper->update($profile);
	}//end update()

	/**
	 * Delete a profile.
	 *
	 * @param ExportProfile $profile The profile to delete.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function delete(ExportProfile $profile): void {
		$this->stores->mapper->delete($profile);
	}//end delete()

	/**
	 * Refuse a caller who is neither the owner nor an administrator.
	 *
	 * @param ExportProfile       $profile The profile.
	 * @param ExportProfileCaller $caller  The caller's uid, and whether they are an administrator.
	 *
	 * @return void
	 *
	 * @throws ExportRefusedException When the caller may not touch the profile.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function assertOwnerOrAdmin(ExportProfile $profile, ExportProfileCaller $caller): void {
		if ($caller->isAdmin === true || $profile->getOwner() === $caller->uid) {
			return;
		}

		throw new ExportRefusedException(
			rule: 'profile-not-yours',
			reason: 'This export profile belongs to another user.',
			answer: new RefusalAnswer(statusCode: 403)
		);
	}//end assertOwnerOrAdmin()

	/**
	 * Run a profile as a named principal, and record what left.
	 *
	 * @param ExportProfile $profile The profile to run.
	 * @param string        $actorUid The principal the export runs as.
	 *
	 * @return array{bytes: string, rowCount: int, metadata: array<string, mixed>, filename: string} The file.
	 *
	 * @throws ExportRefusedException When the principal does not hold the export verb.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function run(ExportProfile $profile, string $actorUid): array {
		$run = new ProfileExportRun(profile: $profile, actorUid: $actorUid);
		$register = $this->registerOf(profile: $profile);
		$schema = $this->permittedSchema(run: $run);

		$objects = $this->steps->exportService->fetchExportObjects(
			request: new ExportRequest(register: $register, schema: $schema, filters: $profile->getFiltersArray())
		);

		$written = $this->steps->writer->write(projection: new ProfileProjection(profile: $profile, schema: $schema), objects: $objects);

		$this->recordCompletion(run: $run, rowCount: $written['rowCount']);

		$written['filename'] = $this->filenameFor(profile: $profile);

		return $written;
	}//end run()

	/**
	 * The profile's schema, once the principal is known to hold the export verb on it.
	 *
	 * @param ProfileExportRun $run The profile and the principal it runs as.
	 *
	 * @return Schema|null The schema, or null when the profile has none or it no longer exists.
	 *
	 * @throws ExportRefusedException When the principal does not hold the export verb; the refusal is recorded first.
	 */
	private function permittedSchema(ProfileExportRun $run): ?Schema {
		$schema = $this->schemaOf(profile: $run->profile);

		$refusal = $this->rightService->refusalForUid(schema: $schema, userId: $run->actorUid);
		if ($refusal !== null) {
			$this->recordRefusal(run: $run, refusal: $refusal);

			throw $refusal;
		}

		return $schema;
	}//end permittedSchema()

	/**
	 * Record that a profile run was refused.
	 *
	 * @param ProfileExportRun       $run     The profile and the principal it runs as.
	 * @param ExportRefusedException $refusal Why it was refused.
	 *
	 * @return void
	 */
	private function recordRefusal(ProfileExportRun $run, ExportRefusedException $refusal): void {
		$this->recorder->recordRefusal(
			refusal: new ExportRefusal(profile: ($run->profile->getName() ?? ''), rule: $refusal->getRule(), reason: $refusal->getMessage()),
			scope: new ExportScope(register: $run->profile->getRegisterId(), schema: $run->profile->getSchemaId(), actorId: $run->actorUid)
		);
	}//end recordRefusal()

	/**
	 * Record what a completed profile run let leave.
	 *
	 * @param ProfileExportRun $run      The profile and the principal it ran as.
	 * @param integer          $rowCount The rows written.
	 *
	 * @return void
	 */
	private function recordCompletion(ProfileExportRun $run, int $rowCount): void {
		$profile = $run->profile;
		$this->recorder->recordCompletion(
			completion: new ExportCompletion(
				profile: ($profile->getName() ?? ''),
				rowCount: $rowCount,
				format: ($profile->getFormat() ?? 'csv'),
				valueMode: ($profile->getValueMode() ?? ExportProfile::MODE_STORED)
			),
			scope: new ExportScope(register: $profile->getRegisterId(), schema: $profile->getSchemaId(), actorId: $run->actorUid)
		);
	}//end recordCompletion()

	/**
	 * The filename a profile writes under.
	 *
	 * @param ExportProfile $profile The profile.
	 *
	 * @return string The filename.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function filenameFor(ExportProfile $profile): string {
		$slug = preg_replace('/[^a-z0-9]+/i', '-', (string)($profile->getName() ?? 'export'));
		$slug = trim((string)$slug, '-');
		if ($slug === '') {
			$slug = 'export';
		}

		return strtolower($slug) . '_' . (new DateTime())->format('Y-m-d_His')
			. '.' . ($profile->getFormat() ?? 'csv');
	}//end filenameFor()

	/**
	 * The register a profile exports, or null when it does not resolve.
	 *
	 * @param ExportProfile $profile The profile.
	 *
	 * @return Register|null The register.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function registerOf(ExportProfile $profile): ?Register {
		if ($profile->getRegisterId() === null) {
			return null;
		}

		try {
			return $this->stores->registerMapper->find($profile->getRegisterId(), _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end registerOf()

	/**
	 * The schema a profile exports, or null on a whole-set profile.
	 *
	 * @param ExportProfile $profile The profile.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function schemaOf(ExportProfile $profile): ?Schema {
		if ($profile->getSchemaId() === null) {
			return null;
		}

		try {
			return $this->stores->schemaMapper->find($profile->getSchemaId(), _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaOf()





	/**
	 * Copy a validated submission onto the entity.
	 *
	 * @param ExportProfile        $profile The entity.
	 * @param array<string, mixed> $data    The submission.
	 *
	 * @return void
	 */
	private function apply(ExportProfile $profile, array $data): void {
		$this->applyIdentity(profile: $profile, data: $data);
		$this->applyScope(profile: $profile, data: $data);
		$this->applyShape(profile: $profile, data: $data);
	}//end apply()

	/**
	 * The name and the description.
	 *
	 * @param ExportProfile        $profile The entity.
	 * @param array<string, mixed> $data    The submission.
	 *
	 * @return void
	 */
	private function applyIdentity(ExportProfile $profile, array $data): void {
		if (isset($data['name']) === true) {
			$profile->setName((string)$data['name']);
		}

		if (array_key_exists('description', $data) === false) {
			return;
		}

		$description = null;
		if ($data['description'] !== null) {
			$description = (string)$data['description'];
		}

		$profile->setDescription($description);
	}//end applyIdentity()

	/**
	 * What the profile reads: the register, the schema, the filter and the flag.
	 *
	 * @param ExportProfile        $profile The entity.
	 * @param array<string, mixed> $data    The submission.
	 *
	 * @return void
	 */
	private function applyScope(ExportProfile $profile, array $data): void {
		if (isset($data['registerId']) === true) {
			$profile->setRegisterId((int)$data['registerId']);
		}

		if (array_key_exists('schemaId', $data) === true) {
			$this->applySchemaId(profile: $profile, schemaId: $data['schemaId']);
		}

		if (array_key_exists('filters', $data) === true) {
			$this->applyFilters(profile: $profile, filters: $data['filters']);
		}

		if (array_key_exists('wholeSet', $data) === true) {
			$profile->setWholeSet((bool)$data['wholeSet']);
		}
	}//end applyScope()

	/**
	 * Set the submitted schema id; null clears it.
	 *
	 * @param ExportProfile $profile  The entity.
	 * @param mixed         $schemaId The submitted value.
	 *
	 * @return void
	 */
	private function applySchemaId(ExportProfile $profile, mixed $schemaId): void {
		if ($schemaId !== null) {
			$schemaId = (int)$schemaId;
		}

		$profile->setSchemaId($schemaId);
	}//end applySchemaId()

	/**
	 * Set the submitted filters, stored as JSON; null clears them.
	 *
	 * @param ExportProfile $profile The entity.
	 * @param mixed         $filters The submitted value.
	 *
	 * @return void
	 */
	private function applyFilters(ExportProfile $profile, mixed $filters): void {
		$encoded = null;
		if ($filters !== null) {
			$encoded = (string)json_encode($filters);
		}

		$profile->setFilters($encoded);
	}//end applyFilters()

	/**
	 * What the file looks like: the field order, the value mode and the format.
	 *
	 * @param ExportProfile        $profile The entity.
	 * @param array<string, mixed> $data    The submission.
	 *
	 * @return void
	 */
	private function applyShape(ExportProfile $profile, array $data): void {
		if (isset($data['fields']) === true) {
			$profile->setFields((string)json_encode(array_values($data['fields'])));
		}

		$profile->setValueMode((string)($data['valueMode'] ?? $profile->getValueMode() ?? ExportProfile::MODE_STORED));
		$profile->setFormat((string)($data['format'] ?? $profile->getFormat() ?? 'csv'));

		// Present and null means "keep the files"; absent leaves it alone.
		if (array_key_exists('retentionDays', $data) === true) {
			$retention = null;
			if ($data['retentionDays'] !== null) {
				$retention = (int)$data['retentionDays'];
			}

			$profile->setRetentionDays($retention);
		}
	}//end applyShape()
}//end class
