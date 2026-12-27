<?php

/**
 * Unites a merged-away party's addresses onto the surviving party.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Listener\PartyAddressUnionRun;
use OCA\OpenRegister\Listener\Support\PartyCarryOver;

/**
 * A party is reachable at every address it has ever given, and a merge that
 * dropped one would make the surviving record less reachable than either of
 * the two it replaced.
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
 */
final class PartyAddressUnion {
	/**
	 * Constructor.
	 *
	 * @param PartyServiceInterface     $parties The party records.
	 * @param ObjectOperationsInterface $objects The object layer, for the save.
	 */
	public function __construct(
		private readonly PartyServiceInterface $parties,
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * Union the merged-away party's addresses onto the survivor.
	 *
	 * @param PartyCarryOver $step The party carried over.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	public function union(PartyCarryOver $step): void {
		if ($step->definition->unionAddresses() === false) {
			return;
		}

		$survivor = $this->parties->find(partyUuid: $step->survivorUuid);
		$loser = $this->parties->find(partyUuid: $step->fromUuid);
		if ($survivor === null || $loser === null) {
			return;
		}

		$run = new PartyAddressUnionRun();
		$run->survivor = $survivor;
		$run->loser = $loser;
		$run->step = $step;
		$this->saveUnion(run: $run);
	}//end union()

	/**
	 * The survivor's party declaration, null when it is gone or not a party.
	 *
	 * @param string $survivorUuid The surviving party.
	 *
	 * @return PartyDefinition|null The declaration.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	public function definitionOf(string $survivorUuid): ?PartyDefinition {
		$survivor = $this->parties->find(partyUuid: $survivorUuid);
		if ($survivor === null) {
			return null;
		}

		return $this->parties->definitionFor(party: $survivor);
	}//end definitionOf()

	/**
	 * Save the survivor with the loser's new addresses added, when there are any.
	 *
	 * @param PartyAddressUnionRun $run The survivor, the party merged away and the carry-over.
	 *
	 * @return void
	 */
	private function saveUnion(PartyAddressUnionRun $run): void {
		$united = $this->unitedAddresses(run: $run);
		if ($united === null) {
			return;
		}

		$survivor = $run->survivor;
		$data = $survivor->getObject();
		$data[$run->step->definition->addressesProperty()] = $united;
		$target = new ObjectFindTarget(register: $survivor->getRegister(), schema: $survivor->getSchema());
		$this->objects->saveObject(object: $data, options: new ObjectSaveOptions(target: $target, uuid: $run->step->survivorUuid));
	}//end saveUnion()

	/**
	 * The survivor's stored addresses followed by the loser's addresses it
	 * does not hold yet, or null when the loser adds none.
	 *
	 * @param PartyAddressUnionRun $run The survivor, the party merged away and the carry-over.
	 *
	 * @return array<int, mixed>|null The united address list.
	 */
	private function unitedAddresses(PartyAddressUnionRun $run): ?array {
		$definition = $run->step->definition;
		$added = self::newAddresses(
			held: $this->addressKeys(party: $run->survivor, definition: $definition),
			candidates: $this->parties->addresses(party: $run->loser, definition: $definition)
		);
		if ($added === []) {
			return null;
		}

		$existing = ($run->survivor->getObject()[$definition->addressesProperty()] ?? []);
		if (is_array($existing) === false) {
			$existing = [];
		}

		return array_values(array_merge($existing, $added));
	}//end unitedAddresses()

	/**
	 * A party's address values, lower-cased for comparison.
	 *
	 * @param ObjectEntity    $party      The party.
	 * @param PartyDefinition $definition The party declaration.
	 *
	 * @return array<int, string> The comparison keys.
	 */
	private function addressKeys(ObjectEntity $party, PartyDefinition $definition): array {
		return array_values(
			array_map(
				static fn (array $address): string => mb_strtolower($address['value']),
				$this->parties->addresses(party: $party, definition: $definition)
			)
		);
	}//end addressKeys()

	/**
	 * The candidate addresses whose value is not held yet, each value taken once.
	 *
	 * @param array<int, string>               $held       Lower-cased values already held.
	 * @param array<int, array<string, mixed>> $candidates The addresses to add.
	 *
	 * @return array<int, array<string, mixed>> The addresses to add, in order.
	 */
	private static function newAddresses(array $held, array $candidates): array {
		$added = [];
		foreach ($candidates as $address) {
			$key = mb_strtolower($address['value']);
			if (in_array($key, $held, true) === false) {
				$added[] = $address;
				$held[] = $key;
			}
		}

		return $added;
	}//end newAddresses()
}//end class
