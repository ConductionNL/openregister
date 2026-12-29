<?php

/**
 * The five object verbs of a schema-derived MCP tool (ADR-063 chain 2/3).
 *
 * Search, get, create, update and delete one schema's objects through
 * `ObjectService` in the caller's ambient Nextcloud session, so RBAC and
 * IDOR checks are those of the REST path (REQ-DERIVED-005). The audit record
 * around each call is written by `DerivedToolInvocation`; this class only
 * runs the verb.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction BV
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\BuiltIn;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\WriteCause;

/**
 * DerivedToolVerbs
 *
 * Runs one verb of a schema-derived tool against `ObjectService`.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @spec openspec/specs/ai-mcp/spec.md
 *   (Requirement: REQ-DERIVED-004 — Search verb: filters, pagination, projection, truncation)
 */
class DerivedToolVerbs {

	/**
	 * Reads and checks the arguments of a call; it holds no state, so the verbs build their own.
	 *
	 * @var DerivedToolArguments
	 */
	private readonly DerivedToolArguments $arguments;

	/**
	 * Shapes what a call returns; it holds no state, so the verbs build their own.
	 *
	 * @var DerivedToolResults
	 */
	private readonly DerivedToolResults $results;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService RBAC-enforcing object read/write facade.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
		$this->arguments = new DerivedToolArguments();
		$this->results   = new DerivedToolResults();
	}//end __construct()

	/**
	 * Run one verb of a schema-derived tool.
	 *
	 * @param DerivedToolCall $call The verb, the target schema, its register and the tool arguments.
	 *
	 * @return array<string, mixed> The verb's result.
	 *
	 * @throws InvalidArgumentException On an unknown verb.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-005 — Writes go through ObjectService with RBAC intact)
	 */
	public function run(DerivedToolCall $call): array {
		return match ($call->verb) {
			'search' => $this->search(call: $call),
			'get' => $this->get(call: $call),
			'create' => $this->create(call: $call),
			'update' => $this->update(call: $call),
			'delete' => $this->delete(call: $call),
			default => throw new InvalidArgumentException('Unknown verb: ' . $call->verb),
		};
	}//end run()

	/**
	 * Search verb: declared-filter-only, bounded/clamped pagination,
	 * optional field projection, string truncation, has-more/total metadata.
	 *
	 * @param DerivedToolCall $call The target schema, its register and the tool arguments.
	 *
	 * @return array<string, mixed> `{results, page, pageSize, total, hasMore}`.
	 *
	 * @throws InvalidArgumentException If `filters` names an undeclared property.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-004 — Search verb: filters, pagination, projection, truncation)
	 */
	private function search(DerivedToolCall $call): array {
		$filters = $this->arguments->filters(declared: $this->declaredFilterNames(schema: $call->schema), arguments: $call->arguments);
		$window = $this->arguments->page(arguments: $call->arguments);
		$config = ($this->arguments->windowConfig(window: $window, filters: $filters) + $this->arguments->fieldsProjection(arguments: $call->arguments));

		$this->anchorObjectService(schema: $call->schema, register: $call->register);

		$results = $this->results->truncated(objects: $this->objectService->findAll(config: $config));
		$total = $this->objectService->count(config: ['filters' => $filters]);

		return [
			'results' => $results,
			'page' => $window->page,
			'pageSize' => $window->pageSize,
			'total' => $total,
			'hasMore' => (($window->offset() + count($results)) < $total),
		];
	}//end search()

	/**
	 * The filter names the schema's search verb declares; none when the block is absent or malformed.
	 *
	 * @param Schema $schema The target schema.
	 *
	 * @return array<mixed> The declared filter names.
	 */
	private function declaredFilterNames(Schema $schema): array {
		$annotation = (($schema->getConfiguration() ?? [])['x-openregister-mcp'] ?? []);
		if (is_array($annotation) === false) {
			return [];
		}

		$declaredFilters = ($annotation['tools']['search']['filters'] ?? []);
		if (is_array($declaredFilters) === false) {
			return [];
		}

		return $declaredFilters;
	}//end declaredFilterNames()

	/**
	 * Get verb: fetch a single object by id/uuid via `ObjectService`.
	 *
	 * @param DerivedToolCall $call The target schema, its register and the tool arguments; arguments: must contain `id`.
	 *
	 * @return array<string, mixed> Serialized object.
	 *
	 * @throws InvalidArgumentException If `id` is missing.
	 * @spec openspec/specs/object-interactions/spec.md#requirement-only-a-person-opening-an-object-counts-as-recently-opened
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function get(DerivedToolCall $call): array {
		$schema = $call->schema;
		$register = $call->register;
		$arguments = $call->arguments;

		$this->arguments->requireParam(arguments: $arguments, param: 'id');

		$object = (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $arguments['id'],
			options: new ObjectFindOptions(register: $register, schema: $schema, extend: DerivedToolArguments::READ_EXTEND)
		));

		return $object->jsonSerialize();
	}//end get()

	/**
	 * Create verb: write a new object through `ObjectService` (RBAC intact).
	 *
	 * @param DerivedToolCall $call The target schema, its register and the tool arguments; arguments: the object payload (schema-shaped).
	 *
	 * @return array<string, mixed> Serialized created object.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-005 — Write is authorized exactly as the REST path)
	 */
	private function create(DerivedToolCall $call): array {
		$schema = $call->schema;
		$register = $call->register;
		$arguments = $call->arguments;

		$object = $this->objectService->saveObject(
			object: $arguments,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);

		return $object->jsonSerialize();
	}//end create()

	/**
	 * Update verb: merge the given properties into an existing object through `ObjectService` (RBAC intact).
	 *
	 * The tool's inputSchema requires only `id`, so a call names just the
	 * properties it changes. They are merged over the stored object, as the
	 * REST PATCH route does; writing the arguments alone would replace the
	 * object and fail on every required property the call left out.
	 *
	 * @param DerivedToolCall $call The target schema, its register and the tool arguments; arguments: must contain `id`;
	 *                              the rest is the properties to change.
	 *
	 * @return array<string, mixed> Serialized updated object.
	 *
	 * @throws InvalidArgumentException If `id` is missing.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md#requirement-req-derived-005-writes-go-through-objectservice-with-rbac-intact
	 */
	private function update(DerivedToolCall $call): array {
		$this->arguments->requireParam(arguments: $call->arguments, param: 'id');

		$id = $call->arguments['id'];
		$data = $call->arguments;
		unset($data['id']);

		$object = $this->objectService->saveObject(
			object: array_merge($this->storedObject(call: $call, id: (string)$id), $data),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $call->register, schema: $call->schema), uuid: $id)
		);

		return $object->jsonSerialize();
	}//end update()

	/**
	 * The stored properties of the object an update merges over.
	 *
	 * @param DerivedToolCall $call The target schema and its register.
	 * @param string          $id   The object id.
	 *
	 * @return array<string, mixed> The stored object.
	 */
	private function storedObject(DerivedToolCall $call, string $id): array {
		return $this->objectService->findSilent(
			id: $id,
			options: new ObjectFindOptions(register: $call->register, schema: $call->schema)
		)->getObject();
	}//end storedObject()

	/**
	 * Delete verb: remove an object through `ObjectService` (RBAC intact — an
	 * unauthorized delete raises the same error the REST path returns,
	 * which `SchemaDerivedToolProvider::invokeTool()` audits and rethrows for the isError envelope).
	 *
	 * @param DerivedToolCall $call The target schema, its register and the tool arguments; arguments: must contain `id`.
	 *
	 * @return array<string, mixed> Success confirmation.
	 *
	 * @throws InvalidArgumentException If `id` is missing.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 *   (Requirement: REQ-DERIVED-005 — Unauthorized write fails, no bypass)
	 */
	private function delete(DerivedToolCall $call): array {
		$schema = $call->schema;
		$register = $call->register;
		$arguments = $call->arguments;

		$this->arguments->requireParam(arguments: $arguments, param: 'id');

		$id = $arguments['id'];
		$this->objectService->deleteObject(
			deletion: new ObjectDeletion(
				uuid: $id,
				target: new ObjectFindTarget(register: $register, schema: $schema)
			)
		);

		return ['deleted' => true, 'id' => $id];
	}//end delete()

	/**
	 * Anchor `ObjectService`'s ambient register/schema context for a call
	 * that needs it set before invocation (mirrors {@see ObjectsToolProvider}).
	 *
	 * @param Schema $schema The target schema.
	 * @param Register|null $register The schema's owning register, when resolvable.
	 *
	 * @return void
	 */
	private function anchorObjectService(Schema $schema, ?Register $register): void {
		if ($register !== null) {
			$this->objectService->setRegister(register: $register);
		}

		$this->objectService->setSchema(schema: $schema);
	}//end anchorObjectService()

}//end class
