<?php
/**
 * TimelineSeeds: the Notifications side of TimelineSeedInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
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

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TimelineSeedInterface;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use Symfony\Component\Uid\Uuid;

/**
 * Writes a seeded timeline entry once per source, its fields checked against its kind.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::v4 gives the entry the uuid every timeline row carries.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
 */
final class TimelineSeeds implements TimelineSeedInterface {

	/**
	 * Constructor.
	 *
	 * @param TimelineEntryMapper $entries The timeline entries.
	 * @param TimelineKindService $kinds   Checks an entry's fields against its kind.
	 */
	public function __construct(
		private readonly TimelineEntryMapper $entries,
		private readonly TimelineKindService $kinds,
	) {
	}//end __construct()

	/**
	 * Write the entry on the object, or find the one an earlier seed with the same source wrote.
	 *
	 * @param array<string, mixed> $data   The entry, with its `source`.
	 * @param ObjectEntity         $object The object the entry is on.
	 *
	 * @return string The entry's uuid.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function seed(array $data, ObjectEntity $object): string {
		$earlier = $this->earlierUuid(data: $data);
		if ($earlier !== null) {
			return $earlier;
		}

		return (string) $this->entries->insert($this->newEntry(data: $data, object: $object))->getUuid();
	}//end seed()

	/**
	 * Whether the entry still exists.
	 *
	 * @param string $uuid The entry's uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function isSeeded(string $uuid): bool {
		return $this->entries->findByUuid($uuid) !== null;
	}//end isSeeded()

	/**
	 * Delete the entry; an entry already gone counts as deleted.
	 *
	 * @param string $uuid The entry's uuid.
	 *
	 * @return bool True once the entry is gone.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function unseed(string $uuid): bool {
		$found = $this->entries->findByUuid($uuid);
		if ($found !== null) {
			$this->entries->delete($found);
		}

		return true;
	}//end unseed()

	/**
	 * The uuid of the entry an earlier seed with this source wrote on the object, if any.
	 *
	 * @param array<string, mixed> $data The entry, with its `object` and `source`.
	 *
	 * @return string|null
	 */
	private function earlierUuid(array $data): ?string {
		$source = (string) ($data['source'] ?? '');
		foreach ($this->entries->findForObject(objectUuid: (string) $data['object'], page: new ListQuery(limit: 500)) as $earlier) {
			if ($earlier->getRawSource() === $source) {
				return (string) $earlier->getUuid();
			}
		}

		return null;
	}//end earlierUuid()

	/**
	 * A new, unsaved entry, its fields checked against its kind.
	 *
	 * @param array<string, mixed> $data   The entry.
	 * @param ObjectEntity         $object The object the entry is on.
	 *
	 * @return TimelineEntry
	 */
	private function newEntry(array $data, ObjectEntity $object): TimelineEntry {
		$moment = new DateTime((string) $data['at']);
		$fields = $this->kinds->validateFields(kindSlug: (string) $data['kind'], fields: (array) ($data['fields'] ?? []));
		$entry  = $this->placedEntry(data: $data, object: $object);
		$entry->setFields($fields);
		$entry->setPinned(false);
		$entry->setRawSource((string) ($data['source'] ?? ''));
		$entry->setCreated($moment);
		$entry->setUpdated($moment);

		return $entry;
	}//end newEntry()

	/**
	 * A new entry placed on the object, with its kind, author, visibility and message.
	 *
	 * @param array<string, mixed> $data   The entry.
	 * @param ObjectEntity         $object The object the entry is on.
	 *
	 * @return TimelineEntry
	 */
	private function placedEntry(array $data, ObjectEntity $object): TimelineEntry {
		$entry = new TimelineEntry();
		$entry->setUuid((string) Uuid::v4());
		$entry->setObjectUuid((string) $data['object']);
		$entry->setRegister((string) $object->getRegister());
		$entry->setSchema((string) $object->getSchema());
		$entry->setKind((string) $data['kind']);
		$entry->setAuthor(self::author(data: $data));
		$entry->setVisibility((string) ($data['visibility'] ?? 'internal'));
		$entry->setMessage((string) $data['message']);

		return $entry;
	}//end placedEntry()

	/**
	 * The entry's author: the declared account, or null for an entry the system wrote.
	 *
	 * @param array<string, mixed> $data The entry.
	 *
	 * @return string|null
	 */
	private static function author(array $data): ?string {
		if (isset($data['author']) === false) {
			return null;
		}

		return (string) $data['author'];
	}//end author()
}//end class
