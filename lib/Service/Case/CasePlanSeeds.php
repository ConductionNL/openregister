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
use OCA\OpenRegister\Kernel\Contracts\Processes\CasePlanSeedInterface;
use OCA\OpenRegister\Service\Party\TrustedPartyReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Realises a declared case plan on an object for the areas above Processes.
 *
 * Composes CasePlanService::ensureItems() and the plan items of the object.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class CasePlanSeeds implements CasePlanSeedInterface {

	/**
	 * Constructor.
	 *
	 * @param CasePlanService             $plans   Ensures the declared items as the system for an app.
	 * @param CaseItemMapperInterface     $items   Reads the items of the object.
	 * @param TrustedPartyReaderInterface $objects Reads the case object without scoping.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CasePlanService $plans,
		private readonly CaseItemMapperInterface $items,
		private readonly TrustedPartyReaderInterface $objects,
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
	public function realise(string $caseUuid, array $definition, string $app): array {
		$object = $this->objects->findUnscoped(uuid: $caseUuid);
		if ($object === null) {
			throw new DoesNotExistException('no object "'.$caseUuid.'" to put the plan on');
		}

		$history = (array) ($definition['history'] ?? []);
		unset($definition['history']);
		$result = $this->plans->ensureItems(
			objectUuid: $caseUuid,
			registerId: (int) $object->getRegister(),
			schemaId: (int) $object->getSchema(),
			definition: $definition,
			history: $history,
			app: $app
		);

		$created = array_fill_keys(array_map('strval', $result['created']), '');
		foreach ($this->items->findByObject(objectUuid: $caseUuid) as $item) {
			$key = (string) $item->getItemKey();
			if (array_key_exists($key, $created) === true && $item->getRealisationKind() === CaseItem::REALISATION_TASK) {
				$created[$key] = trim((string) $item->getRealisationUuid());
			}
		}

		return $created;
	}//end realise()
}//end class
