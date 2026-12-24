<?php

/**
 * Reads SKOS concepts and schemes from the vocabulary register.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\VocabularyImporterInterface;
use OCA\OpenRegister\Service\WriteCause;
use Throwable;

/**
 * Concept and scheme lookups behind the public vocabulary endpoints.
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */
final class VocabularyConceptReader {

	/**
	 * Register slug (mirrors {@see VocabularyImportService::REGISTER}).
	 *
	 * @var string
	 */
	private const REGISTER = VocabularyImporterInterface::REGISTER;

	/**
	 * ConceptScheme schema slug.
	 *
	 * @var string
	 */
	private const SCHEMA_SCHEME = VocabularyImporterInterface::SCHEMA_SCHEME;

	/**
	 * Concept schema slug.
	 *
	 * @var string
	 */
	private const SCHEMA_CONCEPT = VocabularyImporterInterface::SCHEMA_CONCEPT;

	/**
	 * Upper bound on concepts fetched for a scheme's in-memory label-search
	 * pass. Vocabulary schemes are reference data (tens to low thousands of
	 * concepts, e.g. TOOI's 17 informatiecategorieën); this cap keeps the
	 * search endpoint O(1) request shape without needing a dedicated
	 * full-text index over the multilingual label maps.
	 *
	 * @var int
	 */
	private const MAX_SCHEME_CONCEPTS = 2000;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Reads the vocabulary register.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The concept with this exact uri, serialized, or null.
	 *
	 * @param string $uri The concept uri
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function byUri(string $uri): ?array {
		return $this->serialized(concept: $this->findOneBy(schema: self::SCHEMA_CONCEPT, filters: ['uri' => $uri]));
	}//end byUri()

	/**
	 * The concept with this notation inside a scheme, serialized, or null.
	 *
	 * @param string $scheme   The scheme uri or uuid
	 * @param string $notation The notation
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function byNotation(string $scheme, string $notation): ?array {
		$schemeUuid = $this->resolveSchemeUuid(schemeUriOrUuid: $scheme);
		if ($schemeUuid === null) {
			return null;
		}

		$filters = ['inScheme' => $schemeUuid, 'notation' => $notation];
		return $this->serialized(concept: $this->findOneBy(schema: self::SCHEMA_CONCEPT, filters: $filters));
	}//end byNotation()

	/**
	 * The uuid of a scheme given by uri or uuid, or null when there is none.
	 *
	 * @param string $schemeUriOrUuid The scheme uri or uuid
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function schemeUuid(string $schemeUriOrUuid): ?string {
		return $this->resolveSchemeUuid(schemeUriOrUuid: $schemeUriOrUuid);
	}//end schemeUuid()

	/**
	 * The serialized concepts of a scheme whose labels match the query, or all of them without one.
	 *
	 * @param string $schemeUuid The scheme's uuid
	 * @param string $query      The label search; empty for every concept
	 *
	 * @return array<int, array<string, mixed>>|null The matches in order, or null when the read failed
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function matching(string $schemeUuid, string $query): ?array {
		$all = $this->schemeConcepts(schemeUuid: $schemeUuid);
		if ($all === null) {
			return null;
		}

		return $this->labelled(concepts: $all, query: $query);
	}//end matching()

	/**
	 * The serialized concepts whose labels match the query, or all of them without one.
	 *
	 * @param array<int, ObjectEntity> $concepts The scheme's concepts
	 * @param string                   $query    The label search; empty for every concept
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function labelled(array $concepts, string $query): array {
		$matching = [];
		foreach ($concepts as $entity) {
			if ($query === '' || $this->labelMatches(data: ($entity->getObject() ?? []), query: $query) === true) {
				$matching[] = $entity->jsonSerialize();
			}
		}

		return $matching;
	}//end labelled()

	/**
	 * The concept as an array, or null when there is none.
	 *
	 * @param ObjectEntity|null $concept The concept
	 *
	 * @return array<string, mixed>|null
	 */
	private function serialized(?ObjectEntity $concept): ?array {
		if ($concept === null) {
			return null;
		}

		return $concept->jsonSerialize();
	}//end serialized()

	/**
	 * Every concept of a scheme, up to the in-memory cap.
	 *
	 * The pair goes UNDER `filters`. `ObjectService::prepareFindAllConfig()`
	 * reads `$config['filters']['register']` and `$config['filters']['schema']`
	 * and no other key, so a top-level pair is read by nothing: the read then
	 * ran on whatever register/schema the last write left on the shared
	 * service. See openregister#3408, where exactly this shape made a repair
	 * step copy two `brokeredcredential` examples into the flow table.
	 *
	 * @param string $schemeUuid The scheme's uuid.
	 *
	 * @return array<int, ObjectEntity>|null The concepts, or null when the read failed.
	 */
	private function schemeConcepts(string $schemeUuid): ?array {
		$filters = ['register' => self::REGISTER, 'schema' => self::SCHEMA_CONCEPT, 'inScheme' => $schemeUuid];

		try {
			return $this->objectService->findAll(config: ['filters' => $filters, 'limit' => self::MAX_SCHEME_CONCEPTS]);
		} catch (Throwable $e) {
			return null;
		}
	}//end schemeConcepts()

	/**
	 * Resolve a scheme's uuid from its durable uri (or pass an already-resolved uuid through).
	 *
	 * @param string $schemeUriOrUuid The scheme's source uri (or its OpenRegister uuid).
	 *
	 * @return string|null The scheme's uuid, or null when unresolvable.
	 * @spec openspec/specs/object-interactions/spec.md#requirement-only-a-person-opening-an-object-counts-as-recently-opened
	 */
	private function resolveSchemeUuid(string $schemeUriOrUuid): ?string {
		$scheme = $this->findOneBy(schema: self::SCHEMA_SCHEME, filters: ['uri' => $schemeUriOrUuid]);
		if ($scheme !== null) {
			return (string)$scheme->getUuid();
		}

		$byId = $this->schemeById(uuid: $schemeUriOrUuid);
		if ($byId === null) {
			return null;
		}

		return (string)$byId->getUuid();
	}//end resolveSchemeUuid()

	/**
	 * The scheme with this uuid, for a leaf caller that stored the uuid rather than the source uri.
	 *
	 * @param string $uuid The value, treated as an already-resolved uuid.
	 *
	 * @return ObjectEntity|null The scheme, or null.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	private function schemeById(string $uuid): ?ObjectEntity {
		try {
			return (new WriteCause())->asLookup(fn () => $this->objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(register: self::REGISTER, schema: self::SCHEMA_SCHEME)
			));
		} catch (Throwable $e) {
			return null;
		}
	}//end schemeById()

	/**
	 * Find a single object of `$schema` matching `$filters`, or null.
	 *
	 * The pair goes UNDER `filters` — see schemeConcepts() for why a top-level
	 * pair is inert. `$filters` is spread before the pair so a caller can
	 * never shadow the scope with a field of the same name.
	 *
	 * @param string $schema Schema slug within the vocabulary register.
	 * @param array<string,string> $filters Exact-match field filters.
	 *
	 * @return ObjectEntity|null
	 */
	private function findOneBy(string $schema, array $filters): ?ObjectEntity {
		$scoped = array_merge($filters, ['register' => self::REGISTER, 'schema' => $schema]);

		try {
			$results = $this->objectService->findAll(config: ['filters' => $scoped, 'limit' => 1]);
		} catch (Throwable $e) {
			return null;
		}

		return ($results[0] ?? null);
	}//end findOneBy()

	/**
	 * Whether `$query` case/language-insensitively matches any prefLabel or
	 * altLabel value on `$data`.
	 *
	 * @param array<string,mixed> $data A concept's decoded object data.
	 * @param string $query The search term.
	 *
	 * @return bool
	 */
	private function labelMatches(array $data, string $query): bool {
		$needle = mb_strtolower($query);
		foreach (['prefLabel', 'altLabel'] as $field) {
			if ($this->anyLabelContains(labels: ($data[$field] ?? null), needle: $needle) === true) {
				return true;
			}
		}

		return false;
	}//end labelMatches()

	/**
	 * Whether any string label of a multilingual label map contains the needle.
	 *
	 * @param mixed $labels The label map; anything else matches nothing.
	 * @param string $needle The lower-cased search term.
	 *
	 * @return bool
	 */
	private function anyLabelContains(mixed $labels, string $needle): bool {
		if (is_array($labels) === false) {
			return false;
		}

		foreach ($labels as $label) {
			if (is_string($label) === true && str_contains(mb_strtolower($label), $needle) === true) {
				return true;
			}
		}

		return false;
	}//end anyLabelContains()
}//end class
