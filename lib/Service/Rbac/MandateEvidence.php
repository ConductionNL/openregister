<?php

/**
 * Answers the mandate question for a named person: whether they hold a
 * grantable verb on an object or schema, and the evidence of what granted it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\MandateEvidenceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;
use RuntimeException;

/**
 * The permission side of the task mandate check (design D-2).
 *
 * Never runs as the system: it asks about the named person, through the same
 * per-user permission question the object endpoints ask. A missing
 * collaborator answers null (not held); a check that breaks throws, and the
 * caller refuses.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
 */
class MandateEvidence implements MandateEvidenceInterface {

	/**
	 * The evidence source of a verb an app decided through its own vote.
	 *
	 * @var string
	 */
	public const SOURCE_CUSTOM = 'custom';

	/**
	 * Constructor.
	 *
	 * @param PermissionHandlerInterface|null   $permissions The per-user permission check and its provenance.
	 * @param ObjectOperationsInterface|null    $objects     Loads the subject object.
	 * @param SchemaCatalogInterface|null       $catalog     Loads the subject's schema.
	 * @param PermissionCatalogueInterface|null $catalogue   The grantable verbs, and who declared each.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
	 */
	public function __construct(
		private readonly ?PermissionHandlerInterface $permissions = null,
		private readonly ?ObjectOperationsInterface $objects = null,
		private readonly ?SchemaCatalogInterface $catalog = null,
		private readonly ?PermissionCatalogueInterface $catalogue = null,
	) {
	}//end __construct()

	/**
	 * Whether the permission catalogue knows the verb as grantable.
	 *
	 * @param string $verb The verb.
	 *
	 * @return bool True when grantable; false without a catalogue.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-name-the-mandate-its-performer-needs
	 */
	#[\Override]
	public function isGrantable(string $verb): bool {
		return $this->catalogue?->isGrantable(verb: $verb) === true;
	}//end isGrantable()

	/**
	 * The evidence of the grant, or null when the person does not hold it.
	 *
	 * @param string        $verb The verb asked.
	 * @param string        $uid  The person.
	 * @param TaskInterface $task The task: its subject object, that object's register, and the schema when there is no subject.
	 *
	 * @return array{verb: string, source: string, rule: mixed, until: string|null, app?: string}|null The evidence, or null.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-delegate-must-hold-the-tasks-mandate
	 */
	#[\Override]
	public function evidence(string $verb, string $uid, TaskInterface $task): array|null {
		if ($this->isAnswerable(verb: $verb) === false) {
			return null;
		}

		$object = $this->subjectOf(task: $task);
		$schema = $this->schemaOf(schemaId: $task->getSchemaId(), object: $object);
		if ($schema === null) {
			return null;
		}

		$ask = (new PermissionAsk(schema: $schema, action: $verb))
			->askedBy(userId: $uid, objectOwner: null)
			->about(object: $object, register: $this->registerOf(object: $object, registerId: $task->getRegisterId()));

		return $this->evidenceFor(ask: $ask);
	}//end evidence()

	/**
	 * Whether the question can be asked at all: every collaborator is wired
	 * and the catalogue knows the verb as grantable.
	 *
	 * @param string $verb The verb asked.
	 *
	 * @return bool True when the question can be answered.
	 */
	private function isAnswerable(string $verb): bool {
		if ($this->permissions === null || $this->catalog === null) {
			return false;
		}

		return $this->isGrantable(verb: $verb);
	}//end isAnswerable()

	/**
	 * The evidence of a grant the person holds, or null when the permission
	 * check refuses the ask.
	 *
	 * @param PermissionAsk $ask The person's ask about the schema and subject.
	 *
	 * @return array{verb: string, source: string, rule: mixed, until: string|null, app?: string}|null The evidence, or null.
	 */
	private function evidenceFor(PermissionAsk $ask): ?array {
		if ($this->permissions?->hasPermission(ask: $ask) !== true) {
			return null;
		}

		return $this->provenance(ask: $ask);
	}//end evidenceFor()

	/**
	 * The register the check runs in: the subject's, else the named one.
	 *
	 * @param ObjectEntity|null $object     The subject.
	 * @param int|null          $registerId The register named by the caller.
	 *
	 * @return string|null The register, or null when neither names one.
	 */
	private function registerOf(?ObjectEntity $object, ?int $registerId): ?string {
		return $object?->getRegister() ?? $this->idOrNull(id: $registerId);
	}//end registerOf()

	/**
	 * A named id as the string the entities carry.
	 *
	 * @param int|null $id The id.
	 *
	 * @return string|null The id as a string, or null when none is named.
	 */
	private function idOrNull(?int $id): ?string {
		if ($id === null) {
			return null;
		}

		return (string)$id;
	}//end idOrNull()

	/**
	 * The task's subject object, read without the caller's rights: the
	 * question is the delegate's rights, asked next.
	 *
	 * @param TaskInterface $task The task naming the subject's uuid, register and schema.
	 *
	 * @return ObjectEntity|null The subject, or null when there is none.
	 *
	 * @throws \RuntimeException When a subject is named that cannot be loaded.
	 */
	private function subjectOf(TaskInterface $task): ObjectEntity|null {
		$uuid = trim((string)$task->getObjectUuid());
		if ($uuid === '') {
			return null;
		}

		$object = $this->objects?->find(
			id: $uuid,
			options: new ObjectFindOptions(register: $task->getRegisterId(), schema: $task->getSchemaId(), render: false, audit: false),
			_rbac: false,
			_multitenancy: false
		);

		return $object ?? throw new RuntimeException(sprintf('The subject %s could not be loaded.', $uuid));
	}//end subjectOf()

	/**
	 * The schema the check runs against: the subject's, else the named one.
	 *
	 * @param int|null          $schemaId The schema named when there is no subject.
	 * @param ObjectEntity|null $object   The subject.
	 *
	 * @return Schema|null The schema, or null when neither names one.
	 */
	private function schemaOf(?int $schemaId, ?ObjectEntity $object): ?Schema {
		$id = $this->schemaIdOf(schemaId: $schemaId, object: $object);
		if ($id === '') {
			return null;
		}

		return $this->catalog?->schemas()->find(id: $id, _rbac: false, _multitenancy: false);
	}//end schemaOf()

	/**
	 * The id of the schema the check runs against: the subject's when it
	 * names one, else the named one.
	 *
	 * @param int|null          $schemaId The schema named when there is no subject.
	 * @param ObjectEntity|null $object   The subject.
	 *
	 * @return string The schema id, or an empty string when neither names one.
	 */
	private function schemaIdOf(?int $schemaId, ?ObjectEntity $object): string {
		$id = (string)$object?->getSchema();
		if ($id !== '') {
			return $id;
		}

		return (string)$schemaId;
	}//end schemaIdOf()

	/**
	 * What granted the verb: the rule the provenance names, or the app that
	 * decided its own verb.
	 *
	 * @param PermissionAsk $ask The ask the permission check granted.
	 *
	 * @return array{verb: string, source: string, rule: mixed, until: string|null, app?: string} The evidence.
	 */
	private function provenance(PermissionAsk $ask): array {
		$verb   = $ask->action;
		$record = $this->provenanceRecord(ask: $ask);

		if (($record['granted'] ?? false) === true) {
			return $this->ruleEvidence(verb: $verb, record: $record);
		}

		// Granted by hasPermission yet named by no rule in the cascade: an
		// app decided its own verb through its vote, or nothing narrowed it.
		return $this->customEvidence(verb: $verb) ?? [
			'verb' => $verb,
			'source' => (string)($record['source'] ?? 'none'),
			'rule' => null,
			'until' => null,
		];
	}//end provenance()

	/**
	 * The permission cascade's provenance record for the asked verb.
	 *
	 * @param PermissionAsk $ask The ask the permission check granted.
	 *
	 * @return array<string, mixed> The record, empty when the cascade names none.
	 */
	private function provenanceRecord(PermissionAsk $ask): array {
		$request = new ProvenanceRequest(schema: $ask->schema, actions: [$ask->action], userId: (string)$ask->userId, object: $ask->object);

		return ($this->permissions?->provenanceFor(request: $request)[$ask->action] ?? []);
	}//end provenanceRecord()

	/**
	 * The evidence of a verb a rule in the cascade granted.
	 *
	 * @param string               $verb   The verb.
	 * @param array<string, mixed> $record The granted provenance record.
	 *
	 * @return array{verb: string, source: string, rule: mixed, until: string|null} The evidence.
	 */
	private function ruleEvidence(string $verb, array $record): array {
		return [
			'verb' => $verb,
			'source' => (string)($record['source'] ?? 'none'),
			'rule' => ($record['role'] ?? null) ?? ($record['rule'] ?? null),
			'until' => $this->untilOf(rule: ($record['rule'] ?? null)),
		];
	}//end ruleEvidence()

	/**
	 * The evidence of a verb an app declared and decided through its own
	 * vote, or null when the verb is canonical or undeclared.
	 *
	 * @param string $verb The verb.
	 *
	 * @return array{verb: string, source: string, rule: null, until: null, app: string}|null The evidence, or null.
	 */
	private function customEvidence(string $verb): ?array {
		$declaration = $this->catalogue?->declarationFor(verb: $verb);
		if ($declaration === null || ($declaration['canonical'] ?? true) !== false) {
			return null;
		}

		return [
			'verb' => $verb,
			'source' => self::SOURCE_CUSTOM,
			'rule' => null,
			'until' => null,
			'app' => (string)($declaration['app'] ?? ''),
		];
	}//end customEvidence()

	/**
	 * The end date a grant entry carries, when it carries one.
	 *
	 * @param mixed $rule The grant entry.
	 *
	 * @return string|null The `until`, or null.
	 */
	private function untilOf(mixed $rule): ?string {
		if (is_array($rule) === false || isset($rule['until']) === false || is_scalar($rule['until']) === false) {
			return null;
		}

		return (string)$rule['until'];
	}//end untilOf()
}//end class
