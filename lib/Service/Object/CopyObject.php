<?php

/**
 * The links a copy takes along: relation rows and incoming array references.
 *
 * 🔴 NOTHING THE CALLER COULD NOT DO BY HAND (D-4). Every link is written under
 * the caller's own rights. A link the caller may not write is reported as
 * `skipped` with the reason and does not stop the copy: the copy itself was
 * already allowed, and refusing it for one list the caller cannot edit would
 * make the whole act depend on somebody else's rights.
 *
 * 🔴 THE SOURCE IS NEVER CHANGED. Relation rows are written with the COPY as
 * their source; an incoming reference gains the copy BESIDE the source, it
 * never swaps one for the other. A single-valued reference is left alone and
 * reported, because the only way to point it at the copy is to take it away
 * from the source.
 *
 * Provenance rows (`split`, `derive`) and prose rows are not copied: they say
 * where the source came from or which text on the source names something, and
 * neither is true of the copy.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies the links a caller chose onto a copy and reports each one.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */
class CopyObject {

	/**
	 * The link kinds this service copies.
	 *
	 * @var array<int, string>
	 */
	public const LINK_KINDS = ['relationRows', 'incoming'];

	/**
	 * Every link kind a request may name.
	 *
	 * @var array<int, string>
	 */
	public const INCLUDE_KINDS = ['relationRows', 'incoming', 'files'];

	/**
	 * The most referring objects one copy updates.
	 */
	public const MAX_REFERRERS = 500;

	/**
	 * The outcome of a link written.
	 */
	public const COPIED = 'copied';

	/**
	 * The outcome of a link left out.
	 */
	public const SKIPPED = 'skipped';

	/**
	 * The fields of a relation row that describe the link, carried onto the copy's row.
	 *
	 * @var array<int, string>
	 */
	private const ROW_FIELDS = [
		'targetUuid',
		'targetRegister',
		'targetSchema',
		'targetUrl',
		'targetTitle',
		'kind',
		'relationType',
		'label',
		'inverseLabel',
		'symmetric',
		'origin',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectRelationMapperInterface $relations   The relation rows.
	 * @param PermissionHandlerInterface    $permissions The caller's rights on a referring object.
	 * @param SchemaMapperInterface         $schemas     The schema of a referring object.
	 * @param LoggerInterface               $logger      Logger.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function __construct(
		private readonly ObjectRelationMapperInterface $relations,
		private readonly PermissionHandlerInterface $permissions,
		private readonly SchemaMapperInterface $schemas,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The link kinds of a request that this service does not know.
	 *
	 * @param array<int|string, mixed> $include The requested kinds.
	 *
	 * @return array<int, string> The unknown ones, empty when all are known.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public static function unknownKinds(array $include): array {
		$unknown = [];
		foreach ($include as $kind) {
			if (is_string($kind) === true && in_array($kind, self::INCLUDE_KINDS, true) === true) {
				continue;
			}

			$unknown[] = gettype($kind);
			if (is_scalar($kind) === true) {
				$unknown[array_key_last($unknown)] = (string) $kind;
			}
		}

		return $unknown;
	}//end unknownKinds()

	/**
	 * Copy the chosen links onto the copy.
	 *
	 * @param ObjectCopyLinks    $pair    The source, the copy and the object service, used under the caller's rights.
	 * @param array<int, string> $include The link kinds to take along.
	 *
	 * @return array{relationRows: list<array<string, mixed>>, incoming: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function links(ObjectCopyLinks $pair, array $include): array {
		$links = ['relationRows' => [], 'incoming' => []];
		if (in_array('relationRows', $include, true) === true) {
			$links['relationRows'] = $this->relationRows(pair: $pair);
		}

		if (in_array('incoming', $include, true) === true) {
			$links['incoming'] = $this->incoming(pair: $pair);
		}

		return $links;
	}//end links()

	/**
	 * Re-create the source's own relation rows with the copy as their source.
	 *
	 * A row to another object needs the caller to be able to read that object,
	 * as adding the link by hand does.
	 *
	 * @param ObjectCopyLinks $pair The source, the copy and the object service.
	 *
	 * @return list<array<string, mixed>> One outcome per row.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function relationRows(ObjectCopyLinks $pair): array {
		$outcomes = [];
		foreach ($this->relations->findBySource(sourceUuid: (string) $pair->source->getUuid()) as $row) {
			$reason = $this->rowRefusal(row: $row, objects: $pair->objects);
			if ($reason === null) {
				$this->relations->createFromArray($this->rowFor(row: $row, copy: $pair->copy));
			}

			$outcomes[] = [
				'id' => (string) $row->getUuid(),
				'title' => (string) ($row->getTargetTitle() ?? ($row->getTargetUuid() ?? ($row->getTargetUrl() ?? ''))),
				...$this->verdict(reason: $reason),
			];
		}

		return $outcomes;
	}//end relationRows()

	/**
	 * Add the copy beside the source in every array-valued reference to the source.
	 *
	 * Each referring object is read and updated under the caller's own rights.
	 *
	 * @param ObjectCopyLinks $pair The source, the copy and the object service.
	 *
	 * @return list<array<string, mixed>> One outcome per referring object.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function incoming(ObjectCopyLinks $pair): array {
		$sourceUuid = (string) $pair->source->getUuid();
		$used       = $pair->objects->getObjectUsedBy(objectId: $sourceUuid, query: ['_limit' => self::MAX_REFERRERS], _rbac: true, _multitenancy: true);

		$outcomes = [];
		foreach (($used['results'] ?? []) as $referrer) {
			$outcome = $this->incomingOutcome(pair: $pair, referrer: $referrer);
			if ($outcome !== null) {
				$outcomes[] = $outcome;
			}
		}

		return $outcomes;
	}//end incoming()

	/**
	 * The outcome for one referring object; null for a row that is not another object.
	 *
	 * @param ObjectCopyLinks $pair     The source, the copy and the object service.
	 * @param mixed           $referrer The referring object as `used` returns it.
	 *
	 * @return array<string, mixed>|null
	 */
	private function incomingOutcome(ObjectCopyLinks $pair, mixed $referrer): ?array {
		if (is_array($referrer) === false) {
			return null;
		}

		$self = $this->selfOf(referrer: $referrer);
		$uuid = (string) ($self['id'] ?? ($referrer['id'] ?? ''));
		if ($uuid === '' || $uuid === (string) $pair->source->getUuid()) {
			return null;
		}

		return [
			'id' => $uuid,
			'title' => (string) ($self['name'] ?? $uuid),
			...$this->verdict(reason: $this->addBeside(pair: $pair, referrer: $referrer)),
		];
	}//end incomingOutcome()

	/**
	 * Add the copy to the referrer's array references to the source.
	 *
	 * @param ObjectCopyLinks      $pair     The source, the copy and the object service.
	 * @param array<string, mixed> $referrer The referring object as `used` returns it.
	 *
	 * @return string|null Why it was skipped; null when the copy was added.
	 */
	private function addBeside(ObjectCopyLinks $pair, array $referrer): ?string {
		$source = (string) $pair->source->getUuid();
		if ($this->arrayReferences(data: $referrer, uuid: $source) === []) {
			return 'Only a single-valued reference points at the source; a copy does not take it over.';
		}

		$entity = $this->readReferrer(pair: $pair, referrer: $referrer);
		if ($entity === null) {
			return 'You may not read this object.';
		}

		if ($this->mayUpdate(object: $entity) === false) {
			return 'You may not update this object.';
		}

		return $this->saveBeside(pair: $pair, entity: $entity);
	}//end addBeside()

	/**
	 * Save the referrer with the copy added beside the source in each array reference.
	 *
	 * @param ObjectCopyLinks $pair   The source, the copy and the object service.
	 * @param ObjectEntity    $entity The referring object, readable and updatable by the caller.
	 *
	 * @return string|null Why it was not saved; null when it was.
	 */
	private function saveBeside(ObjectCopyLinks $pair, ObjectEntity $entity): ?string {
		try {
			$this->saveReferrer(pair: $pair, entity: $entity);
		} catch (NotAuthorizedException) {
			return 'You may not update this object.';
		} catch (Throwable $e) {
			return $this->saveFailed(entity: $entity, e: $e);
		}

		return null;
	}//end saveBeside()

	/**
	 * Save the referrer under the caller's rights, with the copy added beside the source.
	 *
	 * @param ObjectCopyLinks $pair   The source, the copy and the object service.
	 * @param ObjectEntity    $entity The referring object.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not update it.
	 */
	private function saveReferrer(ObjectCopyLinks $pair, ObjectEntity $entity): void {
		$pair->objects->saveObject(
			object: $this->withCopy(data: $entity->getObject(), pair: $pair),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $entity->getRegister(), schema: $entity->getSchema()),
				uuid: (string) $entity->getUuid()
			),
			_rbac: true,
			_multitenancy: true
		);
	}//end saveReferrer()

	/**
	 * The data with the copy added to every list that holds the source and not yet the copy.
	 *
	 * @param array<string, mixed> $data The referrer's data.
	 * @param ObjectCopyLinks      $pair The source and the copy.
	 *
	 * @return array<string, mixed>
	 */
	private function withCopy(array $data, ObjectCopyLinks $pair): array {
		$copy = (string) $pair->copy->getUuid();
		foreach ($this->arrayReferences(data: $data, uuid: (string) $pair->source->getUuid()) as $property) {
			if (in_array($copy, $data[$property], true) === false) {
				$data[$property][] = $copy;
			}
		}

		return $data;
	}//end withCopy()

	/**
	 * Log a referrer that could not be saved, and say why.
	 *
	 * @param ObjectEntity $entity The referring object.
	 * @param Throwable    $e      What went wrong.
	 *
	 * @return string
	 */
	private function saveFailed(ObjectEntity $entity, Throwable $e): string {
		$this->logger->warning(
			message: '[CopyObject] A reference to the copy could not be added',
			context: ['file' => __FILE__, 'line' => __LINE__, 'object' => $entity->getUuid(), 'exception' => $e->getMessage()]
		);
		return 'The reference could not be added: '.$e->getMessage();
	}//end saveFailed()

	/**
	 * The referring object, read under the caller's rights; null when they may not read it.
	 *
	 * @param ObjectCopyLinks      $pair     The object service.
	 * @param array<string, mixed> $referrer The referring object as `used` returns it.
	 *
	 * @return ObjectEntity|null
	 */
	private function readReferrer(ObjectCopyLinks $pair, array $referrer): ?ObjectEntity {
		$self = $this->selfOf(referrer: $referrer);
		try {
			return $pair->objects->find(
				id: (string) ($self['id'] ?? $referrer['id']),
				options: new ObjectFindOptions(register: ($self['register'] ?? null), schema: ($self['schema'] ?? null)),
				_rbac: true,
				_multitenancy: true
			);
		} catch (Throwable) {
			return null;
		}
	}//end readReferrer()

	/**
	 * The `@self` metadata of a referring object, empty when it has none.
	 *
	 * @param array<string, mixed> $referrer The referring object as `used` returns it.
	 *
	 * @return array<string, mixed>
	 */
	private function selfOf(array $referrer): array {
		if (is_array($referrer['@self'] ?? null) === true) {
			return $referrer['@self'];
		}

		return [];
	}//end selfOf()

	/**
	 * The top-level properties whose value is a list holding the uuid.
	 *
	 * @param array<string, mixed> $data The object's data.
	 * @param string               $uuid The uuid looked for.
	 *
	 * @return array<int, string> The property names.
	 */
	private function arrayReferences(array $data, string $uuid): array {
		$properties = [];
		foreach ($data as $property => $value) {
			if ((string) $property === '@self' || is_array($value) === false || array_is_list($value) === false) {
				continue;
			}

			if (in_array($uuid, $value, true) === true) {
				$properties[] = (string) $property;
			}
		}

		return $properties;
	}//end arrayReferences()

	/**
	 * Whether the caller may update an object.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool
	 */
	private function mayUpdate(ObjectEntity $object): bool {
		try {
			$this->checkUpdate(object: $object);
		} catch (NotAuthorizedException) {
			return false;
		} catch (Throwable $e) {
			// Fail closed: a check that could not run is not a grant.
			$this->logger->warning(
				message: '[CopyObject] The update right on a referring object could not be checked',
				context: ['file' => __FILE__, 'line' => __LINE__, 'object' => $object->getUuid(), 'exception' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end mayUpdate()

	/**
	 * Check the caller's update right on an object.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not update it.
	 */
	private function checkUpdate(ObjectEntity $object): void {
		$register = $object->getRegister();
		if ($register !== null) {
			$register = (string) $register;
		}

		$this->permissions->checkPermission(
			schema: $this->schemas->find(id: (string) $object->getSchema(), _rbac: false, _multitenancy: false),
			action: 'update',
			options: new PermissionCheckOptions(objectOwner: $object->getOwner(), object: $object, register: $register)
		);
	}//end checkUpdate()

	/**
	 * Why a relation row is not copied, or null when it is.
	 *
	 * @param ObjectRelation            $row     The row.
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return string|null
	 */
	private function rowRefusal(ObjectRelation $row, ObjectOperationsInterface $objects): ?string {
		$origin = $row->getOrigin();
		if ($origin === ObjectRelation::ORIGIN_SPLIT || $origin === ObjectRelation::ORIGIN_DERIVE) {
			return 'It records where the source came from, which is not true of the copy.';
		}

		if ($origin === ObjectRelation::ORIGIN_PROSE) {
			return 'It belongs to a text on the source.';
		}

		if ($row->getKind() !== ObjectRelation::KIND_OBJECT || $this->mayReadTarget(row: $row, objects: $objects) === true) {
			return null;
		}

		return 'You may not read the linked object.';
	}//end rowRefusal()

	/**
	 * Whether the caller may read the object a row links to.
	 *
	 * @param ObjectRelation            $row     The row.
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return bool
	 */
	private function mayReadTarget(ObjectRelation $row, ObjectOperationsInterface $objects): bool {
		try {
			return $objects->find(id: (string) $row->getTargetUuid(), _rbac: true, _multitenancy: true) !== null;
		} catch (Throwable) {
			return false;
		}
	}//end mayReadTarget()

	/**
	 * The copy's relation row for a row of the source.
	 *
	 * @param ObjectRelation $row  The source's row.
	 * @param ObjectEntity   $copy The new object.
	 *
	 * @return array<string, mixed>
	 */
	private function rowFor(ObjectRelation $row, ObjectEntity $copy): array {
		$fields = [
			'sourceUuid' => (string) $copy->getUuid(),
			'sourceRegister' => $this->intOrNull(value: $copy->getRegister()),
			'sourceSchema' => $this->intOrNull(value: $copy->getSchema()),
		];
		foreach (self::ROW_FIELDS as $field) {
			$fields[$field] = $row->{'get'.ucfirst($field)}();
		}

		return $fields;
	}//end rowFor()

	/**
	 * A numeric id as an int; null otherwise.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null
	 */
	private function intOrNull(mixed $value): ?int {
		if (is_numeric($value) === true) {
			return (int) $value;
		}

		return null;
	}//end intOrNull()

	/**
	 * The outcome and reason of one link, which follow its id and title.
	 *
	 * @param string|null $reason Why it was skipped; null when copied.
	 *
	 * @return array{outcome: string, reason: string|null}
	 */
	private function verdict(?string $reason): array {
		$outcome = self::SKIPPED;
		if ($reason === null) {
			$outcome = self::COPIED;
		}

		return ['outcome' => $outcome, 'reason' => $reason];
	}//end verdict()
}//end class
