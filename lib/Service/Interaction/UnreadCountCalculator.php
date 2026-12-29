<?php

/**
 * The tab badges: how much of each sub-resource arrived after you last looked.
 *
 * Split out of the read state service, which owns the permission rule and the writes.
 * Counting is a different job: it reads an object's body and its files and
 * answers a number per sub-resource, and it needs no session and no write path.
 * Keeping it here is what lets the service stay about who may do what.
 *
 * The caller resolves the read-state row and hands it in, so this class never
 * decides whose counts it is producing. That is deliberate: a counter that
 * could pick a user could badge one person's tabs with another's news.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/object-read-state/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UnreadCountsInterface;
use Psr\Log\LoggerInterface;

/**
 * Count what is unread per sub-resource, for one already-resolved reader.
 */
class UnreadCountCalculator implements UnreadCountsInterface {

	/**
	 * Constructor.
	 *
	 * @param SubstantiveChangeEvaluator $evaluator Declares an object's sub-resources.
	 * @param ObjectFileRecordsInterface $fileMapper Counts an object's files for the files badge.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly SubstantiveChangeEvaluator $evaluator,
		private readonly ObjectFileRecordsInterface $fileMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * How many entries of each sub-resource are unread for one reader.
	 *
	 * One map, from one read state row plus the object's own body, so a page
	 * renders every tab badge without a call per tab. A sub-resource the schema
	 * does not declare is absent from the map rather than zero, because "no
	 * badge" and "a badge reading nought" are different claims.
	 *
	 * @param ObjectEntity         $object     The object being rendered.
	 * @param DateTime|null        $lastSeenAt When the reader last saw the object, or null when never.
	 * @param array<string, mixed> $subSeen    Per sub-resource, the moment the reader last saw it.
	 *
	 * @return array<string, int> Sub-resource name to its unread count.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	#[\Override]
	public function countsFor(ObjectEntity $object, ?DateTime $lastSeenAt, array $subSeen=[]): array {
		$counts = [];
		foreach ($this->evaluator->subResources(object: $object) as $name => $descriptor) {
			$window        = new SubResourceWindow(descriptor: $descriptor, since: $this->seenMoment(name: $name, lastSeenAt: $lastSeenAt, subSeen: $subSeen));
			$counts[$name] = $this->countSince(object: $object, window: $window);
		}

		return $counts;

	}//end countsFor()

	/**
	 * The moment one sub-resource was last seen.
	 *
	 * Falls back to the object's own seen moment, so opening a case before its
	 * messages tab existed does not badge every historical message.
	 *
	 * @param string               $name       The sub-resource name.
	 * @param DateTime|null        $lastSeenAt When the reader last saw the object, or null when never.
	 * @param array<string, mixed> $subSeen    The stored per-sub-resource moments; they come first.
	 *
	 * @return DateTime|null The moment, or null when the object was never seen.
	 */
	private function seenMoment(string $name, ?DateTime $lastSeenAt, array $subSeen): DateTime|null {
		$stamp = ($subSeen[$name] ?? null);
		if (is_string($stamp) === true && $stamp !== '') {
			try {
				return new DateTime($stamp);
			} catch (\Throwable $e) {
				// A stamp that will not parse is never seen: it badges rather than hides, where the
				// alternative is a silently empty badge on a row nobody can explain.
				return null;
			}
		}

		return $lastSeenAt;

	}//end seenMoment()

	/**
	 * How many entries of one sub-resource arrived after a moment.
	 *
	 * @param ObjectEntity      $object The object.
	 * @param SubResourceWindow $window The sub-resource and its seen moment.
	 *
	 * @return integer The unread count.
	 */
	private function countSince(ObjectEntity $object, SubResourceWindow $window): int {
		if (($window->descriptor['kind'] ?? '') === SubstantiveChangeEvaluator::FILES) {
			return $this->countFilesSince(object: $object, since: $window->since);
		}

		return $this->countEntriesSince(entries: $this->entriesOf(object: $object, window: $window), window: $window);

	}//end countSince()

	/**
	 * The entries of a property sub-resource, [] when the body or the property is no array.
	 *
	 * @param ObjectEntity      $object The object.
	 * @param SubResourceWindow $window The sub-resource and its seen moment.
	 *
	 * @return array<mixed> The entries.
	 */
	private function entriesOf(ObjectEntity $object, SubResourceWindow $window): array {
		$body = $object->getObject();

		$entries = ($body[$window->descriptor['property'] ?? ''] ?? null);
		if (is_array($entries) === false) {
			return [];
		}

		return $entries;

	}//end entriesOf()

	/**
	 * How many entries of a property sub-resource carry a moment after the seen one.
	 *
	 * @param array<mixed>      $entries The sub-resource's entries.
	 * @param SubResourceWindow $window  The sub-resource and its seen moment.
	 *
	 * @return integer The unread count.
	 */
	private function countEntriesSince(array $entries, SubResourceWindow $window): int {
		$field = (string)($window->descriptor['dateField'] ?? '');
		$count = 0;
		foreach ($entries as $entry) {
			if (is_array($entry) === true && $this->isAfter(value: ($entry[$field] ?? null), since: $window->since) === true) {
				$count++;
			}
		}

		return $count;

	}//end countEntriesSince()

	/**
	 * How many of the object's files changed after a moment.
	 *
	 * @param ObjectEntity $object The object.
	 * @param DateTime|null $since The seen moment, or null when never seen.
	 *
	 * @return integer The unread file count.
	 */
	private function countFilesSince(ObjectEntity $object, ?DateTime $since): int {
		$files = $this->filesOf(object: $object);
		if ($files === null) {
			return 0;
		}

		return $this->countChangedSince(files: $files, since: $since);

	}//end countFilesSince()

	/**
	 * The object's files, or null when its folder cannot be read.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array|null The files.
	 */
	private function filesOf(ObjectEntity $object): ?array {
		try {
			return $this->fileMapper->getFilesForObject(object: $object);
		} catch (\Throwable $e) {
			// A folder lookup must never take out an object read. An absent
			// count reads as nought, which under-badges rather than failing.
			$this->logger->debug(
				sprintf('[UnreadCountCalculator] file count skipped for %s: %s', (string)$object->getUuid(), $e->getMessage())
			);
			return null;
		}
	}//end filesOf()

	/**
	 * How many of the files changed after the moment.
	 *
	 * @param array         $files The files.
	 * @param DateTime|null $since The moment, or null for ever.
	 *
	 * @return integer The count.
	 */
	private function countChangedSince(array $files, ?DateTime $since): int {
		$count = 0;
		foreach ($files as $file) {
			if (is_array($file) === false) {
				continue;
			}

			if ($this->isAfter(value: ($file['mtime'] ?? null), since: $since) === true) {
				$count++;
			}
		}

		return $count;
	}//end countChangedSince()

	/**
	 * Whether a stored moment is later than the seen moment.
	 *
	 * Accepts the two shapes the sources actually carry: an ISO string on an
	 * object property, and a unix timestamp on a filecache row.
	 *
	 * @param mixed $value The entry's moment.
	 * @param DateTime|null $since The seen moment, or null when never seen.
	 *
	 * @return boolean True when the entry is newer than the seen moment.
	 */
	private function isAfter(mixed $value, ?DateTime $since): bool {
		$moment = $this->toMoment(value: $value);
		if ($moment === null) {
			return false;
		}

		if ($since === null) {
			// Never seen: every entry that carries a moment at all is new.
			return true;
		}

		return $moment > $since;

	}//end isAfter()

	/**
	 * Read a stored moment in either shape the sources carry.
	 *
	 * An object property holds an ISO string; a filecache row holds a unix
	 * timestamp. Anything that will not parse is null, which the caller reads
	 * as "not newer" and so under-badges rather than badging on a guess.
	 *
	 * @param mixed $value The entry's moment.
	 *
	 * @return DateTime|null The moment, or null when there is not one.
	 */
	private function toMoment(mixed $value): ?DateTime {
		if ($value === null || $value === '') {
			return null;
		}

		if (self::isTimestamp(value: $value) === true) {
			return (new DateTime())->setTimestamp((int)$value);
		}

		return self::parsed(value: $value);
	}//end toMoment()

	/**
	 * Whether a stored moment is a unix timestamp: an integer or a string of digits.
	 *
	 * @param mixed $value The entry's moment.
	 *
	 * @return bool
	 */
	private static function isTimestamp(mixed $value): bool {
		return is_int($value) === true || (is_string($value) === true && ctype_digit($value) === true);
	}//end isTimestamp()

	/**
	 * An ISO or other date string as a moment, null when it is not a string or does not parse.
	 *
	 * @param mixed $value The entry's moment.
	 *
	 * @return DateTime|null
	 */
	private static function parsed(mixed $value): ?DateTime {
		if (is_string($value) === false) {
			return null;
		}

		try {
			return new DateTime($value);
		} catch (\Throwable $e) {
			return null;
		}
	}//end parsed()

}//end class
