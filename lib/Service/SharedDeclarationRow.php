<?php

/**
 * SharedDeclarationRow — one database row read as a shared-master-data declaration.
 *
 * A row declares a share when it has a holder organisation and a `shared_with`
 * list naming at least one other organisation. Anything else in the list is
 * noise and dropped, and the holder naming itself declares nothing. Split out
 * of SharedMasterDataService, which reads the rows and answers who may read
 * or write them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Reads a shared-master-data declaration out of a row.
 */
final class SharedDeclarationRow {

	/**
	 * Turn one database row into a declaration, or into null when it declares nothing.
	 *
	 * @param array<string, mixed> $row The raw row.
	 *
	 * @return array{id: int, holder: string, consumers: array<int, string>, title: ?string}|null The declaration.
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md
	 */
	public function parse(array $row): ?array {
		$holder = $this->holderOf(row: $row);
		$consumers = $this->consumersOf(row: $row, holder: $holder);
		if ($consumers === []) {
			return null;
		}

		return [
			'id' => (int)($row['id'] ?? 0),
			'holder' => $holder,
			'consumers' => $consumers,
			'title' => $this->titleOf(row: $row),
		];

	}//end parse()

	/**
	 * The organisation a row belongs to.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string|null Null when the row has no holder.
	 */
	private function holderOf(array $row): ?string {
		$holder = ($row['organisation'] ?? null);
		if (is_string($holder) === false || $holder === '') {
			return null;
		}

		return $holder;
	}//end holderOf()

	/**
	 * The organisations a row is shared with.
	 *
	 * A row with no holder is not shared BY anyone, so it cannot be
	 * shared WITH anyone either. Treating it as shared would make an
	 * org-less legacy row readable across every tenant at once.
	 *
	 * @param array<string, mixed> $row    The row.
	 * @param string|null          $holder The organisation the row belongs to.
	 *
	 * @return array<int, string> The consumers, none for a row without a holder.
	 */
	private function consumersOf(array $row, ?string $holder): array {
		if ($holder === null) {
			return [];
		}

		return $this->parseConsumers(raw: ($row['shared_with'] ?? null), holder: $holder);
	}//end consumersOf()

	/**
	 * The row's title, when it is a string.
	 *
	 * @param array<string, mixed> $row The raw row.
	 *
	 * @return string|null The title.
	 */
	private function titleOf(array $row): ?string {
		$title = ($row['title'] ?? null);
		if (is_string($title) === false) {
			return null;
		}

		return $title;

	}//end titleOf()

	/**
	 * Read the consumer list out of one raw `shared_with` value.
	 *
	 * Everything that is not a non-empty string is dropped rather than
	 * rejected: a declaration is a list of organisation UUIDs, and anything
	 * else in it is noise somebody wrote by hand. The HOLDER is dropped too,
	 * because a row that names its own holder as a consumer declares nothing,
	 * and reading it literally would refuse the holder's own writes. That is
	 * the feature locking out the only organisation entitled to change the
	 * data.
	 *
	 * @param mixed $raw The raw column value.
	 * @param string $holder The holding organisation UUID.
	 *
	 * @return array<int, string> The consumer UUIDs, deduplicated.
	 */
	private function parseConsumers(mixed $raw, string $holder): array {
		if (is_string($raw) === false || trim($raw) === '') {
			return [];
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return array_values(array_unique($this->consumerUuids(decoded: $decoded, holder: $holder)));

	}//end parseConsumers()

	/**
	 * The non-empty string entries of a decoded consumer list, other than the holder.
	 *
	 * @param array  $decoded The decoded `shared_with` value.
	 * @param string $holder  The holding organisation UUID.
	 *
	 * @return array<int, string> The consumer UUIDs, in order, duplicates kept.
	 */
	private function consumerUuids(array $decoded, string $holder): array {
		$consumers = [];
		foreach ($decoded as $consumer) {
			if (is_string($consumer) === true && $consumer !== '' && $consumer !== $holder) {
				$consumers[] = $consumer;
			}
		}

		return $consumers;

	}//end consumerUuids()
}//end class
