<?php

/**
 * InstanceSetUnlistedObjects: saves the objects of a loaded register that the configuration import leaves alone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * Saves exported objects without a slug by their uuid, through the normal save.
 *
 * Split from InstanceSetLoader. The normal save also re-encrypts
 * field-encrypted properties with this instance's key. A failed save is
 * reported per uuid, not thrown.
 *
 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
 */
final class InstanceSetUnlistedObjects {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface|null $objects   Saves the objects; none saves nothing.
	 * @param RegisterMapperInterface|null   $registers Finds a loaded register the import result does not list.
	 */
	public function __construct(
		private readonly ?ObjectOperationsInterface $objects=null,
		private readonly ?RegisterMapperInterface $registers=null,
	) {
	}//end __construct()

	/**
	 * Save the unlisted objects into one register.
	 *
	 * @param list<array{0: string, 1: array<string, mixed>, 2: int}> $objects    Each object's uuid, the object and its schema id.
	 * @param int                                                     $registerId The register the import wrote.
	 *
	 * @return array<string, true|string> Per uuid, true when saved or the error; none without an object service.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
	 */
	public function saved(array $objects, int $registerId): array {
		if ($this->objects === null) {
			return [];
		}

		$saved = [];
		foreach ($objects as [$uuid, $object, $schemaId]) {
			$target       = new ObjectFindTarget(register: $registerId, schema: $schemaId);
			$saved[$uuid] = $this->saveOne(object: $object, options: new ObjectSaveOptions(target: $target, uuid: $uuid));
		}

		return $saved;
	}//end saved()

	/**
	 * Save one exported object through the normal save, without its export metadata.
	 *
	 * @param array<string, mixed> $object  The exported object.
	 * @param ObjectSaveOptions    $options Its register, schema and uuid.
	 *
	 * @return true|string True when saved, else the error.
	 */
	private function saveOne(array $object, ObjectSaveOptions $options): true|string {
		$payload = $object;
		unset($payload['@self'], $payload['id']);
		try {
			$this->objects?->saveObject(object: $payload, options: $options, _rbac: false, _multitenancy: false);
			return true;
		} catch (Throwable $error) {
			return $error->getMessage();
		}
	}//end saveOne()

	/**
	 * The id of a register by slug, read without RBAC or tenancy; null when there is none.
	 *
	 * An import that restores a register it already knew may not list it in its result.
	 *
	 * @param string $slug The register's slug.
	 *
	 * @return int|null The id.
	 *
	 * @spec openspec/changes/archive/2026-12-05-exchange-encrypted-instance-export/tasks.md
	 */
	public function registerIdOf(string $slug): ?int {
		if ($this->registers === null) {
			return null;
		}

		try {
			return (int)$this->registers->find(id: $slug, _rbac: false, _multitenancy: false)->getId();
		} catch (Throwable $error) {
			return null;
		}
	}//end registerIdOf()
}//end class
