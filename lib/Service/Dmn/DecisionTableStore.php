<?php

/**
 * OpenRegister DecisionTableStore
 *
 * Reads named decision tables from the `decision-tables` register, so a flow
 * step or an app can use a table by reference instead of carrying a copy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dmn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dmn;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;
use UnexpectedValueException;

/**
 * One named decision table, stored once, used by every flow that names it.
 *
 * A reference is a table's `key` or its object uuid. A reference that names
 * no table is refused, never answered with an empty table: a decision step
 * that silently decided nothing would read as a decision.
 *
 * Reads run without RBAC, as the flow engine does for its other definitions
 * (working calendars, escalation ladders): a flow runs as a system actor, and
 * who may author a table is the register's RBAC, enforced when it is written.
 *
 * @spec openspec/specs/flow-decision-tables/spec.md
 */
class DecisionTableStore {

	/**
	 * The register the tables live in.
	 */
	public const REGISTER = DecisionTableLocation::REGISTER;

	/**
	 * The schema of one table.
	 */
	public const SCHEMA = DecisionTableLocation::SCHEMA;

	/**
	 * Tables resolved in this request, by reference.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $resolved = [];

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface          $objects   Reads the register.
	 * @param DecisionTableValidator $validator Refuses a stored table the evaluator cannot execute.
	 * @param DecisionTableEvaluator $engine    Evaluates a resolved table.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly DecisionTableValidator $validator,
		private readonly DecisionTableEvaluator $engine,
	) {
	}//end __construct()

	/**
	 * The table a reference names.
	 *
	 * @param string $reference The table's key or uuid.
	 *
	 * @return array<string, mixed> The table: key, name, hitPolicy, inputs, outputs, rules.
	 *
	 * @throws UnexpectedValueException When no table carries the reference, more than one does, or the stored table cannot be executed.
	 *
	 * @spec openspec/specs/flow-decision-tables/spec.md
	 */
	public function find(string $reference): array {
		$reference = trim($reference);
		if ($reference === '') {
			throw new UnexpectedValueException('A decision table reference is empty.');
		}

		if (array_key_exists($reference, $this->resolved) === true) {
			return $this->resolved[$reference];
		}

		$this->resolved[$reference] = $this->runnableTable(reference: $reference);

		return $this->resolved[$reference];
	}//end find()

	/**
	 * The stored table a trimmed, non-empty reference names, once it is known to run.
	 *
	 * @param string $reference The table's key or uuid.
	 *
	 * @return array<string, mixed> The table.
	 *
	 * @throws UnexpectedValueException When no table carries the reference, more than one does, or the stored table cannot be executed.
	 */
	private function runnableTable(string $reference): array {
		$table = $this->lookup(reference: $reference);
		if ($table === null) {
			throw new UnexpectedValueException(sprintf('No decision table has the key or id "%s".', $reference));
		}

		$problems = $this->validator->validate(table: $table);
		if ($problems !== []) {
			throw new UnexpectedValueException(
				sprintf('The decision table "%s" cannot be run: %s.', $reference, implode('; ', $problems))
			);
		}

		return $table;
	}//end runnableTable()

	/**
	 * Evaluate the table a reference names against a set of inputs.
	 *
	 * The entry point for an app that decides outside a flow, for example a
	 * recommendation shown on a case. Same evaluator, same table, same answer.
	 *
	 * @param string               $reference The table's key or uuid.
	 * @param array<string, mixed> $inputs    Input values keyed by input name.
	 *
	 * @return array{outputs: array<string, mixed>, matchedRuleIds: array<int, string>, hitPolicy: string, tableKey: string}
	 *
	 * @throws UnexpectedValueException   When the reference names no executable table.
	 * @throws DecisionEvaluationException When the evaluation fails, including when no rule matches.
	 *
	 * @spec openspec/specs/flow-decision-tables/spec.md
	 */
	public function evaluate(string $reference, array $inputs): array {
		$table  = $this->find(reference: $reference);
		$result = $this->engine->evaluate(decisionTable: $table, inputs: $inputs);

		return [
			'outputs' => $result['outputs'],
			'matchedRuleIds' => $result['matchedRuleIds'],
			'hitPolicy' => $result['hitPolicy'],
			'tableKey' => (string)($table['key'] ?? ''),
		];
	}//end evaluate()

	/**
	 * The table a reference names, as the caller may read it.
	 *
	 * Unlike find(), this read applies the register's RBAC and multitenancy:
	 * it serves a download for a person, not a flow running as the system.
	 * A table the caller may not read answers null, the same as one that does
	 * not exist, so the answer does not reveal that it does. The table is not
	 * validated: an export copies what is stored, runnable or not.
	 *
	 * @param string $reference The table's key or uuid.
	 *
	 * @return array<string, mixed>|null The table, or null when the caller can read none with that reference.
	 *
	 * @throws UnexpectedValueException When the register cannot be read, or more than one readable table carries the key.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md
	 */
	public function findReadable(string $reference): ?array {
		$reference = trim($reference);
		if ($reference === '') {
			return null;
		}

		return $this->lookup(reference: $reference, asCaller: true);
	}//end findReadable()

	/**
	 * Store a new table in the register, as the caller.
	 *
	 * The write applies the register's RBAC and multitenancy: who may author a
	 * table is the register's call, as for a save through the object API.
	 *
	 * @param array<string, mixed> $table The table, already validated.
	 *
	 * @return string The new table's uuid.
	 *
	 * @throws \Exception When the register refuses the write (rights, validation).
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function createAsCaller(array $table): string {
		// The target goes in the save options: saveObject() does not read it from `@self`,
		// so the old createObject() call reached the cascade with no schema and failed 500.
		$saved = $this->objects->saveObject(
			object: $table,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA)),
			_rbac: true,
			_multitenancy: true
		);

		return (string)$saved->getUuid();
	}//end createAsCaller()

	/**
	 * Find the stored row by key first, then by uuid.
	 *
	 * @param string $reference The table's key or uuid.
	 * @param bool   $asCaller  Read with the caller's RBAC and multitenancy instead of as the system.
	 *
	 * @return array<string, mixed>|null The table, or null when none carries the reference.
	 *
	 * @throws UnexpectedValueException When the register cannot be read, or more than one table carries the key.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) One switch between the system read and the caller's read.
	 */
	private function lookup(string $reference, bool $asCaller=false): array|null {
		$byKey  = [];
		$byUuid = null;
		foreach ($this->tableObjects(asCaller: $asCaller) as [$uuid, $data]) {
			if (trim((string)($data['key'] ?? '')) === $reference) {
				$byKey[$uuid] = $data;
				continue;
			}

			if ($uuid === $reference) {
				$byUuid ??= $data;
			}
		}

		return ($this->onlyKeyedTable(reference: $reference, byKey: $byKey) ?? $byUuid);
	}//end lookup()

	/**
	 * The uuid and stored table of every row whose object is an array, in row order.
	 *
	 * @param bool $asCaller Read with the caller's RBAC and multitenancy instead of as the system.
	 *
	 * @return list<array{0: string, 1: array<string, mixed>}> The uuid and table per row.
	 *
	 * @throws UnexpectedValueException When the register cannot be read.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) One switch between the system read and the caller's read.
	 */
	private function tableObjects(bool $asCaller): array {
		$objects = [];
		foreach ($this->tableRows(asCaller: $asCaller) as $entity) {
			$data = $entity->getObject();
			if (is_array($data) === true) {
				$objects[] = [(string)$entity->getUuid(), $data];
			}
		}

		return $objects;
	}//end tableObjects()

	/**
	 * Every row of the decision-table register.
	 *
	 * @param bool $asCaller Apply the caller's RBAC and multitenancy; the system read skips both.
	 *
	 * @return array<int|string, mixed> The rows.
	 *
	 * @throws UnexpectedValueException When the register cannot be read.
	 *
	 * @spec openspec/specs/flow-decision-tables/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) One switch between the system read and the caller's read.
	 */
	private function tableRows(bool $asCaller=false): array {
		try {
			$rows = $this->objects->searchObjectsBySlug(
				target: new RegisterSchemaSlugs(register: self::REGISTER, schema: self::SCHEMA),
				filters: [],
				_rbac: $asCaller,
				_multitenancy: $asCaller
			);
		} catch (Throwable $failure) {
			throw self::unreadable(failure: $failure);
		}

		return (array)$rows;
	}//end tableRows()

	/**
	 * The error for a decision-table register that could not be read.
	 *
	 * @param Throwable $failure Why the read failed.
	 *
	 * @return UnexpectedValueException The error, chained to the failure.
	 */
	private static function unreadable(Throwable $failure): UnexpectedValueException {
		return new UnexpectedValueException(
			sprintf('The decision-table register could not be read: %s', $failure->getMessage()),
			0,
			$failure
		);
	}//end unreadable()

	/**
	 * The one table a key names, else null.
	 *
	 * Two rows with one key (a save that went around the guard, an import) are two tables, and the register
	 * returns them in no fixed order: answering with the first would decide by a table nobody chose, and
	 * which one could change between requests.
	 *
	 * @param string                              $reference The key or uuid.
	 * @param array<string, array<string, mixed>> $byKey     The tables carrying that key, by uuid.
	 *
	 * @return array<string, mixed>|null The table, or null when no table carries the key.
	 *
	 * @throws UnexpectedValueException When more than one table carries the key.
	 *
	 * @spec openspec/specs/flow-decision-tables/spec.md
	 */
	private function onlyKeyedTable(string $reference, array $byKey): ?array {
		if (count($byKey) > 1) {
			throw new UnexpectedValueException(
				sprintf('More than one decision table has the key "%s" (%s); the key must name exactly one.', $reference, implode(', ', array_keys($byKey)))
			);
		}

		if ($byKey !== []) {
			return array_values($byKey)[0];
		}

		return null;
	}//end onlyKeyedTable()
}//end class
