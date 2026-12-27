<?php
/**
 * CasePlanSeeds: the case-plan engine's seed port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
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

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\CaseItemMapperInterface;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\CasePlanSeedInterface;
use OCA\OpenRegister\Service\Party\TrustedPartyReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Realises a declared case plan on an object for the areas above Processes.
 *
 * Composes CasePlanService::ensureItems() and the plan items of the object, and removes what it realised.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class CasePlanSeeds implements CasePlanSeedInterface {

	/**
	 * Constructor.
	 *
	 * @param CasePlanService             $plans   Ensures the declared items as the system for an app.
	 * @param CaseItemMapperInterface     $items   Reads and deletes the items of the object.
	 * @param TrustedPartyReaderInterface $objects Reads the case object without scoping.
	 * @param TaskMapperInterface         $tasks   Deletes the task that realises an item.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CasePlanService $plans,
		private readonly CaseItemMapperInterface $items,
		private readonly TrustedPartyReaderInterface $objects,
		private readonly TaskMapperInterface $tasks,
	) {
	}//end __construct()

	/**
	 * Ensure the declared items on the object.
	 *
	 * @param string               $caseUuid   The object.
	 * @param array<string, mixed> $definition The plan, with an optional `history` list.
	 * @param string               $app        The acting app.
	 *
	 * @return array<string, string> Created item key => realising task uuid, '' when none.
	 *
	 * @throws DoesNotExistException When there is no such object.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function realise(string $caseUuid, array $definition, string $app): array {
		$object = $this->objects->findUnscoped(uuid: $caseUuid);
		if ($object === null) {
			throw new DoesNotExistException('no object "'.$caseUuid.'" to put the plan on');
		}

		$history = (array) ($definition['history'] ?? []);
		unset($definition['history']);
		$result = $this->plans->ensureItems(
			anchor: new CaseAnchor(objectUuid: $caseUuid, registerId: (int) $object->getRegister(), schemaId: (int) $object->getSchema()),
			definition: $definition,
			history: $history,
			app: $app
		);

		return $this->realisingTasks(caseUuid: $caseUuid, createdKeys: $result['created']);
	}//end realise()

	/**
	 * The task realising each created item, '' for an item not realised by a task.
	 *
	 * @param string            $caseUuid    The object.
	 * @param array<int, mixed> $createdKeys The keys of the items just created.
	 *
	 * @return array<string, string> Created item key => realising task uuid, '' when none.
	 */
	private function realisingTasks(string $caseUuid, array $createdKeys): array {
		$created = array_fill_keys(array_map('strval', $createdKeys), '');
		foreach ($this->items->findByObject(objectUuid: $caseUuid) as $item) {
			$key = (string) $item->getItemKey();
			if (array_key_exists($key, $created) === true && $item->getRealisationKind() === CaseItem::REALISATION_TASK) {
				$created[$key] = trim((string) $item->getRealisationUuid());
			}
		}

		return $created;
	}//end realisingTasks()

	/**
	 * Which of these item keys still have their item on the case.
	 *
	 * @param string            $caseUuid The uuid of the object the plan is on.
	 * @param array<int, string> $itemKeys The item keys an earlier realise() created.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function realisedKeys(string $caseUuid, array $itemKeys): array {
		return array_map(static fn (CaseItem $item): string => (string) $item->getItemKey(), $this->itemsOf(caseUuid: $caseUuid, itemKeys: $itemKeys));
	}//end realisedKeys()

	/**
	 * Delete the case's items with these keys, the newest first, each after the task that realises it.
	 *
	 * @param string            $caseUuid The uuid of the object the plan is on.
	 * @param array<int, string> $itemKeys The item keys an earlier realise() created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function unrealise(string $caseUuid, array $itemKeys): void {
		foreach (array_reverse($this->itemsOf(caseUuid: $caseUuid, itemKeys: $itemKeys)) as $item) {
			$this->deleteRealisationTask(item: $item);
			$this->items->delete($item);
		}
	}//end unrealise()

	/**
	 * The case's items with these keys, in the mapper's order.
	 *
	 * @param string            $caseUuid The uuid of the object the plan is on.
	 * @param array<int, string> $itemKeys The item keys.
	 *
	 * @return array<int, CaseItem>
	 */
	private function itemsOf(string $caseUuid, array $itemKeys): array {
		$keys = array_map('strval', $itemKeys);

		return array_values(
			array_filter(
				$this->items->findByObject(objectUuid: $caseUuid),
				static fn (CaseItem $item): bool => in_array((string) $item->getItemKey(), $keys, true)
			)
		);
	}//end itemsOf()

	/**
	 * Delete the task that realises an item, when a task does; a task already gone is left alone.
	 *
	 * @param CaseItem $item The item.
	 *
	 * @return void
	 */
	private function deleteRealisationTask(CaseItem $item): void {
		$uuid = trim((string) $item->getRealisationUuid());
		if ($item->getRealisationKind() !== CaseItem::REALISATION_TASK || $uuid === '') {
			return;
		}

		try {
			$this->tasks->delete($this->tasks->findByUuid(uuid: $uuid));
		} catch (DoesNotExistException) {
			return;
		}
	}//end deleteRealisationTask()
}//end class
