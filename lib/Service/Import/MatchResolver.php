<?php

/**
 * Resolves which existing objects a source row matches.
 *
 * The conflict policy is only as honest as the key it is applied against, so
 * the key is declared rather than inferred: an import names the properties a
 * row is matched on, and this resolver returns every object that matches all
 * of them. It returns a list rather than one object on purpose, because the
 * count is what the policy decides on and a count above one is a refusal
 * (D-3), never a choice.
 *
 * The declared key `id` (or `@self.id`) matches on the object's own
 * identifier, which is the match the import path used before this change.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupFailedException;
use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds the objects a mapped row matches, by the import's declared key.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
class MatchResolver implements MatchLookupInterface {

	/**
	 * The most candidates one row's lookup returns. Three is enough to tell
	 * "none", "one" and "more than one" apart, and the refusal names what it
	 * found rather than every last duplicate.
	 *
	 * @var int
	 */
	private const CANDIDATE_CAP = 3;

	/**
	 * Key properties filtered under another name: `@self.id` is the id filter.
	 *
	 * @var array<string, string>
	 */
	private const FILTER_ALIASES = ['@self.id' => 'id'];

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService The object read path.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Normalise a declared match key into a list of property names.
	 *
	 * @param array<int, string>|string|null $matchKey The declared key.
	 *
	 * @return array<int, string> The property names, possibly empty.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public static function normaliseKey(array|string|null $matchKey): array {
		if ($matchKey === null) {
			return [];
		}

		if (is_string($matchKey) === true) {
			$matchKey = explode(',', $matchKey);
		}

		return array_values(array_unique(self::trimmedParts(parts: $matchKey)));
	}//end normaliseKey()

	/**
	 * The parts trimmed, blanks dropped, in order.
	 *
	 * @param array<int, mixed> $parts The key parts.
	 *
	 * @return array<int, string> The parts.
	 */
	private static function trimmedParts(array $parts): array {
		$trimmed = [];
		foreach ($parts as $part) {
			$part = trim((string)$part);
			if ($part !== '') {
				$trimmed[] = $part;
			}
		}

		return $trimmed;
	}//end trimmedParts()

	/**
	 * The uuids of every object the row matches.
	 *
	 * An empty key, or a row that carries no value for one of the key's
	 * properties, matches nothing: a row with a blank key is a new record,
	 * not a match against every object whose property is also blank.
	 *
	 * @param MatchQuery $query The mapped object, the declared key and the target table.
	 *
	 * @return array<int, string> The uuids the key hit, capped.
	 *
	 * @throws MatchLookupFailedException When the lookup cannot run.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function matchesOf(MatchQuery $query): array {
		if ($query->matchKey === []) {
			return [];
		}

		$filters = $this->buildFilters(query: $query);
		if ($filters === null) {
			return [];
		}

		return $this->uuidsOf(found: $this->find(filters: $filters));
	}//end matchesOf()

	/**
	 * Run one capped lookup.
	 *
	 * @param array<string, mixed> $filters The lookup's filters.
	 *
	 * @return array<int|string, mixed> The lookup's entries.
	 *
	 * @throws MatchLookupFailedException When the lookup cannot run.
	 */
	private function find(array $filters): array {
		try {
			return $this->objectService->findAll(
				config: [
					'filters' => $filters,
					'limit' => self::CANDIDATE_CAP,
				]
			);
		} catch (Throwable $exception) {
			// A lookup that cannot run is not "no match": treating it as one
			// would create a duplicate of every object in the register. It is
			// reported to the caller as a failed match so the row is refused.
			throw $this->lookupFailed(exception: $exception, filters: $filters);
		}
	}//end find()

	/**
	 * Log a lookup that could not run and say so as a failed match.
	 *
	 * @param Throwable            $exception The lookup's failure.
	 * @param array<string, mixed> $filters   The lookup's filters; only their names are logged.
	 *
	 * @return MatchLookupFailedException The failure to throw.
	 */
	private function lookupFailed(Throwable $exception, array $filters): MatchLookupFailedException {
		$this->logger->warning(
			message: '[MatchResolver] Match lookup failed: '.$exception->getMessage(),
			context: ['filters' => array_keys($filters)]
		);

		return new MatchLookupFailedException(
			message: 'The match key could not be resolved: '.$exception->getMessage(),
			code: 0,
			previous: $exception
		);
	}//end lookupFailed()

	/**
	 * The distinct uuids of the entries a lookup returned.
	 *
	 * @param array<int|string, mixed> $found The lookup's entries.
	 *
	 * @return array<int, string> The uuids, in the order found.
	 */
	private function uuidsOf(array $found): array {
		$uuids = [];
		foreach ($found as $entry) {
			$uuid = $this->readUuid(entry: $entry);
			if ($uuid !== null) {
				$uuids[] = $uuid;
			}
		}

		return array_values(array_unique($uuids));
	}//end uuidsOf()

	/**
	 * The filter set for one row's lookup, or null when the row carries no
	 * value for one of the key's properties.
	 *
	 * A row with a blank key is a new record, not a match against every
	 * object whose property is also blank, so the whole lookup is abandoned
	 * rather than run with the blank in it.
	 *
	 * @param MatchQuery $query The mapped object, the declared key and the target table.
	 *
	 * @return array<string, mixed>|null The filters, or null when the row cannot be matched.
	 */
	private function buildFilters(MatchQuery $query): ?array {
		$filters = [
			'register' => $query->table->register->getId(),
			'schema' => $query->table->schema->getId(),
		];

		foreach ($query->matchKey as $property) {
			$value = $this->readValue(object: $query->object, property: $property);

			if ($value === null || $value === '') {
				return null;
			}

			$filters[(self::FILTER_ALIASES[$property] ?? $property)] = $value;
		}

		return $filters;
	}//end buildFilters()

	/**
	 * Read one property off a mapped object, understanding the `@self` box.
	 *
	 * @param array<string, mixed> $object The mapped object.
	 * @param string $property The property name.
	 *
	 * @return string|null The value as a string, or null when absent or not scalar.
	 */
	private function readValue(array $object, string $property): ?string {
		$value = ($object[$property] ?? null);

		if (str_starts_with($property, '@self.') === true) {
			$value = ($object['@self'][substr($property, 6)] ?? null);
		}

		if ($property === 'id') {
			$value = ($object['@self']['id'] ?? $object['id'] ?? null);
		}

		if (is_scalar($value) === false) {
			return null;
		}

		return (string)$value;
	}//end readValue()

	/**
	 * Read the uuid off a rendered object.
	 *
	 * @param mixed $entry One entry as findAll returned it.
	 *
	 * @return string|null The uuid, or null when the entry carries none.
	 */
	private function readUuid(mixed $entry): ?string {
		if (is_array($entry) === false) {
			return self::readEntityUuid(entry: $entry);
		}

		$uuid = ($entry['@self']['id'] ?? $entry['uuid'] ?? $entry['id'] ?? null);

		if (is_scalar($uuid) === false) {
			return null;
		}

		return (string)$uuid;
	}//end readUuid()

	/**
	 * Read the uuid off an entry that is not an array, such as an entity.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return string|null The uuid, or null when the entry offers none.
	 */
	private static function readEntityUuid(mixed $entry): ?string {
		if (is_object($entry) === true && method_exists($entry, 'getUuid') === true) {
			return $entry->getUuid();
		}

		return null;
	}//end readEntityUuid()
}//end class
