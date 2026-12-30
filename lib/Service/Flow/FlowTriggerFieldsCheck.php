<?php

/**
 * FlowTriggerFieldsCheck: a published object trigger watches only properties its schema has.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Throwable;

/**
 * Refuses a publish whose `changedFields` names a property the trigger's schema does not have.
 *
 * Such a trigger never starts and says nothing about it. The node's own
 * `validateConfig()` cannot catch it, because it does not know the schema;
 * the publish is where the schema is known. The schema is resolved inside the
 * trigger's own register, so a same-slug schema of another app is never read.
 * A register or schema that does not resolve leaves the check to the run: the
 * trigger index would not match it either.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
 */
class FlowTriggerFieldsCheck {

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers The registers.
	 * @param SchemaMapperInterface   $schemas   The schemas.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * Refuse the publish when a watched field is not a property of its schema.
	 *
	 * @param string               $flowId The flow.
	 * @param array<string, mixed> $graph  The graph being published.
	 *
	 * @return void
	 *
	 * @throws FlowLifecycleRefused When a trigger watches an unknown property.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
	 */
	public function refuseUnknownChangedFields(string $flowId, array $graph): void {
		foreach ((array)($graph['nodes'] ?? []) as $node) {
			$unknown = $this->unknownFieldsOf(node: $node);
			if ($unknown !== []) {
				throw new FlowLifecycleRefused(
					reason: FlowLifecycleRefused::REASON_UNKNOWN_CHANGED_FIELD,
					flowId: $flowId,
					state: null,
					detail: self::refusalDetail(node: $node, unknown: $unknown)
				);
			}
		}
	}//end refuseUnknownChangedFields()

	/**
	 * The fields a watching trigger node names that its schema does not have; none for any other node.
	 *
	 * A node that does not watch fields, or whose register or schema does not
	 * resolve, has none: the run is left to deal with it.
	 *
	 * @param mixed $node A graph node.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
	 */
	private function unknownFieldsOf(mixed $node): array {
		$config = $this->watchingConfig(node: $node);
		if ($config === null) {
			return [];
		}

		$schema = $this->schemaOf(register: (string)$config['register'], slug: (string)$config['schema']);
		if ($schema === null) {
			return [];
		}

		$properties = array_map('strval', array_keys($schema->getProperties()));
		return array_values(array_diff(array_map('strval', (array)$config['changedFields']), $properties));
	}//end unknownFieldsOf()

	/**
	 * The refusal's detail: the step, the fields it watches that do not exist, and its schema.
	 *
	 * @param mixed        $node    The refused trigger node.
	 * @param list<string> $unknown The fields its schema does not have.
	 *
	 * @return string
	 */
	private static function refusalDetail(mixed $node, array $unknown): string {
		$node = (array)$node;

		return sprintf(
			'Step "%s" watches %s, which schema "%s" does not have.',
			(string)($node['id'] ?? ''),
			implode(', ', array_map(static fn (string $field): string => '"' . $field . '"', $unknown)),
			(string)(((array)($node['config'] ?? []))['schema'] ?? '')
		);
	}//end refusalDetail()

	/**
	 * The config of an object trigger that watches fields, or null.
	 *
	 * @param mixed $node A graph node.
	 *
	 * @return array<string, mixed>|null
	 */
	private function watchingConfig(mixed $node): ?array {
		if (is_array($node) === false || (string)($node['type'] ?? '') !== FlowTriggerDerivation::OBJECT_TRIGGER) {
			return null;
		}

		$config = (array)($node['config'] ?? []);
		if (self::watchesFields(config: $config) === false) {
			return null;
		}

		return $config + ['register' => '', 'schema' => ''];
	}//end watchingConfig()

	/**
	 * Whether a trigger config names at least one changed field to watch.
	 *
	 * @param array<string, mixed> $config The trigger config.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
	 */
	private static function watchesFields(array $config): bool {
		return is_array($config['changedFields'] ?? null) === true && $config['changedFields'] !== [];
	}//end watchesFields()

	/**
	 * The schema with this slug among the register's schemas, or null.
	 *
	 * @param string $register The register identifier.
	 * @param string $slug     The schema slug.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(string $register, string $slug): ?Schema {
		foreach ($this->schemaIdsOf(register: $register) as $schemaId) {
			$schema = $this->findSchema(schemaId: $schemaId);
			if ($schema !== null && self::answersTo(schema: $schema, reference: $slug) === true) {
				return $schema;
			}
		}

		return null;
	}//end schemaOf()

	/**
	 * The schema ids of a register, or none when it cannot be read.
	 *
	 * @param string $register The register identifier.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
	 */
	private function schemaIdsOf(string $register): array {
		try {
			return $this->registers->find(id: $register, _rbac: false, _multitenancy: false)->getSchemas();
		} catch (Throwable $e) {
			return [];
		}
	}//end schemaIdsOf()

	/**
	 * The schema with this id, or null when it cannot be read.
	 *
	 * @param mixed $schemaId The schema id.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
	 */
	private function findSchema(mixed $schemaId): ?Schema {
		try {
			return $this->schemas->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end findSchema()

	/**
	 * Whether a schema answers to a reference: its slug (any case), its id or its uuid.
	 *
	 * @param Schema $schema    The schema.
	 * @param string $reference The reference as written in the trigger.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
	 */
	private static function answersTo(Schema $schema, string $reference): bool {
		return strtolower((string)$schema->getSlug()) === strtolower($reference)
			|| (string)$schema->getId() === $reference
			|| (string)$schema->getUuid() === $reference;
	}//end answersTo()
}//end class
