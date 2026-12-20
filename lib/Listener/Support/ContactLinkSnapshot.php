<?php

/**
 * The snapshot of a party link a merge absorbs, and the row rebuilt from it.
 *
 * When a merge folds the merged-away party's link into one the survivor
 * already holds, the absorbed row is recorded in full on the survivor's memo,
 * so a reversal can put it back exactly as it was.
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

namespace OCA\OpenRegister\Listener\Support;

use DateTime;
use OCA\OpenRegister\Db\ContactLink;
use Throwable;

/**
 * Takes and restores the snapshot of an absorbed party link.
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
 */
final class ContactLinkSnapshot {
	/**
	 * The memo recording an absorbed duplicate, with the full snapshot a reversal needs.
	 *
	 * @param ContactLink    $loser The merged-away party's link.
	 * @param PartyCarryOver $step  The party carried over.
	 *
	 * @return array<string, mixed> The memo.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	public function absorbedMemo(ContactLink $loser, PartyCarryOver $step): array {
		$memo = $step->memo(mode: 'absorbed');
		$memo['absorbed'] = $this->of(link: $loser);
		return $memo;
	}//end absorbedMemo()

	/**
	 * The snapshot of a link a merge absorbs: where it sat and how it was held.
	 *
	 * @param ContactLink $link The absorbed link.
	 *
	 * @return array<string, mixed> The snapshot.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	public function of(ContactLink $link): array {
		return array_merge($this->placementOf(link: $link), $this->detailsOf(link: $link));
	}//end of()

	/**
	 * The absorbed row rebuilt from its snapshot; the caller names the party it is held by.
	 *
	 * @param array<string, mixed> $absorbed The absorbed snapshot.
	 *
	 * @return ContactLink The row, without its contact uid and party uuid.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-parties-merge-through-the-existing-merge-primitive-req-prm-005
	 */
	public function rebuilt(array $absorbed): ContactLink {
		$restored = new ContactLink();
		$restored->setObjectUuid((string)($absorbed['objectUuid'] ?? ''));
		$restored->setPartyKind($this->textOrNull(value: ($absorbed['partyKind'] ?? null)));
		$restored->setRegisterId((int)($absorbed['registerId'] ?? 0));
		$restored->setSchemaId($this->intOrNull(value: ($absorbed['schemaId'] ?? null)));
		$restored->setRole($this->textOrNull(value: ($absorbed['role'] ?? null)));
		$this->restoreDetails(restored: $restored, absorbed: $absorbed);

		return $restored;
	}//end rebuilt()

	/**
	 * Where an absorbed link sat: its object, register, schema, role and contact.
	 *
	 * @param ContactLink $link The absorbed link.
	 *
	 * @return array<string, mixed> The first half of the absorbed snapshot.
	 */
	private function placementOf(ContactLink $link): array {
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
	private function detailsOf(ContactLink $link): array {
		return [
			'partyKind' => $link->getPartyKind(),
			'primaryParty' => ($link->getPrimaryParty() === true),
			'validFrom' => $link->getValidFrom()?->format('Y-m-d'),
			'validUntil' => $link->getValidUntil()?->format('Y-m-d'),
			'note' => $link->getNote(),
			'linkedBy' => $link->getLinkedBy(),
		];
	}//end detailsOf()

	/**
	 * Copy the contact, note, primacy, linker and validity of the snapshot onto the rebuilt row.
	 *
	 * @param ContactLink          $restored The row being rebuilt.
	 * @param array<string, mixed> $absorbed The absorbed snapshot.
	 *
	 * @return void
	 */
	private function restoreDetails(ContactLink $restored, array $absorbed): void {
		$restored->setDisplayName($this->textOrNull(value: ($absorbed['displayName'] ?? null)));
		$restored->setEmail($this->textOrNull(value: ($absorbed['email'] ?? null)));
		$restored->setNote($this->textOrNull(value: ($absorbed['note'] ?? null)));
		$restored->setPrimaryParty((($absorbed['primaryParty'] ?? false) === true));
		$restored->setLinkedBy((string)($absorbed['linkedBy'] ?? ''));
		$restored->setLinkedAt(new DateTime());
		$restored->setValidFrom($this->dateOrNull(value: ($absorbed['validFrom'] ?? null)));
		$restored->setValidUntil($this->dateOrNull(value: ($absorbed['validUntil'] ?? null)));
	}//end restoreDetails()

	/**
	 * A trimmed non-empty string, or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The text.
	 */
	private function textOrNull(mixed $value): ?string {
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
	private function intOrNull(mixed $value): ?int {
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
	private function dateOrNull(mixed $value): ?DateTime {
		$text = $this->textOrNull(value: $value);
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
