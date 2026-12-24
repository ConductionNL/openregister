<?php

/**
 * Creates the object a link step names and writes its uuid into a relation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;

/**
 * The object writes of the link-object step.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate::render() is the stateless renderer every node uses.
 */
class LinkObjectWriter {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object write path.
	 * @param LookupReadInterface       $lookups Labels the source read as a lookup.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly LookupReadInterface $lookups,
	) {
	}//end __construct()

	/**
	 * Create the configured object from the item's record.
	 *
	 * @param array<string, mixed> $json   The item's record.
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return array{uuid: string, object: array<string, mixed>} The created object's uuid and data.
	 */
	public function create(array $json, array $config): array {
		$created = $this->objects->saveObject(
			object: (array)FlowValueTemplate::render(value: ($config['data'] ?? []), json: $json),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: (string)$config['register'], schema: (string)$config['schema'])
			)
		);

		return ['uuid' => (string)$created->getUuid(), 'object' => $created->jsonSerialize()];
	}//end create()

	/**
	 * Write a uuid into a relation property of an object.
	 *
	 * @param string       $sourceUuid The object to link from.
	 * @param RelationLink $link       The property and the related object's uuid.
	 *
	 * @return bool False when the object to link from no longer exists.
	 */
	public function linkInto(string $sourceUuid, RelationLink $link): bool {
		// A lookup to write back to, not a person opening the object.
		$source = $this->lookups->asLookup(fn () => $this->objects->find(id: $sourceUuid));
		if ($source === null) {
			return false;
		}

		$this->objects->saveObject(
			object: $this->withRelation(data: $source->getObject(), link: $link),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $source->getRegister(), schema: $source->getSchema()),
				uuid: (string)$source->getUuid()
			)
		);

		return true;
	}//end linkInto()

	/**
	 * The object's data with the uuid written into the relation: appended
	 * (once) to a list relation, otherwise set.
	 *
	 * @param array<string, mixed> $data The object's data.
	 * @param RelationLink         $link The property and the related object's uuid.
	 *
	 * @return array<string, mixed> The data to save.
	 */
	private function withRelation(array $data, RelationLink $link): array {
		$current = ($data[$link->relation] ?? null);
		$data[$link->relation] = $link->uuid;
		if (is_array($current) === true) {
			$data[$link->relation] = array_values(array_unique(array_merge($current, [$link->uuid])));
		}

		return $data;
	}//end withRelation()
}//end class
