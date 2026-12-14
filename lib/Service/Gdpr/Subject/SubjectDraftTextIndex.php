<?php

/**
 * SubjectDraftTextIndex — finds a data subject in drafts by their text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Subject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Subject;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Gdpr\SubjectQuery;
use Psr\Log\LoggerInterface;

/**
 * The third discovery source, for drafts only.
 *
 * The entity index is filled by the detector when an object is created or
 * updated, and a draft holds those listeners until it leaves draft: a name or
 * an e-mail address typed into a half-filled form is never indexed. This pass
 * reads the drafts of every schema table, scoped like any list, and keeps the
 * ones holding the subject in a text value (openregister#4708).
 *
 * The match is decided here, not by the database: `exact` asks for the subject
 * as a whole word in a value, `ilike` for any substring, both case-insensitive.
 * The values that hold the subject are handed back as the hit's matched
 * values, so an erasure scrubs exactly those.
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-data-subject-request-also-finds-the-subject-in-drafts
 */
class SubjectDraftTextIndex {

	/**
	 * How many drafts one schema table reads.
	 *
	 * @var int
	 */
	private const DRAFT_LIMIT = 1000;

	/**
	 * The category the matched values carry, so a reader can tell them from detector hits.
	 *
	 * @var string
	 */
	public const CATEGORY = 'draft';

	/**
	 * The `_drafts` value that asks a list for drafts alone (`DraftListLens::ONLY`).
	 *
	 * The lens reads `true` as drafts alone; the word `only` is not one it knows,
	 * so it read as the work list, which for an owner or admin is every row.
	 *
	 * @var string
	 */
	private const DRAFTS_ONLY = 'true';

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface      $schemas   Every schema, to read the drafts of.
	 * @param RegisterMapperInterface    $registers The registers each schema lives in.
	 * @param SubjectDeclaredFieldIndex  $objects   The object search, RBAC and tenant scoped, through the declared-field pass.
	 * @param LoggerInterface            $logger    Logger.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly RegisterMapperInterface $registers,
		private readonly SubjectDeclaredFieldIndex $objects,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The drafts holding the subject in a text value, grouped by object.
	 *
	 * @param SubjectQuery $query        The subject value and match mode.
	 * @param bool         $rbac         Apply RBAC.
	 * @param bool         $multitenancy Apply tenant scoping.
	 *
	 * @return array<string, array{object_id: int, object_uuid: string, gdprEntities: list<array<string, string>>}> Per object, the matched values.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-data-subject-request-also-finds-the-subject-in-drafts
	 */
	public function discover(SubjectQuery $query, bool $rbac = true, bool $multitenancy = true): array {
		$subject = mb_strtolower(trim($query->subjectId));
		if ($subject === '') {
			return [];
		}

		$grouped = [];
		foreach ($this->allDrafts(scope: [$rbac, $multitenancy]) as $object) {
			$key = self::groupKey(object: $object);
			$row = self::rowOf(object: $object, query: $query);
			if ($key !== null && $row !== null) {
				$grouped[$key] = $row;
			}
		}

		return $grouped;

	}//end discover()

	/**
	 * One draft's matched values as its discovery row, or null when nothing in it matches.
	 *
	 * @param ObjectEntity $object The draft.
	 * @param SubjectQuery $query  The subject, the match mode and the entity type.
	 *
	 * @return array{object_id: int, object_uuid: string, gdprEntities: list<array<string, string>>}|null The row.
	 */
	private static function rowOf(ObjectEntity $object, SubjectQuery $query): ?array {
		$subject = mb_strtolower(trim($query->subjectId));
		$values  = self::matchedValues(data: (array)$object->getObject(), subject: $subject, wholeWord: $query->mode !== 'ilike');
		if ($values === []) {
			return null;
		}

		return [
			'object_id' => (int)($object->getId() ?? 0),
			'object_uuid' => (string)($object->getUuid() ?? ''),
			'gdprEntities' => self::entities(values: $values, type: (string)($query->type ?? 'text')),
		];
	}//end rowOf()

	/**
	 * The matched values as entity rows of the draft category.
	 *
	 * @param list<string> $values The matched values.
	 * @param string       $type   The entity type.
	 *
	 * @return list<array<string, string>> The rows.
	 */
	private static function entities(array $values, string $type): array {
		return array_map(
			static fn (string $value): array => [
				'type' => $type,
				'value' => $value,
				'category' => self::CATEGORY,
				'detectedAt' => '',
			],
			$values
		);
	}//end entities()

	/**
	 * The drafts of every register and schema the caller may read, table by table.
	 *
	 * @param array{0: bool, 1: bool} $scope RBAC and tenant scoping.
	 *
	 * @return iterable<ObjectEntity>
	 */
	private function allDrafts(array $scope): iterable {
		foreach ($this->tables() as $table) {
			yield from $this->drafts(table: $table, scope: $scope);
		}

	}//end allDrafts()

	/**
	 * Every register and schema pair; none when they cannot be read.
	 *
	 * @return list<array{register: int, schema: int}>
	 */
	private function tables(): array {
		$tables = [];
		foreach ($this->allSchemas() as $schema) {
			$schemaId = (int)($schema->getId() ?? 0);
			if ($schemaId <= 0) {
				continue;
			}

			foreach ($this->registerIdsOf(schemaId: $schemaId) as $registerId) {
				$tables[] = ['register' => (int)$registerId, 'schema' => $schemaId];
			}
		}

		return $tables;

	}//end tables()

	/**
	 * Every schema, unscoped; none when they cannot be read.
	 *
	 * @return array<int, mixed> The schemas.
	 */
	private function allSchemas(): array {
		try {
			return $this->schemas->findAll(_rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->warning(message: '[DSR] Schemas for the draft pass could not be read', context: ['error' => $e::class]);
			return [];
		}

	}//end allSchemas()

	/**
	 * The registers a schema lives in; none when they cannot be read.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return int[] The register ids.
	 */
	private function registerIdsOf(int $schemaId): array {
		try {
			return $this->registers->getAllRegisterIdsWithSchema(schemaId: $schemaId);
		} catch (\Throwable $e) {
			$this->logger->warning(message: '[DSR] Registers of a schema could not be read', context: ['schema' => $schemaId, 'error' => $e::class]);
			return [];
		}

	}//end registerIdsOf()

	/**
	 * The drafts in one register and schema the caller may read; none on failure.
	 *
	 * @param array{register: int, schema: int} $table The register and schema.
	 * @param array{0: bool, 1: bool}           $scope RBAC and tenant scoping.
	 *
	 * @return list<ObjectEntity>
	 */
	private function drafts(array $table, array $scope): array {
		$found = $this->searchDrafts(table: $table, scope: $scope);
		if (is_array($found) === false) {
			return [];
		}

		return array_values(array_filter($found, static fn ($object): bool => $object instanceof ObjectEntity));

	}//end drafts()

	/**
	 * The raw draft search of one register and schema; an empty list on failure.
	 *
	 * @param array{register: int, schema: int} $table The register and schema.
	 * @param array{0: bool, 1: bool}           $scope RBAC and tenant scoping.
	 *
	 * @return mixed What the search answered.
	 */
	private function searchDrafts(array $table, array $scope): mixed {
		try {
			return $this->objects->searchObjects(
				query: ['@self' => $table, '_limit' => self::DRAFT_LIMIT, '_drafts' => self::DRAFTS_ONLY],
				rbac: $scope[0],
				multitenancy: $scope[1]
			);
		} catch (\Throwable $e) {
			// No subject in the context: the app log is no place for personal data.
			$this->logger->warning(
				message: '[DSR] Draft search failed',
				context: ['schema' => $table['schema'], 'register' => $table['register'], 'error' => $e::class]
			);
			return [];
		}

	}//end searchDrafts()

	/**
	 * The text values of a payload that hold the subject, each once.
	 *
	 * @param array<mixed> $data      The payload (or a part of it).
	 * @param string       $subject   The lower-cased subject.
	 * @param bool         $wholeWord Whether the subject must stand as a whole word.
	 *
	 * @return list<string>
	 */
	private static function matchedValues(array $data, string $subject, bool $wholeWord): array {
		$values = [];
		array_walk_recursive(
			$data,
			static function ($value) use (&$values, $subject, $wholeWord): void {
				if (is_string($value) === true && self::holds(value: $value, subject: $subject, wholeWord: $wholeWord) === true) {
					$values[] = $value;
				}
			}
		);

		return array_values(array_unique($values));

	}//end matchedValues()

	/**
	 * Whether a text value holds the subject.
	 *
	 * A whole word is the subject with no letter or digit right before or after
	 * it, so `jan` does not match `Janssen` but `jan@example.nl` matches the
	 * address in `Bel jan@example.nl terug`.
	 *
	 * @param string $value     The text value.
	 * @param string $subject   The lower-cased subject.
	 * @param bool   $wholeWord Whether the subject must stand as a whole word.
	 *
	 * @return bool
	 */
	private static function holds(string $value, string $subject, bool $wholeWord): bool {
		$lower = mb_strtolower($value);
		if (str_contains($lower, $subject) === false) {
			return false;
		}

		if ($wholeWord === false) {
			return true;
		}

		return preg_match('/(?<![\p{L}\p{N}])' . preg_quote($subject, '/') . '(?![\p{L}\p{N}])/u', $lower) === 1;

	}//end holds()

	/**
	 * The grouping key of an object: its uuid, else its id, else none.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null `uuid:<uuid>`, `id:<id>`, or null.
	 */
	private static function groupKey(ObjectEntity $object): ?string {
		$uuid = (string)($object->getUuid() ?? '');
		if ($uuid !== '') {
			return 'uuid:' . $uuid;
		}

		$id = (int)($object->getId() ?? 0);
		if ($id > 0) {
			return 'id:' . $id;
		}

		return null;

	}//end groupKey()
}//end class
