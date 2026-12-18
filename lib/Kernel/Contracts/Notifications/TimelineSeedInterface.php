<?php
/**
 * TimelineSeedInterface: writes, proves and removes a seeded timeline entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * A timeline entry another area seeds on an object (an example set's entries),
 * without naming the Notifications area's entry or mapper.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
 */
interface TimelineSeedInterface {

	/**
	 * Write the entry on the object, or find the one an earlier seed with the same source wrote.
	 *
	 * @param array<string, mixed> $data   The entry (`object`, `kind`, `message`, `at`, optional `author`, `fields`, `visibility`) and its `source`.
	 * @param ObjectEntity         $object The object the entry is on.
	 *
	 * @return string The entry's uuid.
	 *
	 * @throws \Throwable When the entry cannot be checked or written.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	public function seed(array $data, ObjectEntity $object): string;

	/**
	 * Whether the entry still exists.
	 *
	 * @param string $uuid The entry's uuid.
	 *
	 * @return bool
	 *
	 * @throws \Throwable When the lookup fails.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	public function isSeeded(string $uuid): bool;

	/**
	 * Delete the entry; an entry already gone counts as deleted.
	 *
	 * @param string $uuid The entry's uuid.
	 *
	 * @return bool True once the entry is gone.
	 *
	 * @throws \Throwable When the delete fails.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	public function unseed(string $uuid): bool;
}//end interface
