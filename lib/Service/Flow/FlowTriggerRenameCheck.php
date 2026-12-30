<?php

/**
 * FlowTriggerRenameCheck: a schema rename warns about published triggers that watch the old name.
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

use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaRenameWarningsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Warns when a schema rename leaves a published object trigger watching the old property name.
 *
 * The publish check ({@see FlowTriggerFieldsCheck}) only sees the schema as it
 * is at publish time. A later rename turns a watched field into a name the
 * schema no longer has, and the trigger then never starts. The rename is not
 * refused for that: the warning names each flow and step so the maker can
 * update the trigger.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
 */
class FlowTriggerRenameCheck implements SchemaRenameWarningsInterface {

	/**
	 * Flows read per page.
	 */
	private const PAGE = 100;

	/**
	 * Most pages read; beyond this the rest of the flows are not checked.
	 */
	private const MAX_PAGES = 50;

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface         $flows     The flows.
	 * @param FlowPublishedGraphInterface $published Reads a flow's published graph.
	 * @param LoggerInterface             $logger    Logs each warning.
	 */
	public function __construct(
		private readonly FlowMapperInterface $flows,
		private readonly FlowPublishedGraphInterface $published,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The published triggers on this schema that watch a property the change set renames.
	 *
	 * @param Schema          $schema    The schema after the update.
	 * @param SchemaChangeSet $changeSet The classified update, with its declared renames.
	 *
	 * @return list<array{flow: string, step: string, field: string, renamedTo: string, message: string}>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-an-update-trigger-can-watch-named-fields
	 */
	#[\Override]
	public function warningsFor(Schema $schema, SchemaChangeSet $changeSet): array {
		$renames = self::renamesOf(changeSet: $changeSet);
		if ($renames === []) {
			return [];
		}

		$warnings = [];
		foreach ($this->flowUuids() as $flowUuid) {
			array_push($warnings, ...$this->warningsForFlow(flowUuid: $flowUuid, rename: ['schema' => $schema, 'renames' => $renames]));
		}

		$this->logWarnings(warnings: $warnings, schema: $schema);

		return $warnings;
	}//end warningsFor()

	/**
	 * Log each warning with its flow, step and schema.
	 *
	 * @param list<array{flow: string, step: string, field: string, renamedTo: string, message: string}> $warnings The warnings.
	 * @param Schema                                                                                     $schema   The renamed schema.
	 *
	 * @return void
	 */
	private function logWarnings(array $warnings, Schema $schema): void {
		foreach ($warnings as $warning) {
			$this->logger->warning(
				message: '[FlowTriggerRenameCheck] ' . $warning['message'],
				context: ['flow' => $warning['flow'], 'step' => $warning['step'], 'schema_id' => $schema->getId()]
			);
		}
	}//end logWarnings()

	/**
	 * The declared renames in a change set, old name to new name.
	 *
	 * @param SchemaChangeSet $changeSet The change set.
	 *
	 * @return array<string, string>
	 */
	private static function renamesOf(SchemaChangeSet $changeSet): array {
		$renames = [];
		foreach ($changeSet->getChanges() as $change) {
			if (self::isRename(change: $change) === true) {
				$renames[$change['old']] = $change['new'];
			}
		}

		return $renames;
	}//end renamesOf()

	/**
	 * Whether a schema change is a rename with both a string old and a string new name.
	 *
	 * @param mixed $change One change of the set.
	 *
	 * @return bool
	 */
	private static function isRename(mixed $change): bool {
		return is_array($change) === true
			&& ($change['kind'] ?? null) === 'renamed'
			&& is_string($change['old'] ?? null) === true
			&& is_string($change['new'] ?? null) === true;
	}//end isRename()

	/**
	 * The uuid of every flow, page by page; an unreadable page ends the list.
	 *
	 * @return list<string>
	 */
	private function flowUuids(): array {
		$uuids = [];
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$flows = $this->flowPage(page: $page);
			if ($flows === null) {
				break;
			}

			array_push($uuids, ...array_map(static fn ($flow): string => (string)$flow->getUuid(), $flows));

			if (count($flows) < self::PAGE) {
				break;
			}
		}

		return $uuids;
	}//end flowUuids()

	/**
	 * One page of flows; null, logged, when it cannot be read.
	 *
	 * @param int $page The zero-based page number.
	 *
	 * @return array<int, mixed>|null The flows on the page.
	 */
	private function flowPage(int $page): ?array {
		try {
			return $this->flows->findAllFlows(new FlowSelection(), new ListQuery(limit: self::PAGE, offset: $page * self::PAGE));
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowTriggerRenameCheck] Could not list the flows; the rename was not checked against them',
				context: ['error' => $e->getMessage()]
			);
			return null;
		}
	}//end flowPage()

	/**
	 * The warnings for one flow's published graph.
	 *
	 * @param string                                                  $flowUuid The flow.
	 * @param array{schema: Schema, renames: array<string, string>} $rename   The renamed schema, and
	 *        its renames from old name to new name.
	 *
	 * @return list<array{flow: string, step: string, field: string, renamedTo: string, message: string}>
	 */
	private function warningsForFlow(string $flowUuid, array $rename): array {
		['schema' => $schema, 'renames' => $renames] = $rename;
		$warnings = [];
		foreach ($this->publishedNodes(flowUuid: $flowUuid) as $node) {
			foreach (self::watchedFields(node: $node, schema: $schema) as $field) {
				if (isset($renames[$field]) === true) {
					$step       = (string)($node['id'] ?? '');
					$warnings[] = self::warning(row: ['flow' => $flowUuid, 'step' => $step, 'field' => $field, 'renamedTo' => $renames[$field]]);
				}
			}
		}

		return $warnings;
	}//end warningsForFlow()

	/**
	 * The nodes of a flow's published graph; none when it cannot be read.
	 *
	 * @param string $flowUuid The flow.
	 *
	 * @return array<int|string, mixed>
	 */
	private function publishedNodes(string $flowUuid): array {
		try {
			$graph = $this->published->graphOf(flowId: $flowUuid);
		} catch (Throwable $e) {
			return [];
		}

		return (array)($graph['nodes'] ?? []);
	}//end publishedNodes()

	/**
	 * The fields an update trigger on this schema watches; none for any other node.
	 *
	 * @param mixed  $node   A node of the published graph.
	 * @param Schema $schema The renamed schema.
	 *
	 * @return list<string>
	 */
	private static function watchedFields(mixed $node, Schema $schema): array {
		if (is_array($node) === false || (string)($node['type'] ?? '') !== FlowTriggerDerivation::OBJECT_TRIGGER) {
			return [];
		}

		$config = (array)($node['config'] ?? []);
		if (is_array($config['changedFields'] ?? null) === false
			|| self::isSchema(schema: $schema, reference: (string)($config['schema'] ?? '')) === false
		) {
			return [];
		}

		return array_values(array_map('strval', $config['changedFields']));
	}//end watchedFields()

	/**
	 * A warning row with its message.
	 *
	 * @param array{flow: string, step: string, field: string, renamedTo: string} $row The flow, step, watched field and its new name.
	 *
	 * @return array{flow: string, step: string, field: string, renamedTo: string, message: string}
	 */
	private static function warning(array $row): array {
		return $row + [
			'message' => sprintf(
				'Flow "%s" step "%s" watches "%s", which this change renames to "%s"; the trigger will not start until it watches the new name.',
				$row['flow'],
				$row['step'],
				$row['field'],
				$row['renamedTo']
			),
		];
	}//end warning()

	/**
	 * Whether a trigger's schema reference names this schema (slug, id or uuid).
	 *
	 * @param Schema $schema    The schema.
	 * @param string $reference The trigger's schema reference.
	 *
	 * @return bool
	 */
	private static function isSchema(Schema $schema, string $reference): bool {
		if ($reference === '') {
			return false;
		}

		return strtolower((string)$schema->getSlug()) === strtolower($reference)
			|| (string)$schema->getId() === $reference
			|| (string)$schema->getUuid() === $reference;
	}//end isSchema()
}//end class
