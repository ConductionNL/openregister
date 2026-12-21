<?php

/**
 * OpenRegister URN move trail
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface;
use OCA\OpenRegister\Service\Object\MoveObject;
use Psr\Log\LoggerInterface;

/**
 * Where a record lives now that it moved away from the address its URN names,
 * read from the `moved` entries on its audit trail.
 *
 * @spec openspec/specs/urn-resource-addressing/spec.md#requirement-a-record-keeps-its-urn-when-it-moves-to-another-register-or-schema
 */
final class UrnMoveTrail
{

	/**
	 * How many `moved` entries a resolution reads, newest first.
	 */
	private const MOVES_READ = 50;

	/**
	 * Build the move trail reader.
	 *
	 * @param AuditHistoryInterface $trail  The audit trail the moves are recorded on.
	 * @param LoggerInterface       $logger Logs a lookup that failed.
	 */
	public function __construct(
		private readonly AuditHistoryInterface $trail,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Where a record that moved away from an address lives now: the target
	 * of its newest `moved` entry, when any of its `moved` entries left from
	 * that address; null when it never moved from there.
	 *
	 * @param string                                  $uuid The record.
	 * @param array{register: string, schema: string} $from The register and schema ids of the address the URN names.
	 *
	 * @return array{register: string, schema: string}|null The ids of its current address.
	 *
	 * @spec openspec/specs/urn-resource-addressing/spec.md#requirement-a-record-keeps-its-urn-when-it-moves-to-another-register-or-schema
	 */
	public function movedTo(string $uuid, array $from): ?array {
		$entries = $this->moveEntries(uuid: $uuid);
		if ($entries === null || $this->movedFrom(entries: $entries, from: $from) === false) {
			return null;
		}

		// Newest first: the first entry's target is where the record lives now.
		$current = ($entries[0] ?? null)?->getChanged()['to'] ?? null;
		if (is_array($current) === false) {
			return null;
		}

		return ['register' => (string)($current['register'] ?? ''), 'schema' => (string)($current['schema'] ?? '')];
	}//end movedTo()

	/**
	 * A record's newest `moved` trail entries, newest first.
	 *
	 * @param string $uuid The record.
	 *
	 * @return array|null The entries, or null (logged) when the lookup failed.
	 */
	private function moveEntries(string $uuid): ?array {
		try {
			return $this->trail->findObjectActions(
				objectUuid: $uuid,
				options: new ActionLookupOptions(actions: [MoveObject::ACTION], limit: self::MOVES_READ)
			);
		} catch (\Throwable $e) {
			$this->logger->debug('[UrnService] moved lookup failed for "' . $uuid . '": ' . $e->getMessage());
			return null;
		}
	}//end moveEntries()

	/**
	 * Whether any `moved` entry left from the given address.
	 *
	 * @param array                                   $entries The `moved` entries.
	 * @param array{register: string, schema: string} $from    The register and schema ids of the address.
	 *
	 * @return bool
	 */
	private function movedFrom(array $entries, array $from): bool {
		foreach ($entries as $entry) {
			if ($this->sameAddress(address: ($entry->getChanged()['from'] ?? null), from: $from) === true) {
				return true;
			}
		}

		return false;
	}//end movedFrom()

	/**
	 * Whether a trail entry's address is the given register and schema.
	 *
	 * @param mixed                                   $address The entry's `from` value.
	 * @param array{register: string, schema: string} $from    The register and schema ids.
	 *
	 * @return bool
	 */
	private function sameAddress(mixed $address, array $from): bool {
		return is_array($address) === true
			&& (string)($address['register'] ?? '') === $from['register']
			&& (string)($address['schema'] ?? '') === $from['schema'];
	}//end sameAddress()
}//end class
