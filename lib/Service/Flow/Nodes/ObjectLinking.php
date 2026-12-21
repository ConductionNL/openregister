<?php

/**
 * ObjectLinking — create and link, or hand over, per item.
 *
 * The work of the link step once its config is valid.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use RuntimeException;

/**
 * Creates a related object, or runs a declared handoff, for every item.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
 */
final class ObjectLinking {

	/**
	 * Constructor.
	 *
	 * @param LinkSubjects $subjects Which object an item is.
	 * @param LinkPorts    $ports    The object write path and the handoff engine.
	 */
	public function __construct(
		private readonly LinkSubjects $subjects,
		private readonly LinkPorts $ports,
	) {
	}//end __construct()

	/**
	 * Create and link, or hand over, for every item in order.
	 *
	 * @param array $items  The input items.
	 * @param array $config The validated step configuration.
	 *
	 * @return array The items, each carrying what was linked under `linked`.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-two-built-in-nodes-cover-transitions-and-linked-objects
	 */
	public function linkEach(array $items, array $config): array {
		$out = [];
		foreach ($items as $index => $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);

			$handoff = trim((string)($config['handoff'] ?? ''));
			$json['linked'] = match ($handoff) {
				'' => $this->createAndLink(json: $json, config: $config),
				default => $this->handOver(json: $json, handoff: $handoff),
			};

			$out[] = FlowItems::item(json: $json, options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: $index));
		}

		return $out;
	}//end linkEach()

	/**
	 * Run a declared handoff on the item's object.
	 *
	 * @param array<string, mixed> $json    The item's record.
	 * @param string               $handoff The declared handoff key.
	 *
	 * @return array<string, mixed> The handoff's answer.
	 *
	 * @throws RuntimeException `not-available` when the implementer is absent.
	 */
	private function handOver(array $json, string $handoff): array {
		$subject = $this->subjects->subjectOf(json: $json);

		try {
			return $this->ports->handoffs->execute(
				register: $subject['register'],
				schema: $subject['schema'],
				id: $subject['uuid'],
				handoffId: $handoff
			);
		} catch (HandoffException $e) {
			throw self::stepFailure(refusal: $e);
		}
	}//end handOver()

	/**
	 * The step failure for a handoff refusal: `not-available` when the implementer is absent,
	 * otherwise the refusal's own message.
	 *
	 * @param HandoffException $refusal The handoff engine's refusal.
	 *
	 * @return RuntimeException
	 */
	private static function stepFailure(HandoffException $refusal): RuntimeException {
		$message = $refusal->getMessage();
		if ($refusal->getErrorCode() === HandoffException::PROVIDER_UNAVAILABLE) {
			$message = LinkObjectNode::NOT_AVAILABLE . ': ' . $message;
		}

		return new RuntimeException($message, 0, $refusal);
	}//end stepFailure()

	/**
	 * Create the configured object and write its uuid into the relation.
	 *
	 * @param array<string, mixed> $json   The item's record.
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return array<string, mixed> The created object.
	 */
	private function createAndLink(array $json, array $config): array {
		$created = $this->ports->objects->saveObject(
			object: (array)FlowValueTemplate::render(value: ($config['data'] ?? []), json: $json),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: (string)$config['register'], schema: (string)$config['schema'])
			)
		);

		$relation = trim((string)($config['relation'] ?? ''));
		if ($relation !== '') {
			$this->writeRelation(json: $json, link: new RelationLink(relation: $relation, uuid: (string)$created->getUuid()));
		}

		return $created->jsonSerialize();
	}//end createAndLink()

	/**
	 * Write a uuid into a relation property of the item's object.
	 *
	 * @param array<string, mixed> $json The item's record.
	 * @param RelationLink         $link The property and the related object's uuid.
	 *
	 * @return void
	 */
	private function writeRelation(array $json, RelationLink $link): void {
		$source = $this->subjects->sourceOf(json: $json, objects: $this->ports->objects);

		$this->ports->objects->saveObject(
			object: $this->withRelation(data: $source->getObject(), link: $link),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $source->getRegister(), schema: $source->getSchema()),
				uuid: (string)$source->getUuid()
			)
		);
	}//end writeRelation()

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
