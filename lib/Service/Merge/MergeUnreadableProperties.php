<?php

/**
 * OpenRegister MergeUnreadableProperties
 *
 * Lists the properties of a merge pair the caller may not read: both objects
 * are read unrendered and every named property is checked against
 * field-level security. An object that cannot be read unrendered is logged
 * and contributes nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\SchemaProperty;
use OCA\OpenRegister\Service\WriteCause;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The properties of a merge pair the caller may not read.
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */
final class MergeUnreadableProperties {

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface    $objectService Object read path (RBAC + tenant scoped).
	 * @param PropertyRbacHandlerInterface $propertyRbac  Field-level security.
	 * @param LoggerInterface              $logger        PSR logger.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly PropertyRbacHandlerInterface $propertyRbac,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The properties either object of the pair carries that the caller may not read, sorted and unique.
	 *
	 * @param MergePair $pair   The pair.
	 * @param Schema    $schema The schema both are read under.
	 *
	 * @return array<int, string> Property names, never values.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function unreadableInPair(MergePair $pair, Schema $schema): array {
		$unreadable = array_merge(
			$this->unreadablePropertiesOf(object: $pair->fromObject, schema: $schema),
			$this->unreadablePropertiesOf(object: $pair->intoObject, schema: $schema)
		);

		$unreadable = array_values(array_unique($unreadable));
		sort($unreadable, SORT_STRING);

		return $unreadable;
	}//end unreadableInPair()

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
	private function unreadablePropertiesOf(ObjectEntity $object, Schema $schema): array {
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
