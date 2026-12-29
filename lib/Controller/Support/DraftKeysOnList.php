<?php

/**
 * OpenRegister DraftKeysOnList
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Closure;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftService;
use Throwable;

/**
 * Adds the keys of the drafts a caller may see to each row of a list, in `@self.drafts`.
 *
 * Drafts live in their own table, so a list never returns one as an object;
 * this only annotates the rows the list already returned. It never adds,
 * removes or reorders a row. The drafts of the whole page are read at once;
 * a row's live object is only loaded when one of its drafts is not the
 * caller's own, because only then does write access decide.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-never-appear-as-objects-in-lists-or-search
 */
final class DraftKeysOnList {

	/**
	 * The query parameter that asks for the annotation.
	 *
	 * @var string
	 */
	public const PARAM = '_drafts';

	/**
	 * Whether the request parameters ask for draft keys.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-never-appear-as-objects-in-lists-or-search
	 */
	public static function asked(array $params): bool {
		return filter_var(($params[self::PARAM] ?? false), FILTER_VALIDATE_BOOLEAN) === true;
	}//end asked()

	/**
	 * Loads a row's live object under the caller's access: fn (string $uuid): ?ObjectEntity.
	 *
	 * @var Closure
	 */
	private readonly Closure $load;

	/**
	 * Bind the annotation to one listing.
	 *
	 * @param DraftService $drafts The drafts.
	 * @param Schema       $schema The listed schema.
	 * @param string|null  $caller The calling user.
	 * @param callable     $load   fn (string $uuid): ?ObjectEntity, the live object under the caller's access.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-never-appear-as-objects-in-lists-or-search
	 */
	public function __construct(
		private readonly DraftService $drafts,
		private readonly Schema $schema,
		private readonly ?string $caller,
		callable $load,
	) {
		$this->load = $load(...);
	}//end __construct()

	/**
	 * The rows with `@self.drafts` set to the visible draft keys (empty when none).
	 *
	 * @param array<int|string, mixed> $results The list's rows, as rendered.
	 *
	 * @return array<int|string, mixed> The same rows in the same order.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-never-appear-as-objects-in-lists-or-search
	 */
	public function annotate(array $results): array {
		$byObject = $this->draftsByObject(results: $results);

		foreach ($results as $index => $row) {
			$uuid = self::uuidOf(row: $row);
			if ($uuid === null) {
				continue;
			}

			$keys = $this->visibleKeys(own: ($byObject[$uuid] ?? []), uuid: $uuid);
			$results[$index]['@self'] = self::selfWithDrafts(row: $row, keys: $keys);
		}

		return $results;
	}//end annotate()

	/**
	 * The drafts of the page's objects, by object uuid; none without a caller.
	 *
	 * @param array<int|string, mixed> $results The list's rows.
	 *
	 * @return array<string, array<int, DraftVersion>>
	 */
	private function draftsByObject(array $results): array {
		if ($this->caller === null) {
			return [];
		}

		$uuids = [];
		foreach ($results as $row) {
			$uuid = self::uuidOf(row: $row);
			if ($uuid !== null) {
				$uuids[] = $uuid;
			}
		}

		return $this->drafts->draftsOf(objectUuids: $uuids);
	}//end draftsByObject()

	/**
	 * A row's `@self` with its draft keys set.
	 *
	 * @param array<string, mixed> $row  The row.
	 * @param array<int, string>   $keys The visible draft keys.
	 *
	 * @return array<string, mixed>
	 */
	private static function selfWithDrafts(array $row, array $keys): array {
		$self = ($row['@self'] ?? []);
		if (is_array($self) === false) {
			$self = [];
		}

		$self['drafts'] = $keys;
		return $self;
	}//end selfWithDrafts()

	/**
	 * The keys of the drafts of one object the caller may see.
	 *
	 * @param array<int, DraftVersion> $own  The object's drafts.
	 * @param string                   $uuid The object's uuid, to load it when write access decides.
	 *
	 * @return array<int, string>
	 */
	private function visibleKeys(array $own, string $uuid): array {
		if ($own === [] || $this->caller === null) {
			return [];
		}

		$live = $this->liveWhenForeign(own: $own, uuid: $uuid);

		return array_map(
			static fn (DraftVersion $draft): string => (string)$draft->getDraftKey(),
			$this->drafts->visibleAmong(drafts: $own, object: $live, schema: $this->schema, caller: $this->caller)
		);
	}//end visibleKeys()

	/**
	 * The live object when any draft belongs to someone else, otherwise null.
	 *
	 * @param array<int, DraftVersion> $own  The object's drafts.
	 * @param string                   $uuid The object's uuid.
	 *
	 * @return ObjectEntity|null The loaded object, or null
	 */
	private function liveWhenForeign(array $own, string $uuid): ?ObjectEntity {
		foreach ($own as $draft) {
			if ($draft->getCreatedBy() !== $this->caller) {
				return self::loaded(load: $this->load, uuid: $uuid);
			}
		}

		return null;
	}//end liveWhenForeign()

	/**
	 * The live object, or null when it cannot be read.
	 *
	 * @param callable $load The loader.
	 * @param string   $uuid The uuid.
	 *
	 * @return ObjectEntity|null
	 */
	private static function loaded(callable $load, string $uuid): ?ObjectEntity {
		try {
			$object = $load($uuid);
		} catch (Throwable) {
			return null;
		}

		if ($object instanceof ObjectEntity) {
			return $object;
		}

		return null;
	}//end loaded()

	/**
	 * A rendered row's uuid, or null when it is not an object row.
	 *
	 * @param mixed $row The row.
	 *
	 * @return string|null
	 */
	private static function uuidOf(mixed $row): ?string {
		if (is_array($row) === false) {
			return null;
		}

		$uuid = ($row['@self']['id'] ?? $row['@self']['uuid'] ?? $row['id'] ?? $row['uuid'] ?? null);
		if (is_string($uuid) === false || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end uuidOf()
}//end class
