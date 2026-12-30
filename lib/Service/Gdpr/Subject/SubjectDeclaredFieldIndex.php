<?php

/**
 * SubjectDeclaredFieldIndex — finds a data subject's objects through the
 * fields their schema declares as the subject's id.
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

use OCA\OpenRegister\Db\MagicMapper\MagicObjectSearchInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Gdpr\ProcessingAnnotationReader;
use OCA\OpenRegister\Service\Gdpr\SubjectQuery;
use Psr\Log\LoggerInterface;

/**
 * The second discovery source beside {@see SubjectEntityIndex}.
 *
 * The entity index holds what the detector recognised in text; an internal id
 * such as a learner uuid is never detected. A schema that keys its records on
 * such an id declares it under `x-openregister-processing.subjectIdFields`,
 * and this source searches exactly those fields, exactly: an `ilike` match on
 * an id would find other people's records.
 *
 * @spec openspec/changes/dsar-finds-records-by-declared-subject-id/specs/gdpr-data-subject-rights/spec.md
 */
class SubjectDeclaredFieldIndex {

	/**
	 * How many objects one field search reads.
	 *
	 * @var int
	 */
	private const SEARCH_LIMIT = 1000;

	/**
	 * The draft lens every search asks for: drafts too (`DraftListLens::ANY`).
	 *
	 * A draft holds half-filled form input and its creation listeners are held
	 * until it leaves draft, so the entity index never sees it; a list leaves
	 * other people's drafts out by default. A data-subject request must still
	 * find it (openregister#4708). RBAC and tenant scoping apply unchanged.
	 *
	 * @var string
	 */
	private const DRAFTS_TOO = 'any';

	/**
	 * The reader of the processing dialect; stateless, so the index builds its own.
	 *
	 * @var ProcessingAnnotationReader
	 */
	private readonly ProcessingAnnotationReader $reader;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface      $schemas   The schemas, read for their declared subject id fields.
	 * @param RegisterMapperInterface    $registers The registers each schema lives in.
	 * @param MagicObjectSearchInterface $objects   The object search, RBAC and tenant scoped.
	 * @param LoggerInterface            $logger    Logger.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly RegisterMapperInterface $registers,
		private readonly MagicObjectSearchInterface $objects,
		private readonly LoggerInterface $logger,
	) {
		$this->reader = new ProcessingAnnotationReader();
	}//end __construct()

	/**
	 * Run one object search, RBAC and tenant scoped as asked.
	 *
	 * The other subject passes search through here, so the object search stays
	 * one reference from this area (ADR-013 Rule 1).
	 *
	 * @param array<string, mixed> $query        The search query.
	 * @param bool                 $rbac         Apply RBAC.
	 * @param bool                 $multitenancy Apply tenant scoping.
	 *
	 * @return mixed What the object search answers.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
	 */
	public function searchObjects(array $query, bool $rbac, bool $multitenancy): mixed {
		return $this->objects->searchObjects(query: $query, _rbac: $rbac, _multitenancy: $multitenancy);
	}//end searchObjects()

	/**
	 * The objects whose declared subject id field holds the subject, grouped by object.
	 *
	 * With a type, only the fields declared under that type are searched. A
	 * list-valued field matches when it contains the id. The match mode of the
	 * query is not used: a declared id field is always matched exactly.
	 *
	 * @param SubjectQuery $query        The subject value and optional id type.
	 * @param bool         $rbac         Apply RBAC.
	 * @param bool         $multitenancy Apply tenant scoping.
	 *
	 * @return array<string, array{object_id: int, object_uuid: string, subjectFields: list<array{type: string, field: string}>}>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/changes/dsar-finds-records-by-declared-subject-id/specs/gdpr-data-subject-rights/spec.md
	 */
	public function discover(SubjectQuery $query, bool $rbac = true, bool $multitenancy = true): array {
		$subjectId = trim($query->subjectId);
		if ($subjectId === '') {
			return [];
		}

		$grouped = [];
		foreach ($this->targets(type: $query->type) as [$table, $type, $field]) {
			$found   = $this->search(table: $table, needle: compact('field', 'subjectId', 'rbac', 'multitenancy'));
			$grouped = self::groupFound(grouped: $grouped, found: $found, reason: ['type' => (string)$type, 'field' => $field]);
		}

		return $grouped;

	}//end discover()

	/**
	 * The grouped entries with the objects one field search found added.
	 *
	 * @param array<string, array<string, mixed>> $grouped The entries so far.
	 * @param iterable<ObjectEntity>              $found   The objects the search returned.
	 * @param array{type: string, field: string}  $reason  The id type and field searched.
	 *
	 * @return array<string, array{object_id: int, object_uuid: string, subjectFields: list<array{type: string, field: string}>}>
	 */
	private static function groupFound(array $grouped, iterable $found, array $reason): array {
		foreach ($found as $object) {
			$key = self::groupKey(object: $object);
			if ($key === null) {
				continue;
			}

			$grouped[$key] = self::withReason(entry: ($grouped[$key] ?? self::entryOf(object: $object)), reason: $reason);
		}

		return $grouped;
	}//end groupFound()

	/**
	 * Every table and declared field to search, schema by schema, register by register.
	 *
	 * Yielded one at a time, so the registers of a schema are read only once the
	 * searches of the schema before it have run.
	 *
	 * @param string|null $type The id type to keep, or null for every type.
	 *
	 * @return \Generator<int, array{0: array{register: int, schema: int}, 1: string|int, 2: string}> The table, id type and field.
	 */
	private function targets(?string $type): \Generator {
		foreach ($this->declaringSchemas(type: $type) as [$schemaId, $fields]) {
			foreach ($this->registersOf(schemaId: $schemaId) as $registerId) {
				foreach ($fields as $idType => $field) {
					yield [['register' => $registerId, 'schema' => $schemaId], $idType, $field];
				}
			}
		}

	}//end targets()

	/**
	 * A discovered object's entry before any field is recorded on it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array{object_id: int, object_uuid: string, subjectFields: list<array{type: string, field: string}>}
	 */
	private static function entryOf(ObjectEntity $object): array {
		return [
			'object_id' => (int)($object->getId() ?? 0),
			'object_uuid' => (string)($object->getUuid() ?? ''),
			'subjectFields' => [],
		];

	}//end entryOf()

	/**
	 * An entry with one more field that holds the subject, each field recorded once.
	 *
	 * @param array{object_id: int, object_uuid: string, subjectFields: list<array{type: string, field: string}>} $entry  The entry.
	 * @param array{type: string, field: string}                                                                  $reason The id type and field.
	 *
	 * @return array{object_id: int, object_uuid: string, subjectFields: list<array{type: string, field: string}>}
	 */
	private static function withReason(array $entry, array $reason): array {
		if (in_array($reason, $entry['subjectFields'], true) === false) {
			$entry['subjectFields'][] = $reason;
		}

		return $entry;

	}//end withReason()

	/**
	 * The schemas that declare a subject id field, with those fields.
	 *
	 * @param string|null $type The id type to keep, or null for every type.
	 *
	 * @return list<array{0: int, 1: array<string, string>}> Schema id and its fields per id type.
	 *
	 * @spec openspec/changes/dsar-finds-records-by-declared-subject-id/specs/gdpr-data-subject-rights/spec.md#requirement-discovery-also-finds-records-through-schema-declared-subject-id-fields
	 */
	private function declaringSchemas(?string $type): array {
		$declaring = [];
		foreach ($this->allSchemas() as $schema) {
			$fields = $this->reader->subjectIdFields(config: $schema->getConfiguration(), type: $type);
			$schemaId = (int)($schema->getId() ?? 0);
			if ($fields !== [] && $schemaId > 0) {
				$declaring[] = [$schemaId, $fields];
			}
		}

		return $declaring;

	}//end declaringSchemas()

	/**
	 * Every schema, unscoped; none when they cannot be read.
	 *
	 * @return array<int, mixed> The schemas.
	 */
	private function allSchemas(): array {
		try {
			return $this->schemas->findAll(_rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->warning(message: '[DSR] Schemas with subject id fields could not be read', context: ['error' => $e::class]);
			return [];
		}

	}//end allSchemas()

	/**
	 * The registers a schema lives in; none when they cannot be read.
	 *
	 * @param int $schemaId The schema.
	 *
	 * @return list<int>
	 *
	 * @spec openspec/changes/dsar-finds-records-by-declared-subject-id/specs/gdpr-data-subject-rights/spec.md#requirement-declared-field-results-are-scoped-and-held-like-entity-index-results
	 */
	private function registersOf(int $schemaId): array {
		try {
			return array_values(array_map('intval', $this->registers->getAllRegisterIdsWithSchema(schemaId: $schemaId)));
		} catch (\Throwable $e) {
			$this->logger->warning(message: '[DSR] Registers of a schema could not be read', context: ['schema' => $schemaId, 'error' => $e::class]);
			return [];
		}

	}//end registersOf()

	/**
	 * The objects in one register and schema whose field holds the subject exactly.
	 *
	 * The search narrows; the exact check decides, so nothing a looser
	 * database comparison lets through reaches the result.
	 *
	 * @param array{register: int, schema: int}                                      $table  The register and schema.
	 * @param array{field: string, subjectId: string, rbac: bool, multitenancy: bool} $needle The declared field, the subject id,
	 *                                                                                        and whether RBAC and tenant scoping apply.
	 *
	 * @return list<ObjectEntity>
	 *
	 * @spec openspec/changes/dsar-finds-records-by-declared-subject-id/specs/gdpr-data-subject-rights/spec.md#requirement-declared-field-results-are-scoped-and-held-like-entity-index-results
	 */
	private function search(array $table, array $needle): array {
		try {
			$found = $this->objects->searchObjects(
				query: ['@self' => $table, $needle['field'] => $needle['subjectId'], '_limit' => self::SEARCH_LIMIT, '_drafts' => self::DRAFTS_TOO],
				_rbac: $needle['rbac'],
				_multitenancy: $needle['multitenancy']
			);
		} catch (\Throwable $e) {
			$this->searchFailed(context: ['schema' => $table['schema'], 'register' => $table['register'], 'field' => $needle['field'], 'error' => $e::class]);
			return [];
		}

		return self::exactMatches(found: $found, needle: $needle);

	}//end search()

	/**
	 * Log a failed declared-field search, without the subject.
	 *
	 * @param array{schema: int, register: int, field: string, error: string} $context The schema, register, field and error class.
	 *
	 * @return void
	 */
	private function searchFailed(array $context): void {
		// No subject in the context: the app log is no place for personal data.
		$this->logger->warning(message: '[DSR] Declared subject id field search failed', context: $context);
	}//end searchFailed()

	/**
	 * The found objects whose field holds the subject exactly.
	 *
	 * @param mixed                                   $found  What the search answered.
	 * @param array{field: string, subjectId: string} $needle The declared field and the subject id.
	 *
	 * @return list<ObjectEntity>
	 */
	private static function exactMatches(mixed $found, array $needle): array {
		if (is_array($found) === false) {
			return [];
		}

		return array_values(
			array_filter(
				$found,
				static fn (mixed $object): bool => $object instanceof ObjectEntity
					&& self::holds(value: ($object->getObject()[$needle['field']] ?? null), subjectId: $needle['subjectId'])
			)
		);
	}//end exactMatches()

	/**
	 * Whether a field value is the subject id, or a list containing it.
	 *
	 * @param mixed  $value     The field value.
	 * @param string $subjectId The subject id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/dsar-finds-records-by-declared-subject-id/specs/gdpr-data-subject-rights/spec.md#requirement-discovery-also-finds-records-through-schema-declared-subject-id-fields
	 */
	private static function holds(mixed $value, string $subjectId): bool {
		if (is_array($value) === true) {
			return self::listHolds(list: $value, subjectId: $subjectId);
		}

		return self::scalarIs(value: $value, subjectId: $subjectId);

	}//end holds()

	/**
	 * Whether a list holds the subject id as one of its own (not nested) items.
	 *
	 * @param array<mixed> $list      The list value.
	 * @param string       $subjectId The subject id.
	 *
	 * @return bool
	 */
	private static function listHolds(array $list, string $subjectId): bool {
		foreach ($list as $item) {
			if (self::scalarIs(value: $item, subjectId: $subjectId) === true) {
				return true;
			}
		}

		return false;

	}//end listHolds()

	/**
	 * Whether a value is a scalar that reads as the subject id.
	 *
	 * @param mixed  $value     The value.
	 * @param string $subjectId The subject id.
	 *
	 * @return bool
	 */
	private static function scalarIs(mixed $value, string $subjectId): bool {
		return is_scalar($value) === true && (string)$value === $subjectId;

	}//end scalarIs()

	/**
	 * The grouping key of an object, the same as the entity index uses.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null `uuid:<uuid>`, `id:<id>`, or null when it names neither.
	 *
	 * @spec openspec/changes/dsar-finds-records-by-declared-subject-id/specs/gdpr-data-subject-rights/spec.md#requirement-each-discovered-object-records-what-included-it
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
