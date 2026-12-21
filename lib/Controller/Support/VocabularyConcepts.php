<?php

/**
 * VocabularyConcepts
 *
 * The concept reads of VocabularyController: by uri, by (scheme, notation), and a scheme's concepts.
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
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Answers the three public concept routes of the vocabulary register.
 *
 * Moved out of VocabularyController unchanged; unknown uris, notations and
 * schemes answer the uniform 404 `{"message": "Not Found"}` (SKOS-004).
 *
 * @spec openspec/specs/skos-concept-registers/spec.md
 */
class VocabularyConcepts {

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
	 * Build the concept reads.
	 *
	 * @param ObjectOperationsInterface $objectService OR object read path (findAll, real API only).
	 * @param IRequest                  $request       The request whose parameters name the concept.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * GET /api/vocabulary/concept?uri=...
	 *
	 * Resolve a single concept by its exact durable source uri.
	 *
	 * Published vocabulary — resolution is the point of it, so the rate limits
	 * on this method are runaway ceilings rather than gates.
	 *
	 * @return JSONResponse The concept object, or a 404 standard error shape.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function byUri(): JSONResponse {
		$uri = trim((string)$this->request->getParam('uri', ''));
		if ($uri === '') {
			return $this->notFound();
		}

		return $this->conceptAnswer(concept: $this->findOneBy(schema: self::SCHEMA_CONCEPT, filters: ['uri' => $uri]));
	}//end byUri()

	/**
	 * GET /api/vocabulary/concept/notation?scheme=...&notation=...
	 *
	 * Resolve a single concept by its owning scheme's uri plus its notation.
	 *
	 * @return JSONResponse The concept object, or a 404 standard error shape.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function byNotation(): JSONResponse {
		$scheme = trim((string)$this->request->getParam('scheme', ''));
		$notation = trim((string)$this->request->getParam('notation', ''));
		if ($scheme === '' || $notation === '') {
			return $this->notFound();
		}

		$schemeUuid = $this->resolveSchemeUuid(schemeUriOrUuid: $scheme);
		if ($schemeUuid === null) {
			return $this->notFound();
		}

		$filters = ['inScheme' => $schemeUuid, 'notation' => $notation];

		return $this->conceptAnswer(concept: $this->findOneBy(schema: self::SCHEMA_CONCEPT, filters: $filters));
	}//end byNotation()

	/**
	 * GET /api/vocabulary/concepts?scheme=...&q=...&_limit=&_offset=
	 *
	 * List a scheme's concepts, paginated, optionally filtered by a
	 * language-agnostic label search over prefLabel/altLabel.
	 *
	 * @return JSONResponse The standard paginated objects envelope, or a 404 when the scheme is unknown.
	 *
	 * @spec openspec/specs/skos-concept-registers/spec.md
	 */
	public function list(): JSONResponse {
		$scheme = trim((string)$this->request->getParam('scheme', ''));
		if ($scheme === '') {
			return new JSONResponse(['message' => 'Query parameter "scheme" is required.'], 400);
		}

		$schemeUuid = $this->resolveSchemeUuid(schemeUriOrUuid: $scheme);
		if ($schemeUuid === null) {
			return $this->notFound();
		}

		$all = $this->schemeConcepts(schemeUuid: $schemeUuid);
		if ($all === null) {
			return new JSONResponse(['message' => 'Unable to list concepts.'], 500);
		}

		return $this->conceptPage(matching: $this->matchingConcepts(concepts: $all));
	}//end list()

	/**
	 * The concept, or the standard 404 when none was found.
	 *
	 * @param ObjectEntity|null $concept The concept.
	 *
	 * @return JSONResponse The concept object, or the 404.
	 */
	private function conceptAnswer(?ObjectEntity $concept): JSONResponse {
		if ($concept === null) {
			return $this->notFound();
		}

		return new JSONResponse($concept->jsonSerialize());
	}//end conceptAnswer()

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
	 * The concepts whose labels match the `q` search, or all of them without one.
	 *
	 * @param array<int, ObjectEntity> $concepts The scheme's concepts.
	 *
	 * @return array<int, ObjectEntity> The matching concepts, in order.
	 */
	private function matchingConcepts(array $concepts): array {
		$query = trim((string)$this->request->getParam('q', ''));

		$matching = [];
		foreach ($concepts as $entity) {
			if ($query === '' || $this->labelMatches(data: ($entity->getObject() ?? []), query: $query) === true) {
				$matching[] = $entity;
			}
		}

		return $matching;
	}//end matchingConcepts()

	/**
	 * One page of concepts in the standard paginated objects envelope.
	 *
	 * @param array<int, ObjectEntity> $matching The matching concepts.
	 *
	 * @return JSONResponse The envelope.
	 */
	private function conceptPage(array $matching): JSONResponse {
		$limit = max(1, min(200, (int)$this->request->getParam('_limit', 20)));
		$offset = max(0, (int)$this->request->getParam('_offset', 0));
		$total = count($matching);

		return new JSONResponse(
			[
				'results' => array_map(static fn ($entity): array => $entity->jsonSerialize(), array_slice($matching, $offset, $limit)),
				'total' => $total,
				'limit' => $limit,
				'offset' => $offset,
				'page' => ((int)floor($offset / max(1, $limit)) + 1),
				'pages' => ((int)ceil($total / max(1, $limit))),
			]
		);
	}//end conceptPage()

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

	/**
	 * The standard 404 error shape.
	 *
	 * @return JSONResponse
	 */
	private function notFound(): JSONResponse {
		return new JSONResponse(['message' => 'Not Found'], 404);
	}//end notFound()
}//end class
