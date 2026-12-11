<?php
/**
 * ObjectTimelineInterface: who sees which timeline entries of an object.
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
 * The visibility of timeline entries (internal or public), the filter a reader
 * gets, and the public timeline of an object.
 *
 * The constants are literals equal to TimelineVisibilityServiceInterface's (pinned by a unit test).
 *
 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
 */
interface ObjectTimelineInterface {

	/**
	 * An entry only people who may manage the object see.
	 */
	public const INTERNAL = 'internal';

	/**
	 * An entry anyone who may read the object sees.
	 */
	public const PUBLIC_ENTRY = 'public';

	/**
	 * Normalise a stored or submitted visibility value.
	 *
	 * @param string|null $value The raw value, from a payload or from storage.
	 *
	 * @return string Either `internal` or `public`.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function normalise(?string $value): string;

	/**
	 * Whether the caller may manage (and so see internal) entries on the object.
	 *
	 * @param ObjectEntity|null $object The object the entry hangs on.
	 *
	 * @return boolean True when the caller holds `update` on the object.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function mayManage(?ObjectEntity $object): bool;

	/**
	 * The filter a reader of the object's timeline gets.
	 *
	 * @param ObjectEntity|null $object    The object whose timeline is read.
	 * @param string|null       $requested The `visibility` query parameter, when given.
	 *
	 * @return string|null `public`, `internal`, or null for the unfiltered view.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function effectiveFilter(?ObjectEntity $object, ?string $requested): ?string;

	/**
	 * Keep only the rows the filter admits.
	 *
	 * @param array<int,array<string,mixed>> $rows   Timeline rows.
	 * @param string|null                    $filter The effective filter, or null for everything.
	 *
	 * @return array<int,mixed> The admitted rows, re-indexed.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function filterRows(array $rows, ?string $filter): array;

	/**
	 * Whether an integration leaf lists timeline rows.
	 *
	 * @param string $integrationId The leaf id being listed.
	 *
	 * @return boolean True when the leaf's rows carry a timeline visibility.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function isTimelineIntegration(string $integrationId): bool;

	/**
	 * The public timeline entries of an object.
	 *
	 * @param ObjectEntity $object The object the timeline hangs on.
	 * @param integer      $limit  How many entries at most.
	 *
	 * @return array<int, array<string, mixed>> The entries, each with exactly the public timeline keys.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	public function publicEntries(ObjectEntity $object, int $limit = 50): array;
}//end interface
