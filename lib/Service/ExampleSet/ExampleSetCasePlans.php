<?php

/**
 * OpenRegister Example Set Case Plans
 *
 * The adaptive case plans an example set puts on its objects: a fragment's
 * `casePlans` part names the object, the plan's definition (its stages,
 * tasks and milestones, each with the state it is in) and the history of how
 * it got there. The items are brought in through the case layer's convergent
 * import as the fragment's app, so a second install creates nothing; remove
 * deletes the items the set created.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-a-case-plan-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Processes\CasePlanSeedInterface;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Checks, writes, proves and deletes the case plans of an example set.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-a-case-plan-on-its-objects
 */
class ExampleSetCasePlans extends ExampleSetEngineRows {
	/**
	 * The plan fields a fragment may set.
	 */
	public const FIELDS = ['object', 'definition', 'history'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the case plan service, the item and task mappers and the object finder on first use.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The fragment and record part plans live in.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-a-case-plan-on-its-objects
	 */
	#[\Override]
	public function part(): string {
		return 'casePlans';
	}//end part()

	/**
	 * The word for one plan, in messages.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-a-case-plan-on-its-objects
	 */
	#[\Override]
	public function noun(): string {
		return 'case plan';
	}//end noun()

	/**
	 * Why a filled plan cannot be written, or ''.
	 *
	 * The definition itself is checked by the case layer when it is written,
	 * before any item is stored.
	 *
	 * @param array<string, mixed> $data  The filled plan fields.
	 * @param array<int, string>   $users The account ids the set creates or adopts (unused: a plan is the app's).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-a-case-plan-on-its-objects
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The example-set row contract passes the users;
	 *     this row kind refuses on the data alone.
	 */
	#[\Override]
	public function refusal(array $data, array $users): string {
		$rules = new ExampleSetFieldRules();
		return $rules->firstRefusal(
			checks: [
				fn (): string => $rules->unknownRefusal(data: $data, shape: new ExampleSetRowShape(row: 'a case plan', fields: self::FIELDS)),
				fn (): string => $rules->missingRefusal(
					data: $data,
					shape: new ExampleSetRowShape(row: 'a case plan', required: ['object' => 'the object it is on'])
				),
				fn (): string => $this->definitionRefusal(definition: ($data['definition'] ?? null)),
				fn (): string => $this->historyRefusal(data: $data),
			]
		);
	}//end refusal()

	/**
	 * Why a plan's definition lists no items, or ''.
	 *
	 * @param mixed $definition The declared definition.
	 *
	 * @return string
	 */
	private function definitionRefusal(mixed $definition): string {
		if ($this->hasItems(definition: $definition) === false) {
			return 'a case plan needs a definition with its items (definition.items)';
		}

		return '';
	}//end definitionRefusal()

	/**
	 * Why a plan's history is not a list, or ''; a plan without a history is fine.
	 *
	 * @param array<string, mixed> $data The filled plan fields.
	 *
	 * @return string
	 */
	private function historyRefusal(array $data): string {
		if (isset($data['history']) === true && (is_array($data['history']) === false || array_is_list($data['history']) === false)) {
			return 'history is a list';
		}

		return '';
	}//end historyRefusal()

	/**
	 * Whether a definition lists at least one item.
	 *
	 * @param mixed $definition The declared definition.
	 *
	 * @return bool
	 */
	private function hasItems(mixed $definition): bool {
		return is_array($definition) === true && is_array($definition['items'] ?? null) === true && $definition['items'] !== [];
	}//end hasItems()

	/**
	 * Bring the plan's items in through the case layer as the fragment's app.
	 *
	 * @param ExampleSetRow $row The row: its app, its key in the fragment and its filled fields.
	 *
	 * @return array{error: string, entry: array{object: string, created: array<int, string>}|null} The entry, or why not.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-a-case-plan-on-its-objects
	 */
	#[\Override]
	public function write(ExampleSetRow $row): array {
		$data       = $row->data;
		$objectUuid = (string) $data['object'];
		// The port reads the object unscoped and refuses one that is not there ("no object ... to put the plan on").
		try {
			$created = $this->seeds()->realise(
				caseUuid: $objectUuid,
				definition: array_merge((array) $data['definition'], ['history' => (array) ($data['history'] ?? [])]),
				app: $row->app
			);
		} catch (Throwable $e) {
			return ['error' => $e->getMessage(), 'entry' => null];
		}

		return ['error' => '', 'entry' => ['object' => $objectUuid, 'created' => array_map('strval', array_keys($created))]];
	}//end write()

	/**
	 * Whether none of the items the set created are there any more.
	 *
	 * @param array<string, mixed> $entry A record entry from write().
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-a-case-plan-on-its-objects
	 */
	#[\Override]
	public function lost(array $entry): bool {
		$keys = array_map('strval', (array) ($entry['created'] ?? []));
		try {
			return $this->seeds()->realisedKeys(caseUuid: (string) $entry['object'], itemKeys: $keys) === [] && $keys !== [];
		} catch (Throwable) {
			return true;
		}
	}//end lost()

	/**
	 * Delete the items the set created, children before their parents, and the tasks they were realised by;
	 * items the plan held before stay. A task an item became when a cascade
	 * activated it goes with the item, so a refresh that puts the item back to
	 * `available` leaves no task of it in the case's list.
	 *
	 * @param array<string, mixed> $entry A record entry from write().
	 *
	 * @return string `removed` (also when they were already gone) or `failed`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-a-case-plan-on-its-objects
	 */
	#[\Override]
	public function revert(array $entry): string {
		try {
			$this->seeds()->unrealise(caseUuid: (string) $entry['object'], itemKeys: array_map('strval', (array) ($entry['created'] ?? [])));
		} catch (Throwable) {
			return 'failed';
		}

		return 'removed';
	}//end revert()

	/**
	 * The Processes port that realises a case plan on an object and removes what it realised.
	 *
	 * @return CasePlanSeedInterface
	 */
	private function seeds(): CasePlanSeedInterface {
		return $this->container->get(CasePlanSeedInterface::class);
	}//end seeds()
}//end class
