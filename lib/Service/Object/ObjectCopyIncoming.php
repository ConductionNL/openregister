<?php

/**
 * OpenRegister Object Copy Incoming
 *
 * The incoming links of a copy: the copy is added beside the source in every
 * array-valued reference to the source, each referring object read and updated
 * under the caller's own rights.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Adds a copy beside its source in the references that point at the source.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */
final class ObjectCopyIncoming {

	/**
	 * Constructor.
	 *
	 * @param PermissionHandlerInterface $permissions The caller's rights on a referring object.
	 * @param SchemaMapperInterface      $schemas     The schema of a referring object.
	 * @param LoggerInterface            $logger      Logger.
	 */
	public function __construct(
		private readonly PermissionHandlerInterface $permissions,
		private readonly SchemaMapperInterface $schemas,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	public function all(ObjectCopyLinks $pair): array {
		$sourceUuid = (string) $pair->source->getUuid();
		$used       = $pair->objects->getObjectUsedBy(objectId: $sourceUuid, query: ['_limit' => CopyObject::MAX_REFERRERS], _rbac: true, _multitenancy: true);

		$outcomes = [];
		foreach (($used['results'] ?? []) as $referrer) {
			$outcome = $this->incomingOutcome(pair: $pair, referrer: $referrer);
			if ($outcome !== null) {
				$outcomes[] = $outcome;
			}
		}

		return $outcomes;
	}//end all()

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
	 * The outcome and reason of one link, which follow its id and title.
	 *
	 * @param string|null $reason Why it was skipped; null when copied.
	 *
	 * @return array{outcome: string, reason: string|null}
	 */
	private function verdict(?string $reason): array {
		$outcome = CopyObject::SKIPPED;
		if ($reason === null) {
			$outcome = CopyObject::COPIED;
		}

		return ['outcome' => $outcome, 'reason' => $reason];
	}//end verdict()
}//end class
