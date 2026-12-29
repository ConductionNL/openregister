<?php

/**
 * Runs the five coarse-CRUD verbs of a schema-derived tool call.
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
 * The search, get, create, update and delete verbs of a derived tool, split out of {@see SchemaDerivedToolProvider}.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */
final class DerivedToolVerbs {

	/**
	 * Reads and checks the arguments of a call.
	 *
	 * @var DerivedToolArguments
	 */
	private readonly DerivedToolArguments $arguments;

	/**
	 * Shapes what a call returns.
	 *
	 * @var DerivedToolResults
	 */
	private readonly DerivedToolResults $results;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService The RBAC-enforcing object read/write facade.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
		$this->arguments = new DerivedToolArguments();
		$this->results = new DerivedToolResults();
	}//end __construct()

	/**
	 * Runs one verb of a call.
	 *
	 * @param string           $verb The verb: search, get, create, update or delete.
	 * @param DerivedToolCall $call  The resolved call.
	 *
	 * @return array The verb's result.
	 *
	 * @throws InvalidArgumentException When the verb is unknown.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function run(string $verb, DerivedToolCall $call): array {
		return match ($verb) {
			'search' => $this->search(call: $call),
			'get' => $this->get(call: $call),
			'create' => $this->create(call: $call),
			'update' => $this->update(call: $call),
			'delete' => $this->delete(call: $call),
			default => throw new InvalidArgumentException('Unknown verb: ' . $verb),
		};
	}//end run()

	/**
	 * The audit summary of a verb's result.
	 *
	 * @param string $verb   The verb that ran.
	 * @param array  $result The verb's result.
	 *
	 * @return array The summary recorded in the audit trail.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public function summary(string $verb, array $result): array {
		return $this->results->summary(verb: $verb, result: $result);
	}//end summary()

	/**
	 * Searches the schema's objects.
	 *
	 * @param DerivedToolCall $call The resolved call.
	 *
	 * @return array The page of results.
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
	 * The filter names the schema's `x-openregister-mcp` annotation declares for search.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array The declared filter names.
	 */
	private function declaredFilterNames(Schema $schema): array {
		$configuration = ($schema->getConfiguration() ?? []);
		$annotation = ($configuration['x-openregister-mcp'] ?? []);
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
	 * Reads one object by id.
	 *
	 * @param DerivedToolCall $call The resolved call.
	 *
	 * @return array The serialised object.
	 */
	private function get(DerivedToolCall $call): array {
		$this->arguments->requireParam(arguments: $call->arguments, param: 'id');

		$object = (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $call->arguments['id'],
			options: new ObjectFindOptions(register: $call->register, schema: $call->schema, extend: DerivedToolArguments::READ_EXTEND)
		));

		return $object->jsonSerialize();
	}//end get()

	/**
	 * Creates an object.
	 *
	 * @param DerivedToolCall $call The resolved call.
	 *
	 * @return array The serialised object.
	 */
	private function create(DerivedToolCall $call): array {
		$object = $this->objectService->saveObject(
			object: $call->arguments,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $call->register, schema: $call->schema))
		);

		return $object->jsonSerialize();
	}//end create()

	/**
	 * Updates an object, merging the arguments over its stored data.
	 *
	 * @param DerivedToolCall $call The resolved call.
	 *
	 * @return array The serialised object.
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
	 * The stored data of an object, read without an access trail.
	 *
	 * @param DerivedToolCall $call The resolved call.
	 * @param string          $id   The object id.
	 *
	 * @return array The stored data.
	 */
	private function storedObject(DerivedToolCall $call, string $id): array {
		return $this->objectService->findSilent(
			id: $id,
			options: new ObjectFindOptions(register: $call->register, schema: $call->schema)
		)->getObject();
	}//end storedObject()

	/**
	 * Deletes an object.
	 *
	 * @param DerivedToolCall $call The resolved call.
	 *
	 * @return array The deletion confirmation.
	 */
	private function delete(DerivedToolCall $call): array {
		$this->arguments->requireParam(arguments: $call->arguments, param: 'id');

		$id = $call->arguments['id'];
		$this->objectService->deleteObject(
			deletion: new ObjectDeletion(
				uuid: $id,
				target: new ObjectFindTarget(register: $call->register, schema: $call->schema)
			)
		);

		return ['deleted' => true, 'id' => $id];
	}//end delete()

	/**
	 * Points the object service at the call's register and schema.
	 *
	 * @param Schema        $schema   The schema.
	 * @param Register|null $register The register, when resolvable.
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
