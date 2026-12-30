<?php

/**
 * When a reader last saw an object and each of its sub-resources.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use DateTime;

/**
 * The object's own seen moment and the stored per-sub-resource moments of one read state row.
 *
 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
 */
final class SeenMoments {

	/**
	 * Constructor.
	 *
	 * @param DateTime|null        $object When the reader last saw the object, or null when never.
	 * @param array<string, mixed> $sub    Per sub-resource, the moment the reader last saw it.
	 */
	public function __construct(
		public readonly ?DateTime $object,
		public readonly array $sub=[],
	) {
	}//end __construct()

	/**
	 * The moment one sub-resource was last seen.
	 *
	 * Falls back to the object's own seen moment, so opening a case before its
	 * messages tab existed does not badge every historical message.
	 *
	 * @param string $name The sub-resource name.
	 *
	 * @return DateTime|null The moment, or null when it was never seen.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	public function of(string $name): ?DateTime {
		$stamp = ($this->sub[$name] ?? null);
		if (is_string($stamp) === true && $stamp !== '') {
			try {
				return new DateTime($stamp);
			} catch (\Throwable $e) {
				// A stamp that will not parse is never seen: it badges rather than hides, where the
				// alternative is a silently empty badge on a row nobody can explain.
				return null;
			}
		}

		return $this->object;
	}//end of()
}//end class
