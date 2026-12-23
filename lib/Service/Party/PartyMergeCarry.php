<?php

/**
 * Carries a merged-away party's roles onto the survivor, and back on a reversal.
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

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCA\OpenRegister\Listener\Support\PartyCarryOver;
use OCA\OpenRegister\Listener\Support\PartyMergeMemos;
use OCA\OpenRegister\Listener\Support\PartyMergeReversal;
use OCA\OpenRegister\Service\PersonLinkRef;

/**
 * The party vocabulary of a merge: every role link moves, or is absorbed into
 * the link the survivor already holds, and the addresses are united.
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
 *
 * @SuppressWarnings(PHPMD.StaticAccess) `ContactLink::partyUid()` is the entity's
 *   named constructor for the uid a party link is stored under. Spelling
 *   `'party:' . $uuid` by hand in four places is the duplication the constant
 *   exists to prevent, and a mistyped prefix is a link nothing ever finds.
 */
final class PartyMergeCarry {
	/**
	 * Constructor.
	 *
	 * @param ContactLinkMapperInterface $links   The link rows.
	 * @param PartyServiceInterface      $parties The party records.
	 * @param PartyAddressUnion          $union   The address union.
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $links,
		private readonly PartyServiceInterface $parties,
		private readonly PartyAddressUnion $union,
	) {
	}//end __construct()

	/**
	 * Carry the parties over, or put them back on a reversal.
	 *
	 * @param ObjectsMergedEvent $event The merge event.
	 *
	 * @return void
	 */
	public function apply(ObjectsMergedEvent $event): void {
		if ($event->isReversal() === true) {
			(new PartyMergeReversal(links: $this->links, memos: new PartyMergeMemos()))->reverse(operationId: $event->getMergeOperationId());
			return;
		}

		$this->carryOver(event: $event);
	}//end apply()

	/**
	 * Move every role the merged-away parties held onto the survivor.
	 *
	 * @param ObjectsMergedEvent $event The merge event: survivor, parties merged away and operation.
	 *
	 * @return void
	 */
	private function carryOver(ObjectsMergedEvent $event): void {
		$survivorUuid = $event->getSurvivorUuid();
		$definition = $this->survivorDefinition(survivorUuid: $survivorUuid);
		if ($definition === null) {
			return;
		}

		foreach ($event->getMergedFromUuids() as $fromUuid) {
			$step = new PartyCarryOver(survivorUuid: $survivorUuid, fromUuid: $fromUuid, operationId: $event->getMergeOperationId(), definition: $definition);
			$this->carryOverOne(step: $step);
		}
	}//end carryOver()

	/**
	 * The survivor's party declaration, null when it is gone or not a party.
	 *
	 * @param string $survivorUuid The surviving party.
	 *
	 * @return PartyDefinition|null The declaration.
	 */
	private function survivorDefinition(string $survivorUuid): ?PartyDefinition {
		$survivor = $this->parties->find(partyUuid: $survivorUuid);
		if ($survivor === null) {
			return null;
		}

		return $this->parties->definitionFor(party: $survivor);
	}//end survivorDefinition()

	/**
	 * Move one merged-away party's roles and addresses onto the survivor.
	 *
	 * @param PartyCarryOver $step The party carried over.
	 *
	 * @return void
	 */
	private function carryOverOne(PartyCarryOver $step): void {
		foreach ($this->links->findByPartyUuid(partyUuid: $step->fromUuid) as $link) {
			$this->carryLink(link: $link, step: $step);
		}

		$this->union->union(step: $step);
	}//end carryOverOne()

	/**
	 * Carry one link of the merged-away party: absorb it into the survivor's
	 * link on the same object and role, or re-point it to the survivor.
	 *
	 * @param ContactLink    $link The merged-away party's link.
	 * @param PartyCarryOver $step The party carried over.
	 *
	 * @return void
	 */
	private function carryLink(ContactLink $link, PartyCarryOver $step): void {
		$held = $this->links->findByObjectContactAndRole(
			ref: new PersonLinkRef(
				objectUuid: (string)($link->getObjectUuid() ?? ''),
				contactUid: ContactLink::partyUid(partyUuid: $step->survivorUuid),
				role: $link->getRole()
			)
		);

		if ($held !== null) {
			// The survivor already holds that role on that object, which
			// is the duplicate the merge exists to remove. Absorb the
			// losing row into the one that stays, so the reversal can put
			// it back and the unique key is never violated.
			$this->absorb(into: $held, memo: self::absorbedMemo(loser: $link, step: $step));
			$this->links->delete($link);
			return;
		}

		$this->moveLink(link: $link, step: $step);
	}//end carryLink()

	/**
	 * Re-point a link to the survivor, recording the move.
	 *
	 * @param ContactLink    $link The merged-away party's link.
	 * @param PartyCarryOver $step The party carried over.
	 *
	 * @return void
	 */
	private function moveLink(ContactLink $link, PartyCarryOver $step): void {
		$link->setPartyUuid($step->survivorUuid);
		$link->setContactUid(ContactLink::partyUid(partyUuid: $step->survivorUuid));
		$link->setPartyKind($step->definition->kind());
		$link->setMetadata((new PartyMergeMemos())->withMemo(metadata: $link->getMetadata(), memo: $step->memo(mode: 'moved')));
		$this->links->update($link);
	}//end moveLink()

	/**
	 * Record a losing duplicate on the link that stays; the caller then removes the duplicate.
	 *
	 * @param ContactLink          $into The survivor's link on that object and role.
	 * @param array<string, mixed> $memo The absorbed memo, from {@see self::absorbedMemo()}.
	 *
	 * @return void
	 */
	private function absorb(ContactLink $into, array $memo): void {
		$into->setMetadata((new PartyMergeMemos())->withMemo(metadata: $into->getMetadata(), memo: $memo));
		$this->links->update($into);
	}//end absorb()

	/**
	 * The memo recording an absorbed duplicate, with the full snapshot a reversal needs.
	 *
	 * @param ContactLink    $loser The merged-away party's link.
	 * @param PartyCarryOver $step  The party carried over.
	 *
	 * @return array<string, mixed> The memo.
	 */
	private static function absorbedMemo(ContactLink $loser, PartyCarryOver $step): array {
		$memo = $step->memo(mode: 'absorbed');
		$memo['absorbed'] = array_merge(self::placementOf(link: $loser), self::detailsOf(link: $loser));
		return $memo;
	}//end absorbedMemo()

	/**
	 * Where an absorbed link sat: its object, register, schema, role and contact.
	 *
	 * @param ContactLink $link The absorbed link.
	 *
	 * @return array<string, mixed> The first half of the absorbed snapshot.
	 */
	private static function placementOf(ContactLink $link): array {
		return [
			'objectUuid' => $link->getObjectUuid(),
			'registerId' => $link->getRegisterId(),
			'schemaId' => $link->getSchemaId(),
			'role' => $link->getRole(),
			'displayName' => $link->getDisplayName(),
			'email' => $link->getEmail(),
		];
	}//end placementOf()

	/**
	 * How an absorbed link was held: kind, primacy, validity, note and who linked it.
	 *
	 * @param ContactLink $link The absorbed link.
	 *
	 * @return array<string, mixed> The second half of the absorbed snapshot.
	 */
	private static function detailsOf(ContactLink $link): array {
		return [
			'partyKind' => $link->getPartyKind(),
			'primaryParty' => ($link->getPrimaryParty() === true),
			'validFrom' => $link->getValidFrom()?->format('Y-m-d'),
			'validUntil' => $link->getValidUntil()?->format('Y-m-d'),
			'note' => $link->getNote(),
			'linkedBy' => $link->getLinkedBy(),
		];
	}//end detailsOf()
}//end class
