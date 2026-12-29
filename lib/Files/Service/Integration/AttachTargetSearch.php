<?php

/**
 * The attach picker's answer: where the caller may save a file, and which objects match.
 *
 * Gathers each register's schemas with the platform's own verdict on whether
 * the caller may change their objects, hands them to {@see AttachTargetFilter}
 * to decide what may be offered, and searches object titles in the offerable
 * schemas only. The filter decides; this class only collects what it decides on.
 *
 * A schema holds files unless its configuration sets `allowFiles` to false:
 * every object has a files leaf, and the flag is how a schema opts out.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\Integration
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
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\Integration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaWriteRightsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Collects the picker's candidates and searches the offerable ones.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class AttachTargetSearch {

	/**
	 * The rule that decides what may be offered; stateless, so the search builds it.
	 *
	 * @var AttachTargetFilter
	 */
	private readonly AttachTargetFilter $filter;

	/**
	 * The registers.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * The schemas.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog     The register and schema mappers.
	 * @param SchemaWriteRightsInterface     $permissions The platform's verdict on who may change what.
	 * @param ObjectOperationsInterface      $objects     The object search.
	 * @param LoggerInterface                $logger      The logger.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		RegisterSchemaCatalogInterface $catalog,
		private readonly SchemaWriteRightsInterface $permissions,
		private readonly ObjectOperationsInterface $objects,
		private readonly LoggerInterface $logger,
	) {
		$this->registerMapper = $catalog->registers();
		$this->schemaMapper = $catalog->schemas();
		$this->filter = new AttachTargetFilter();
	}//end __construct()

	/**
	 * The schemas the caller may save into, and the objects whose title matches.
	 *
	 * @param string                 $search   The title the caller typed; '' lists the targets only.
	 * @param array<int,string>|null $declared The consuming app's `attachTargets`, or null when none was pinned.
	 *
	 * @return array{targets: array<int,array<string,mixed>>, results: array<int,array<string,mixed>>}
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-action-attaches-a-file-to-a-register-object
	 */
	public function find(string $search, ?array $declared = null): array {
		$candidates = $this->candidates();
		$targets    = $this->filter->offerableSchemas(
			candidates: array_column($candidates, 'candidate'),
			declared: $declared
		);

		$search = trim($search);
		if ($search === '' || $targets === []) {
			return ['targets' => $targets, 'results' => []];
		}

		$offerable = array_column($targets, 'schema');
		$hits      = $this->hitsIn(entries: self::offered(candidates: $candidates, offerable: $offerable), search: $search);

		return ['targets' => $targets, 'results' => $this->filter->searchResults(hits: $hits, offerable: $offerable)];
	}//end find()

	/**
	 * The candidates whose schema is offerable, in order.
	 *
	 * @param array<int,array{candidate: array<string,mixed>, register: Register, schema: Schema}> $candidates The candidates.
	 * @param array<int,string>                                                                    $offerable  The offerable schema slugs.
	 *
	 * @return array<int,array{candidate: array<string,mixed>, register: Register, schema: Schema}>
	 */
	private static function offered(array $candidates, array $offerable): array {
		return array_values(
			array_filter(
				$candidates,
				static fn (array $entry): bool => in_array($entry['candidate']['schema'], $offerable, true) === true
			)
		);
	}//end offered()

	/**
	 * The title hits across targets, stopping once the result cap is reached.
	 *
	 * @param array<int,array{candidate: array<string,mixed>, register: Register, schema: Schema}> $entries The targets to search.
	 * @param string                                                                               $search  The title typed.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function hitsIn(array $entries, string $search): array {
		$hits = [];
		foreach ($entries as $entry) {
			array_push($hits, ...$this->titleHits(entry: $entry, search: $search));
			if (count($hits) >= AttachTargetFilter::MAX_RESULTS) {
				break;
			}
		}

		return $hits;
	}//end hitsIn()

	/**
	 * Every register's schemas with the caller's verdicts on them.
	 *
	 * @return array<int,array{candidate: array<string,mixed>, register: Register, schema: Schema}>
	 */
	private function candidates(): array {
		$candidates = [];
		foreach ($this->registerMapper->findAll() as $register) {
			$ids = array_values(array_filter($register->getSchemas(), static fn ($id): bool => is_scalar($id) === true));
			if ($ids === []) {
				continue;
			}

			foreach ($this->schemaMapper->findMultiple(ids: $ids) as $schema) {
				$candidates[] = $this->candidate(schema: $schema, register: $register);
			}
		}

		return $candidates;
	}//end candidates()

	/**
	 * One schema in one register, with the caller's verdicts on it.
	 *
	 * @param Schema   $schema   The schema.
	 * @param Register $register The register it is offered in.
	 *
	 * @return array{candidate: array<string,mixed>, register: Register, schema: Schema}
	 */
	private function candidate(Schema $schema, Register $register): array {
		return [
			'candidate' => [
				'schema' => (string)($schema->getSlug() ?? $schema->getId()),
				'register' => (string)($register->getSlug() ?? $register->getId()),
				'label' => (string)($schema->getTitle() ?? $schema->getSlug() ?? ''),
				'writable' => $this->mayChange(schema: $schema, register: $register),
				'hasFilesLeaf' => $this->holdsFiles(schema: $schema),
			],
			'register' => $register,
			'schema' => $schema,
		];
	}//end candidate()

	/**
	 * Whether the caller may change objects of a schema, as the platform answers it.
	 *
	 * An answer that cannot be had is a no: a picker that offers on an error
	 * offers what the write will refuse.
	 *
	 * @param Schema   $schema   The schema.
	 * @param Register $register The register it is offered in.
	 *
	 * @return bool
	 */
	private function mayChange(Schema $schema, Register $register): bool {
		try {
			return $this->permissions->mayUpdate(
				schema: $schema,
				register: (string)$register->getId()
			);
		} catch (Throwable $e) {
			$this->logger->info('[AttachTargetSearch] No write verdict for a schema; not offered', ['error' => $e->getMessage()]);
			return false;
		}
	}//end mayChange()

	/**
	 * Whether a schema's objects hold files.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool
	 */
	private function holdsFiles(Schema $schema): bool {
		return (($schema->getConfiguration() ?? [])['allowFiles'] ?? true) !== false;
	}//end holdsFiles()

	/**
	 * The objects of one register and schema whose title matches.
	 *
	 * @param array{candidate: array<string,mixed>, register: Register, schema: Schema} $entry  The target.
	 * @param string                                                                      $search The title typed.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function titleHits(array $entry, string $search): array {
		$hits = [];
		foreach ($this->titleRows(entry: $entry, search: $search) as $row) {
			$hit = $this->hit(row: $row, entry: $entry);
			if ($hit !== null) {
				$hits[] = $hit;
			}
		}

		return $hits;
	}//end titleHits()

	/**
	 * The search rows of one register and schema whose title matches; none when the search fails.
	 *
	 * @param array{candidate: array<string,mixed>, register: Register, schema: Schema} $entry  The target.
	 * @param string                                                                      $search The title typed.
	 *
	 * @return array<int|string,mixed>
	 */
	private function titleRows(array $entry, string $search): array {
		try {
			$page = $this->objects->searchObjectsPaginated(
				query: [
					'@self' => ['register' => $entry['register']->getId(), 'schema' => $entry['schema']->getId()],
					'_search' => $search,
					'_limit' => AttachTargetFilter::MAX_RESULTS,
				]
			);
		} catch (Throwable $e) {
			$this->logger->info('[AttachTargetSearch] Title search failed in one schema', ['error' => $e->getMessage()]);
			return [];
		}

		return ($page['results'] ?? []);
	}//end titleRows()

	/**
	 * The uuid and title of a search row, or null when the row is neither an entity nor an array.
	 *
	 * @param mixed $row An object entity or its rendered array.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	private function identity(mixed $row): ?array {
		if ($row instanceof ObjectEntity) {
			return [(string)$row->getUuid(), (string)($row->getName() ?? '')];
		}

		if (is_array($row) === true) {
			return [
				(string)($row['@self']['id'] ?? $row['id'] ?? $row['uuid'] ?? ''),
				(string)($row['@self']['name'] ?? $row['name'] ?? $row['title'] ?? ''),
			];
		}

		return null;
	}//end identity()

	/**
	 * A search row as a picker hit, or null when it carries no id.
	 *
	 * @param mixed                                                                       $row   An object entity or its rendered array.
	 * @param array{candidate: array<string,mixed>, register: Register, schema: Schema} $entry The target it was found in.
	 *
	 * @return array<string,string>|null
	 */
	private function hit(mixed $row, array $entry): ?array {
		$identity = $this->identity(row: $row);
		if ($identity === null || $identity[0] === '') {
			return null;
		}

		return self::pickerHit(identity: $identity, candidate: $entry['candidate']);
	}//end hit()

	/**
	 * A picker hit from a row's uuid and title; an empty title shows the uuid.
	 *
	 * @param array{0: string, 1: string} $identity  The row's uuid and title.
	 * @param array<string,mixed>         $candidate The target it was found in.
	 *
	 * @return array<string,string>
	 */
	private static function pickerHit(array $identity, array $candidate): array {
		[$uuid, $title] = $identity;
		if ($title === '') {
			$title = $uuid;
		}

		return [
			'objectUuid' => $uuid,
			'title' => $title,
			'schema' => $candidate['schema'],
			'register' => $candidate['register'],
		];
	}//end pickerHit()
}//end class
