<?php

/**
 * Two party records that turn out to be one person, merged.
 *
 * `mdm-merge` already has the preview, the atomic execution, the reversal
 * window and the merge register, and it is entity-type-agnostic by
 * requirement. Writing a party merge beside it would be two merges that
 * disagree about what happened. So this listener adds only the party
 * vocabulary: the roles both parties held carry over onto the survivor,
 * their addresses union, and the reversal puts both back.
 *
 * Every carried-over row records the operation that moved it, so the
 * reversal is a read of the rows themselves rather than surgery on the
 * merge snapshot.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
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

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Party\PartyAddressUnion;
use OCA\OpenRegister\Service\Party\PartyMergeCarry;
use OCA\OpenRegister\Listener\Support\PartyMergeMemos;
use OCA\OpenRegister\Service\Party\PartyServiceInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Carries party roles and addresses across a merge, and back on a reversal.
 *
 * @template-implements IEventListener<ObjectsMergedEvent>
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
 */
class PartyMergeListener implements IEventListener {

	/**
	 * The role and address carry-over.
	 *
	 * @var PartyMergeCarry
	 */
	private readonly PartyMergeCarry $carry;

	/**
	 * The metadata key recording which merge moved a link.
	 */
	public const MEMO_KEY = PartyMergeMemos::KEY;

	/**
	 * Constructor.
	 *
	 * @param ContactLinkMapperInterface         $links   The link rows.
	 * @param PartyServiceInterface     $parties The party records.
	 * @param ObjectOperationsInterface $objects The object layer, for the address union.
	 * @param LoggerInterface           $logger  Diagnostics; a party that will not carry over never fails the merge.
	 */
	public function __construct(
		ContactLinkMapperInterface $links,
		PartyServiceInterface $parties,
		ObjectOperationsInterface $objects,
		private readonly LoggerInterface $logger,
	) {
		$this->carry = new PartyMergeCarry(links: $links, parties: $parties, union: new PartyAddressUnion(parties: $parties, objects: $objects));
	}//end __construct()

	/**
	 * React to a merge or its reversal.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectsMergedEvent === false) {
			return;
		}

		try {
			$this->carry->apply(event: $event);
		} catch (Throwable $e) {
			// The merge itself is already committed and reversible. A party
			// vocabulary that cannot be applied is a defect to read about, not
			// a reason to leave the merge half-done.
			$this->logger->error(
				'[PartyMergeListener] party vocabulary failed for merge "'
				. $event->getMergeOperationId() . '": ' . $e->getMessage()
			);
		}
	}//end handle()
}//end class
