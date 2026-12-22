<?php

/**
 * OpenRegister MergeReadabilityGuard
 *
 * Refuses a merge whose objects carry properties the caller may not read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\SchemaProperty;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\WriteCause;
use Throwable;
use Psr\Log\LoggerInterface;

/**
 * Finds the properties of a stored object the caller may not read.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeUnreadableProperties {

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface $objectService Collaborator.
	 * @param PropertyRbacHandler $propertyRbac Collaborator.
	 * @param LoggerInterface $logger Collaborator.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly PropertyRbacHandler $propertyRbac,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The properties one object carries that the caller may not read.
	 *
	 * @param ObjectEntity $object The object to inspect.
	 * @param Schema $schema The schema it is read under.
	 *
	 * @return array<int, string> Property names, never values.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-is-refused-when-the-merger-cannot-read-everything-being-merged-req-dmd-002
	 */
	public function unreadablePropertiesOf(ObjectEntity $object, Schema $schema): array {
		$raw = $this->loadUnrendered(uuid: (string)$object->getUuid());
		if ($raw === null) {
			return [];
		}

		return $this->unreadablePropertiesOfRaw(raw: $raw, schema: $schema);
	}//end unreadablePropertiesOf()

	/**
	 * The properties an unrendered object carries that the caller may not read.
	 *
	 * @param ObjectEntity $raw    The object as stored, unrendered.
	 * @param Schema       $schema The schema it is read under.
	 *
	 * @return array<int, string> Property names, never values.
	 */
	private function unreadablePropertiesOfRaw(ObjectEntity $raw, Schema $schema): array {
		$data   = $raw->getObject();
		$record = $raw->getMatchEnvelope();

		$unreadable = [];
		foreach (self::namedProperties(data: $data) as $property) {
			if ($this->propertyRbac->canReadProperty(
				property: new SchemaProperty(schema: $schema, name: $property),
				request: new PropertyAccessRequest(object: $record)
			) === false) {
				$unreadable[] = $property;
			}
		}

		return $unreadable;
	}//end unreadablePropertiesOfRaw()

	/**
	 * The non-empty string keys of a payload, in order.
	 *
	 * @param array<mixed> $data The payload.
	 *
	 * @return array<int, string> Its property names.
	 */
	private static function namedProperties(array $data): array {
		$names = [];
		foreach (array_keys($data) as $property) {
			if (is_string($property) === true && $property !== '') {
				$names[] = $property;
			}
		}

		return $names;
	}//end namedProperties()

	/**
	 * Load an object WITHOUT the rendering pass, so field-level security has
	 * not yet stripped anything from it.
	 *
	 * Row-level RBAC and tenancy still apply: this widens what is visible
	 * about an object the caller may already open, never which objects they
	 * may open.
	 *
	 * @param string $uuid Object uuid.
	 *
	 * @return ObjectEntity|null The object, or null when it cannot be read.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-is-refused-when-the-merger-cannot-read-everything-being-merged-req-dmd-002
	 *
	 */
	private function loadUnrendered(string $uuid): ?ObjectEntity {
		try {
			return (new WriteCause())->asLookup(fn () => $this->objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(render: false),
				_rbac: true,
				_multitenancy: true
			));
		} catch (Throwable $e) {
			$this->logger->warning('[MergeService] unrendered read failed: ' . $e->getMessage());
			return null;
		}
	}//end loadUnrendered()
}//end class
