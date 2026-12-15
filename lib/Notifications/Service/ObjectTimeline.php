<?php
/**
 * ObjectTimeline: timeline visibility and the public timeline behind one port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Notifications\Service\Timeline\PublicTimelineInterface;
use Psr\Container\ContainerInterface;

/**
 * Hands each call, unchanged, to the timeline visibility service or the
 * public timeline.
 *
 * The public timeline is asked from the container on first use, not taken in
 * the constructor: PublicTimeline takes NoteServiceInterface, and NoteService
 * takes this port, so a constructor dependency closed a cycle
 * (NoteService -> ObjectTimeline -> PublicTimeline -> NoteService). The
 * container resolved it only after ~16 s of recursion on every request and
 * every occ call that built NoteService (since #14730).
 *
 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
 */
final class ObjectTimeline implements ObjectTimelineInterface {

	/**
	 * Constructor.
	 *
	 * @param TimelineVisibilityServiceInterface $visibility Entry visibility and the reader's filter.
	 * @param ContainerInterface                 $container  The app container, which holds the public timeline.
	 */
	public function __construct(
		private readonly TimelineVisibilityServiceInterface $visibility,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Normalise a stored or submitted visibility value.
	 *
	 * @param string|null $value The raw value.
	 *
	 * @return string Either `internal` or `public`.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function normalise(?string $value): string {
		return $this->visibility->normalise(value: $value);
	}//end normalise()

	/**
	 * Whether the caller may manage entries on the object.
	 *
	 * @param ObjectEntity|null $object The object the entry hangs on.
	 *
	 * @return boolean True when the caller holds `update` on the object.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	#[\Override]
	public function mayManage(?ObjectEntity $object): bool {
		return $this->visibility->mayManage(object: $object);
	}//end mayManage()

	/**
	 * The filter a reader of the object's timeline gets.
	 *
	 * @param ObjectEntity|null $object    The object whose timeline is read.
	 * @param string|null       $requested The requested visibility, when given.
	 *
	 * @return string|null `public`, `internal`, or null for the unfiltered view.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	#[\Override]
	public function effectiveFilter(?ObjectEntity $object, ?string $requested): ?string {
		return $this->visibility->effectiveFilter(object: $object, requested: $requested);
	}//end effectiveFilter()

	/**
	 * Keep only the rows the filter admits.
	 *
	 * @param array<int,array<string,mixed>> $rows   Timeline rows.
	 * @param string|null                    $filter The effective filter.
	 *
	 * @return array<int,mixed> The admitted rows, re-indexed.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	#[\Override]
	public function filterRows(array $rows, ?string $filter): array {
		return $this->visibility->filterRows(rows: $rows, filter: $filter);
	}//end filterRows()

	/**
	 * Whether an integration leaf lists timeline rows.
	 *
	 * @param string $integrationId The leaf id.
	 *
	 * @return boolean True when the leaf's rows carry a timeline visibility.
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	#[\Override]
	public function isTimelineIntegration(string $integrationId): bool {
		return $this->visibility->isTimelineIntegration(integrationId: $integrationId);
	}//end isTimelineIntegration()

	/**
	 * The public timeline entries of an object.
	 *
	 * @param ObjectEntity $object The object the timeline hangs on.
	 * @param integer      $limit  How many entries at most.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-never-sees-past-the-objects-own-rules-req-abl-004
	 */
	#[\Override]
	public function publicEntries(ObjectEntity $object, int $limit=50): array {
		return $this->publicTimeline()->forObject(object: $object, limit: $limit);
	}//end publicEntries()

	/**
	 * The public timeline, from the container.
	 *
	 * @return PublicTimelineInterface The container's shared public timeline.
	 *
	 * @spec exclude Container plumbing that breaks the NoteService cycle; no behaviour of its own.
	 */
	private function publicTimeline(): PublicTimelineInterface {
		return $this->container->get(PublicTimelineInterface::class);
	}//end publicTimeline()
}//end class
