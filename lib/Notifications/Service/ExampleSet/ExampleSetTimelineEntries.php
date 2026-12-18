<?php

/**
 * OpenRegister Example Set Timeline Entries
 *
 * The timeline an example set gives its objects: a fragment's
 * `timelineEntries` part names the object, the entry's kind (a declared
 * timeline kind), its message, when, and optionally the person who wrote it
 * (none is the system), its fields and visibility. Each row becomes one
 * timeline entry at that moment, its fields checked against the kind's declaration,
 * and marked with the source `example-set:<app>/<key>` so a second install
 * finds it and writes nothing. Remove deletes the entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\ExampleSet;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TimelineSeedInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\TrustedObjectReadInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRow;
use Psr\Container\ContainerInterface;
use Throwable;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows;

/**
 * Checks, writes, proves and deletes the timeline entries of an example set.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
 */
class ExampleSetTimelineEntries extends ExampleSetEngineRows implements ExampleSetTimelineRowsInterface {

	/**
	 * The entry fields a fragment may set.
	 */
	public const FIELDS = ['object', 'kind', 'message', 'author', 'at', 'fields', 'visibility'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the timeline seeds and the object finder.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * This writer, as the engine drives it.
	 *
	 * @return ExampleSetEngineRows
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function rows(): ExampleSetEngineRows {
		return $this;
	}//end rows()

	/**
	 * The fragment and record part entries live in.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function part(): string {
		return 'timelineEntries';
	}//end part()

	/**
	 * What one row is called in messages.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function noun(): string {
		return 'timeline entry';
	}//end noun()

	/**
	 * Why a row cannot be written, '' when it can.
	 *
	 * @param array<string, mixed> $data  The row's fields, placeholders filled.
	 * @param array<int, string>   $users The accounts the set creates or adopts.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function refusal(array $data, array $users): string {
		$fields = $this->fieldsRefusal(data: $data);
		if ($fields !== '') {
			return $fields;
		}

		$shape = $this->shapeRefusal(data: $data, users: $users);
		if ($shape !== '') {
			return $shape;
		}

		return $this->momentRefusal(data: $data);
	}//end refusal()

	/**
	 * Why the row's field names cannot be written, '' when they can: an unknown field, or a required one missing.
	 *
	 * @param array<string, mixed> $data The row's fields.
	 *
	 * @return string
	 */
	private function fieldsRefusal(array $data): string {
		$unknown = array_diff(array_keys($data), self::FIELDS);
		if ($unknown !== []) {
			return 'field "'.implode('", "', $unknown).'" is not a timeline entry field a set may write';
		}

		$required = ['object' => 'the object it is on', 'kind' => 'a kind', 'message' => 'a message', 'at' => 'a moment'];
		foreach ($required as $field => $what) {
			if (is_string($data[$field] ?? null) === false || trim($data[$field]) === '') {
				return 'a timeline entry needs '.$what.' ('.$field.')';
			}
		}

		return '';
	}//end fieldsRefusal()

	/**
	 * Why the row's moment cannot be written, '' when it can.
	 *
	 * @param array<string, mixed> $data The row's fields.
	 *
	 * @return string
	 */
	private function momentRefusal(array $data): string {
		try {
			new DateTime((string) $data['at']);
		} catch (Throwable) {
			return 'at "'.(string) $data['at'].'" is not a date and time';
		}

		return '';
	}//end momentRefusal()

	/**
	 * Why the author or the fields cannot be written, '' when they can.
	 *
	 * @param array<string, mixed> $data  The row's fields.
	 * @param array<int, string>   $users The accounts the set creates or adopts.
	 *
	 * @return string
	 */
	private function shapeRefusal(array $data, array $users): string {
		if (isset($data['author']) === true && in_array((string) $data['author'], $users, true) === false) {
			return '"'.(string) $data['author'].'" is not an account the set creates or adopts';
		}

		if (isset($data['fields']) === true && is_array($data['fields']) === false) {
			return 'fields is an object';
		}

		return '';
	}//end shapeRefusal()

	/**
	 * Write one entry by the named person, or find the one an earlier install wrote.
	 *
	 * @param ExampleSetRow $row The row: its app, its key in the fragment and its filled fields.
	 *
	 * @return array{error: string, entry: array{uuid: string, object: string}|null} The record entry, or why the
	 *                                                                                write failed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function write(ExampleSetRow $row): array {
		$objectUuid = (string) $row->data['object'];
		$object     = $this->container->get(TrustedObjectReadInterface::class)->findUnscoped(uuid: $objectUuid);
		if ($object === null) {
			return ['error' => 'no object "'.$objectUuid.'" to give the entry', 'entry' => null];
		}

		return $this->writeOnObject(row: $row, object: $object);
	}//end write()

	/**
	 * Find the entry an earlier install wrote for the row, or write it on the object.
	 *
	 * @param ExampleSetRow $row    The row.
	 * @param ObjectEntity  $object The object the entry is on.
	 *
	 * @return array{error: string, entry: array{uuid: string, object: string}|null} The record entry, or why the
	 *                                                                                write failed.
	 */
	private function writeOnObject(ExampleSetRow $row, ObjectEntity $object): array {
		try {
			$uuid = $this->seeds()->seed(data: ($row->data + ['source' => $this->sourceOf(row: $row)]), object: $object);
		} catch (Throwable $e) {
			return ['error' => $e->getMessage(), 'entry' => null];
		}

		return ['error' => '', 'entry' => ['uuid' => $uuid, 'object' => (string) $row->data['object']]];
	}//end writeOnObject()

	/**
	 * The raw source an entry of this row carries, so a later install finds it.
	 *
	 * @param ExampleSetRow $row The row.
	 *
	 * @return string `example-set:<app>/<key>`.
	 */
	private function sourceOf(ExampleSetRow $row): string {
		return 'example-set:'.$row->app.'/'.$row->key;
	}//end sourceOf()

	/**
	 * Whether a written entry is gone.
	 *
	 * @param array<string, mixed> $entry The record entry.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function lost(array $entry): bool {
		try {
			return $this->seeds()->isSeeded(uuid: (string) $entry['uuid']) === false;
		} catch (Throwable) {
			return true;
		}
	}//end lost()

	/**
	 * Delete the entry the set wrote.
	 *
	 * @param array<string, mixed> $entry The record entry.
	 *
	 * @return string `removed` or `failed`.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-give-its-objects-timeline-entries-by-named-people
	 */
	#[\Override]
	public function revert(array $entry): string {
		try {
			$this->seeds()->unseed(uuid: (string) $entry['uuid']);
		} catch (Throwable) {
			return 'failed';
		}

		return 'removed';
	}//end revert()

	/**
	 * The Notifications area's timeline seeds.
	 *
	 * @return TimelineSeedInterface
	 */
	private function seeds(): TimelineSeedInterface {
		return $this->container->get(TimelineSeedInterface::class);
	}//end seeds()
}//end class
