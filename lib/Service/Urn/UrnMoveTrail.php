<?php

/**
 * OpenRegister UrnMoveTrail
 *
 * Where a record lives now when its URN names an address it moved away from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Urn;

use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface;
use OCA\OpenRegister\Service\Object\MoveObject;
use Psr\Log\LoggerInterface;

/**
 * Reads a record's `moved` trail entries to follow it from the address its URN names.
 *
 * @spec openspec/specs/urn-resource-addressing/spec.md#requirement-a-record-keeps-its-urn-when-it-moves-to-another-register-or-schema
 */
final class UrnMoveTrail {

	/**
	 * How many `moved` entries of a record are read when its URN is resolved.
	 */
	private const MOVES_READ = 50;

	/**
	 * Constructor.
	 *
	 * @param AuditHistoryInterface $trail  The audit trail holding the `moved` entries.
	 * @param LoggerInterface       $logger Logs a failed lookup at debug.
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
	 * @param string                                  $uuid The record's uuid.
	 * @param array{register: string, schema: string} $from The register and schema ids the URN names.
	 *
	 * @return array{register: string, schema: string}|null The register and schema refs it lives under now.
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
	 * @param string $uuid The record's uuid.
	 *
	 * @return array<int, mixed>|null The entries, or null when the trail could not be read.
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
	 * @param array<int, mixed>                       $entries The `moved` entries.
	 * @param array{register: string, schema: string} $from    The address.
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
	 * @param mixed                                   $address The entry's address.
	 * @param array{register: string, schema: string} $from    The address compared with.
	 *
	 * @return bool
	 */
	private function sameAddress(mixed $address, array $from): bool {
		return is_array($address) === true
			&& (string)($address['register'] ?? '') === $from['register']
			&& (string)($address['schema'] ?? '') === $from['schema'];
	}//end sameAddress()

}//end class
