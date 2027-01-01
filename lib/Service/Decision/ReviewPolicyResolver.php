<?php

/**
 * OpenRegister ReviewPolicyResolver
 *
 * Finds the review policy that governs an entity relation: its schema's
 * `x-openregister-review`, reached through the relation's own object or the
 * object a file belongs to, else the instance default. A file with no owning
 * object, or one whose owner is unknown, gets the closed policy (#4692).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Decision
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Decision;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ReviewPolicySettingsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves a relation's policy and describes its subject for listeners.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class ReviewPolicyResolver implements ReviewPolicySettingsInterface {

	/**
	 * The subject type of a decision on an entity relation.
	 */
	public const SUBJECT_TYPE = 'entity-relation';

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface       $schemaMapper Reads the schema's declaration.
	 * @param FileSettingsReaderInterface $fileSettings Holds the instance default.
	 * @param ReviewPolicyFileOwners      $fileOwners   Finds a relation's file and the object it belongs to.
	 * @param LoggerInterface             $logger       Records a policy that could not be read.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly FileSettingsReaderInterface $fileSettings,
		private readonly ReviewPolicyFileOwners $fileOwners,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check an instance review default as a schema annotation is checked, and give it in its stored form.
	 *
	 * @param mixed $declaration The declaration, as a settings save carries it.
	 *
	 * @return array<string, mixed> The policy as it is stored.
	 *
	 * @throws InvalidArgumentException When the declaration names an ownership nobody can honour.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReviewPolicy::fromDeclaration is its named constructor.
	 */
	#[\Override]
	public function normalise(mixed $declaration): array {
		$errors = (new ReviewAnnotationValidator())->validate(configuration: [ReviewPolicy::ANNOTATION => $declaration]);
		if ($errors !== []) {
			throw new InvalidArgumentException(implode(' ', array_column($errors, 'message')));
		}

		return ReviewPolicy::fromDeclaration(declaration: $declaration)->toArray();
	}//end normalise()

	/**
	 * The policy for a relation and a description of what it is on.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 *
	 * @return array{policy: ReviewPolicy, subject: array<string, mixed>}
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function forRelation(EntityRelationInterface $relation): array {
		$subject = $this->subjectOf(relation: $relation);
		$lookupFailed = (($subject['lookupFailed'] ?? false) === true);
		unset($subject['lookupFailed']);
		$schema = (string)($subject['schema'] ?? '');

		if ($lookupFailed === true) {
			// Closed: the file belongs to no object, or its object could not be
			// found, so no schema governs it. Never fall to the instance
			// default, which is open when unset (Ruben, 8 Dec 2026, #4692).
			return ['policy' => $this->closedPolicy(), 'subject' => $subject];
		}

		if ($schema === '') {
			return ['policy' => $this->instanceDefault(), 'subject' => $subject];
		}

		return ['policy' => $this->schemaPolicy(schema: $schema), 'subject' => $subject];
	}//end forRelation()

	/**
	 * The policy a schema declares: its review annotation, else the instance default; closed when it cannot be read.
	 *
	 * @param string $schema The schema id.
	 *
	 * @return ReviewPolicy The policy.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReviewPolicy::fromDeclaration is its named constructor.
	 */
	private function schemaPolicy(string $schema): ReviewPolicy {
		try {
			$configuration = ($this->schemaMapper->find(id: $schema, _rbac: false, _multitenancy: false)->getConfiguration() ?? []);
		} catch (Throwable $error) {
			// Fail closed: a policy that cannot be read is decider-owned with
			// no supervisors and hides the decision from other reviewers, so
			// only the decider and an administrator may see or change it.
			$this->logger->warning(
				message: '[ReviewPolicyResolver] The schema could not be read; the decision stays with its decider.',
				context: ['schema' => $schema, 'error' => $error->getMessage()]
			);
			return $this->closedPolicy();
		}

		if (array_key_exists(ReviewPolicy::ANNOTATION, $configuration) === false) {
			return $this->instanceDefault();
		}

		return ReviewPolicy::fromDeclaration(declaration: $configuration[ReviewPolicy::ANNOTATION]);
	}//end schemaPolicy()

	/**
	 * What the relation is on: its own object, or the object its file belongs to.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 *
	 * @return array<string, mixed> subjectType, subjectId, fileId, objectId,
	 *                              register, schema and objectUuid; `lookupFailed`
	 *                              (true) when the file-to-object lookup threw, the
	 *                              file itself could not be found, or the file
	 *                              belongs to no object (#4692).
	 */
	private function subjectOf(EntityRelationInterface $relation): array {
		$subject = $this->relationSubject(relation: $relation);

		$fileId = (int)($relation->getFileId() ?? 0);
		if ((string)$subject['schema'] !== '' || $fileId <= 0) {
			return $subject;
		}

		return $this->withFileOwner(subject: $subject, fileId: $fileId);
	}//end subjectOf()

	/**
	 * The subject as the relation itself records it.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 *
	 * @return array<string, mixed> subjectType, subjectId, fileId, objectId, register, schema and objectUuid.
	 */
	private function relationSubject(EntityRelationInterface $relation): array {
		return [
			'subjectType' => self::SUBJECT_TYPE,
			'subjectId' => (string)$relation->getId(),
			'fileId' => $relation->getFileId(),
			'objectId' => $relation->getObjectId(),
			'register' => $relation->getRegisterId(),
			'schema' => $relation->getSchemaId(),
			'objectUuid' => $relation->getObjectUuid(),
		];
	}//end relationSubject()

	/**
	 * Complete a subject on a file with the register, schema and uuid of the object owning that file.
	 *
	 * @param array<string, mixed> $subject The relation's own subject, naming no schema.
	 * @param int                  $fileId  The file the relation is on.
	 *
	 * @return array<string, mixed> The subject; `lookupFailed` (true) when the file
	 *                              could not be found, its owner lookup threw or it has no owner.
	 */
	private function withFileOwner(array $subject, int $fileId): array {
		try {
			$node = $this->fileOwners->rootFolder->getFirstNodeById($fileId);
			if ($node === null) {
				// The file cannot be found, so nothing says which object (and schema) it belongs to: that is an
				// unknown owner, not a file without one, and an unknown policy fails closed.
				return $this->withLookupFailed(subject: $subject);
			}

			$object = $this->fileOwners->owners->find(file: $node);
		} catch (Throwable $error) {
			$this->logOwnerLookupFailure(fileId: $fileId, error: $error);
			return $this->withLookupFailed(subject: $subject);
		}

		return $this->withOwner(subject: $subject, object: $object);
	}//end withFileOwner()

	/**
	 * Log that the object owning a file could not be looked up.
	 *
	 * @param int       $fileId The file the relation is on.
	 * @param Throwable $error  What the lookup threw.
	 *
	 * @return void
	 */
	private function logOwnerLookupFailure(int $fileId, Throwable $error): void {
		$this->logger->info(
			message: '[ReviewPolicyResolver] The file\'s object could not be found; the decision stays with its decider.',
			context: ['fileId' => $fileId, 'error' => $error->getMessage()]
		);
	}//end logOwnerLookupFailure()

	/**
	 * Mark a subject whose owning object is unknown or absent, so its policy is closed.
	 *
	 * @param array<string, mixed> $subject The subject.
	 *
	 * @return array<string, mixed> The subject with `lookupFailed` true.
	 */
	private function withLookupFailed(array $subject): array {
		$subject['lookupFailed'] = true;

		return $subject;
	}//end withLookupFailed()

	/**
	 * Take the register, schema and uuid of the object owning the file; a file that belongs to no object
	 * is marked for the closed policy, as an unknown owner is (Ruben, 8 Dec 2026, #4692).
	 *
	 * @param array<string, mixed> $subject The subject.
	 * @param ObjectEntity|null    $object  The object owning the file, if any.
	 *
	 * @return array<string, mixed> The subject.
	 */
	private function withOwner(array $subject, ?ObjectEntity $object): array {
		if ($object === null) {
			return $this->withLookupFailed(subject: $subject);
		}

		$subject['register']   = $object->getRegister();
		$subject['schema']     = $object->getSchema();
		$subject['objectUuid'] = $object->getUuid();

		return $subject;
	}//end withOwner()

	/**
	 * The policy for a declaration that cannot be read: decider-owned, no supervisors, others hidden.
	 *
	 * @return ReviewPolicy The policy.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReviewPolicy::fromDeclaration is its named constructor.
	 */
	private function closedPolicy(): ReviewPolicy {
		return ReviewPolicy::fromDeclaration(declaration: ['ownership' => ReviewPolicy::OWNERSHIP_DECIDER, 'hideOthers' => true]);
	}//end closedPolicy()

	/**
	 * The instance default, for a schema without its own declaration. Unset is open.
	 *
	 * @return ReviewPolicy The policy.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReviewPolicy::fromDeclaration is its named constructor.
	 */
	private function instanceDefault(): ReviewPolicy {
		$settings = $this->fileSettings->getFileSettingsOnly();

		return ReviewPolicy::fromDeclaration(declaration: ($settings[ReviewPolicy::SETTINGS_KEY] ?? null));
	}//end instanceDefault()
}//end class
