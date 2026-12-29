<?php

/**
 * OpenRegister PartyMergeReversal
 *
 * Puts every role a party merge moved or absorbed back where it was.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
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

namespace OCA\OpenRegister\Listener\Support;

use DateTime;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PartyLinkRecordInterface;
use OCP\AppFramework\Db\Entity;
use Throwable;

/**
 * Reverses a party merge on the contact links.
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */
class PartyMergeReversal
{
	/**
	 * Constructor.
	 *
	 * @param ContactLinkMapperInterface $links The link rows.
	 * @param PartyMergeMemos            $memos The merge memos.
	 */
	public function __construct(
		private readonly ContactLinkMapperInterface $links,
		private readonly PartyMergeMemos $memos,
	) {
	}//end __construct()

	/**
	 * Put every role a merge moved back where it was.
	 *
	 * @param string $operationId The merge operation being reversed.
	 *
	 * @return void
	 */
	public function reverse(string $operationId): void {
		foreach ($this->links->findByOperationMemo(operationId: $operationId) as $link) {
			$this->reverseLink(link: $link, operationId: $operationId);
		}
	}//end reverse()

	/**
	 * Undo what one merge did to one link; a link whose memo names another merge is left alone.
	 *
	 * @param PartyLinkRecordInterface&Entity $link        The link carrying a memo.
	 * @param string      $operationId The merge operation being reversed.
	 *
	 * @return void
	 */
	private function reverseLink(PartyLinkRecordInterface&Entity $link, string $operationId): void {
		$memo = $this->memos->memoOf(metadata: $link->getMetadata());
		if (($memo['operation'] ?? null) !== $operationId) {
			return;
		}

		if (($memo['mode'] ?? '') === 'absorbed') {
			$this->restoreAbsorbed(link: $link, memo: $memo);
			return;
		}

		$fromUuid = (string)($memo['from'] ?? '');
		if ($fromUuid !== '') {
			$this->moveBack(link: $link, fromUuid: $fromUuid);
		}
	}//end reverseLink()

	/**
	 * Re-point a moved link to the party it came from and drop the memo.
	 *
	 * @param PartyLinkRecordInterface&Entity $link     The moved link.
	 * @param string      $fromUuid The party it came from.
	 *
	 * @return void
	 */
	private function moveBack(PartyLinkRecordInterface&Entity $link, string $fromUuid): void {
		$link->setPartyUuid($fromUuid);
		$link->setContactUid(PartyLinkRecordInterface::PARTY_UID_PREFIX . $fromUuid);
		$link->setMetadata($this->memos->withoutMemo(metadata: $link->getMetadata()));
		$this->links->update($link);
	}//end moveBack()

	/**
	 * Re-create the duplicate row a merge absorbed.
	 *
	 * @param PartyLinkRecordInterface&Entity $link The surviving link carrying the memo.
	 * @param array<string, mixed> $memo The memo.
	 *
	 * @return void
	 */
	private function restoreAbsorbed(PartyLinkRecordInterface&Entity $link, array $memo): void {
		$absorbed = ($memo['absorbed'] ?? null);
		$fromUuid = (string)($memo['from'] ?? '');
		if (is_array($absorbed) === false || $fromUuid === '') {
			return;
		}

		$this->links->insert($this->restoredLink(absorbed: $absorbed, fromUuid: $fromUuid));

		$link->setMetadata($this->memos->withoutMemo(metadata: $link->getMetadata()));
		$this->links->update($link);
	}//end restoreAbsorbed()

	/**
	 * The absorbed row rebuilt from its snapshot, held by the party it came from.
	 *
	 * @param array<string, mixed> $absorbed The absorbed snapshot.
	 * @param string               $fromUuid The party it came from.
	 *
	 * @return PartyLinkRecordInterface&Entity The row to insert.
	 */
	private function restoredLink(array $absorbed, string $fromUuid): PartyLinkRecordInterface&Entity {
		$restored = $this->links->newPartyLink();
		$restored->setObjectUuid((string)($absorbed['objectUuid'] ?? ''));
		$restored->setContactUid(PartyLinkRecordInterface::PARTY_UID_PREFIX . $fromUuid);
		$restored->setPartyUuid($fromUuid);
		$restored->setPartyKind(self::textOrNull(value: ($absorbed['partyKind'] ?? null)));
		$restored->setRegisterId((int)($absorbed['registerId'] ?? 0));
		$restored->setSchemaId(self::intOrNull(value: ($absorbed['schemaId'] ?? null)));
		$restored->setRole(self::textOrNull(value: ($absorbed['role'] ?? null)));
		self::restoreDetails(restored: $restored, absorbed: $absorbed);

		return $restored;
	}//end restoredLink()

	/**
	 * Copy the contact, note, primacy, linker and validity of the snapshot onto the rebuilt row.
	 *
	 * @param PartyLinkRecordInterface&Entity          $restored The row being rebuilt.
	 * @param array<string, mixed> $absorbed The absorbed snapshot.
	 *
	 * @return void
	 */
	private static function restoreDetails(PartyLinkRecordInterface&Entity $restored, array $absorbed): void {
		$restored->setDisplayName(self::textOrNull(value: ($absorbed['displayName'] ?? null)));
		$restored->setEmail(self::textOrNull(value: ($absorbed['email'] ?? null)));
		$restored->setNote(self::textOrNull(value: ($absorbed['note'] ?? null)));
		$restored->setPrimaryParty((($absorbed['primaryParty'] ?? false) === true));
		$restored->setLinkedBy((string)($absorbed['linkedBy'] ?? ''));
		$restored->setLinkedAt(new DateTime());
		$restored->setValidFrom(self::dateOrNull(value: ($absorbed['validFrom'] ?? null)));
		$restored->setValidUntil(self::dateOrNull(value: ($absorbed['validUntil'] ?? null)));
	}//end restoreDetails()

	/**
	 * A trimmed non-empty string, or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The text.
	 */
	private static function textOrNull(mixed $value): ?string {
		$text = '';
		if (is_scalar($value) === true) {
			$text = trim((string)$value);
		}

		if ($text === '') {
			return null;
		}

		return $text;
	}//end textOrNull()

	/**
	 * An int, or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return int|null The id.
	 */
	private static function intOrNull(mixed $value): ?int {
		if (is_numeric($value) === false) {
			return null;
		}

		return (int)$value;
	}//end intOrNull()

	/**
	 * A date, or null.
	 *
	 * @param mixed $value A `Y-m-d` string.
	 *
	 * @return DateTime|null The date.
	 */
	private static function dateOrNull(mixed $value): ?DateTime {
		$text = self::textOrNull(value: $value);
		try {
			return match ($text) {
				null => null,
				default => new DateTime($text),
			};
		} catch (Throwable) {
			return null;
		}
	}//end dateOrNull()
}//end class
