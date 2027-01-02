<?php

/**
 * IdentifierMatchService: finds the rows of a semantic kind that carry an identifying number.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\IdentifierMatch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\IdentifierMatch;

use OCA\OpenRegister\Contract\IdentifierMatchInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DeepLinkResolverInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Matches an identifying number against the annotated property of every
 * available schema that implements one of the asked semantic kinds.
 *
 * The rows are read with RBAC off, because the asking app has no read on
 * another app's personal-data field and must not get it: the answer carries
 * only where the row lives and its display name. Organisation scoping stays
 * on, so only rows of the calling account's organisations are matched.
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 *
 */
final class IdentifierMatchService implements IdentifierMatchInterface {

	/**
	 * At most this many rows are read per annotated property.
	 */
	private const ROWS_PER_PROPERTY = 10;

	/**
	 * The longest value that can be an identifying number.
	 */
	private const MAX_VALUE_LENGTH = 64;

	/**
	 * Constructor.
	 *
	 * @param IdentifierMatchReads   $reads   The provider list, the schema catalog and the row reads.
	 * @param LoggerInterface        $logger  Logs a failed read.
	 * @param IdentifierMatchOptions $options The page links and the reveal-only search, each optional.
	 */
	public function __construct(
		private readonly IdentifierMatchReads $reads,
		private readonly LoggerInterface $logger,
		private readonly IdentifierMatchOptions $options=new IdentifierMatchOptions(),
	) {
	}//end __construct()

	/**
	 * The rows of the kinds' implementing schemas whose annotated property equals the value.
	 *
	 * @param string             $identifier One of {@see IdentifierMatchInterface::KINDS}.
	 * @param string             $value      The number, exactly as stored.
	 * @param array<int, string> $kindUris   The semantic kinds to search.
	 * @param string             $callingApp The app that asks.
	 *
	 * @return list<array{app: string, register: string, schema: string, id: string, displayName: string}>
	 *
	 * @spec openspec/specs/semantic-schema-references/spec.md
	 */
	#[\Override]
	public function findByIdentifier(string $identifier, string $value, array $kindUris, string $callingApp=''): array {
		if ($this->isSearchable(identifier: $identifier, value: $value) === false) {
			return [];
		}

		$matches = [];
		$query   = new IdentifierQuery(identifier: $identifier, value: $value, callingApp: $callingApp);
		foreach ($this->providersOf(kindUris: $kindUris) as $provider) {
			foreach ($this->matchesIn(provider: $provider, query: $query) as $match) {
				$matches[$match['id']] = $match;
			}
		}

		return array_values($matches);
	}//end findByIdentifier()

	/**
	 * Whether the kind is a known identifier and the value can be a number.
	 *
	 * @param string $identifier The identifier kind.
	 * @param string $value      The value.
	 *
	 * @return bool
	 */
	private function isSearchable(string $identifier, string $value): bool {
		return in_array($identifier, self::KINDS, true) === true
			&& trim($value) !== ''
			&& strlen($value) <= self::MAX_VALUE_LENGTH;
	}//end isSearchable()

	/**
	 * The available provider rows of the asked kinds, one per schema.
	 *
	 * @param array<int, string> $kindUris The semantic kinds.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function providersOf(array $kindUris): array {
		$kinds    = array_values(array_filter($kindUris, static fn (mixed $uri): bool => is_string($uri) === true && $uri !== ''));
		$bySchema = [];
		foreach ($this->reads->providers->list() as $row) {
			if ($this->isUsableProvider(row: $row, kinds: $kinds) === true) {
				$bySchema[(string) $row['schema']] = $row;
			}
		}

		return array_values($bySchema);
	}//end providersOf()

	/**
	 * Whether a provider row is of an asked kind, available and placed in a register.
	 *
	 * @param array<string, mixed> $row   The provider row.
	 * @param array<int, string>   $kinds The asked kinds.
	 *
	 * @return bool
	 */
	private function isUsableProvider(array $row, array $kinds): bool {
		return in_array(($row['uri'] ?? null), $kinds, true) === true
			&& ($row['available'] ?? false) === true
			&& ($row['schema'] ?? null) !== null
			&& ($row['register'] ?? null) !== null;
	}//end isUsableProvider()

	/**
	 * The matches in one provider schema; a failed read answers none (logged).
	 *
	 * @param array<string, mixed> $provider The provider row.
	 * @param IdentifierQuery      $query    The identifier and value.
	 *
	 * @return list<array{app: string, register: string, schema: string, id: string, displayName: string}>
	 */
	private function matchesIn(array $provider, IdentifierQuery $query): array {
		try {
			return $this->readMatches(provider: $provider, query: $query);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[IdentifierMatchService] provider read failed, answering no match for it',
				context: ['schema' => $provider['schemaSlug'] ?? null, 'exception' => $e->getMessage()]
			);
			return [];
		}//end try
	}//end matchesIn()

	/**
	 * The matches in one provider schema, read from every property annotated with the identifier.
	 *
	 * @param array<string, mixed> $provider The provider row.
	 * @param IdentifierQuery      $query    The identifier and value.
	 *
	 * @return list<array{app: string, register: string, schema: string, id: string, displayName: string}>
	 *
	 * @throws Throwable When the schema or its rows cannot be read.
	 */
	private function readMatches(array $provider, IdentifierQuery $query): array {
		$schema = $this->reads->catalog->schemas()->find($provider['schema'], _rbac: false, _multitenancy: false);
		$found  = [];
		foreach (self::annotatedProperties(schema: $schema, identifier: $query->identifier) as $property => $revealOnly) {
			$lookup = new IdentifierLookup(provider: $provider, property: (string) $property, revealOnly: $revealOnly);
			foreach ($this->rowsOf(lookup: $lookup, query: $query) as $entity) {
				$found[] = $this->matchOf(provider: $provider, entity: $entity);
			}
		}

		return $found;
	}//end readMatches()

	/**
	 * The properties of a schema annotated with the identifier kind.
	 *
	 * @param Schema $schema     The provider schema.
	 * @param string $identifier The identifier kind.
	 *
	 * @return array<string, bool> Property name => whether it is reveal-only.
	 */
	private static function annotatedProperties(Schema $schema, string $identifier): array {
		$names = [];
		foreach ($schema->getProperties() as $name => $definition) {
			if (is_array($definition) === true && ($definition[self::ANNOTATION] ?? null) === $identifier) {
				$names[(string) $name] = (($definition['authorization'][ExplicitRevealInterface::KEY] ?? null) === ExplicitRevealInterface::EXPLICIT);
			}
		}

		return $names;
	}//end annotatedProperties()

	/**
	 * The matching rows; on a reveal-only property only as trusted server code, and only when logged.
	 *
	 * A reveal-only identifier (dossiq's BSN) refuses a filter from ordinary
	 * readers. The seam may match on it as trusted server code because it never
	 * hands the number out, but a match still tells the calling app that a person
	 * with that number exists, so every such match is written to the audit trail
	 * as a reveal (Ruben, 5 Dec 2026). Without the audit, or when the row cannot
	 * be written, the property answers no match.
	 *
	 * @param IdentifierLookup $lookup The provider row, the annotated property and whether it is reveal-only.
	 * @param IdentifierQuery  $query  The identifier, value and calling app.
	 *
	 * @return list<ObjectEntity>
	 */
	private function rowsOf(IdentifierLookup $lookup, IdentifierQuery $query): array {
		if ($lookup->revealOnly === false) {
			return $this->rowsWith(lookup: $lookup, query: $query);
		}

		return $this->revealedRowsOf(lookup: $lookup, query: $query);
	}//end rowsOf()

	/**
	 * The matching rows of a reveal-only property, read as trusted server code; none unless the match is logged.
	 *
	 * @param IdentifierLookup $lookup The provider row and the reveal-only property.
	 * @param IdentifierQuery  $query  The identifier, value and calling app.
	 *
	 * @return list<ObjectEntity>
	 */
	private function revealedRowsOf(IdentifierLookup $lookup, IdentifierQuery $query): array {
		$explicitReveal = $this->options->explicitReveal;
		$audit          = $this->options->audit;
		if ($explicitReveal === null || $audit === null) {
			return [];
		}

		$rows = $explicitReveal->trustedDuring(
			operation: fn (): array => $this->rowsWith(lookup: $lookup, query: $query)
		);
		$uuids = array_map(static fn (ObjectEntity $entity): string => (string) $entity->getUuid(), $rows);
		if ($audit->record(query: $query, provider: $lookup->provider, property: $lookup->property, matchedUuids: $uuids) === false) {
			return [];
		}

		return $rows;
	}//end revealedRowsOf()

	/**
	 * The rows of the calling account's organisations whose property holds exactly the value.
	 *
	 * @param IdentifierLookup $lookup The provider row and the annotated property.
	 * @param IdentifierQuery  $query  The identifier and value.
	 *
	 * @return list<ObjectEntity>
	 */
	private function rowsWith(IdentifierLookup $lookup, IdentifierQuery $query): array {
		$rows = $this->reads->objectService->findAll(
			config: ['filters' => $lookup->filters(value: $query->value), 'limit' => self::ROWS_PER_PROPERTY],
			_rbac: false,
			_multitenancy: true
		);

		return array_values(
			array_filter(
				$rows,
				static fn (mixed $entity): bool => $entity instanceof ObjectEntity
					&& ($entity->getObject()[$lookup->property] ?? null) === $query->value
			)
		);
	}//end rowsWith()

	/**
	 * Where a matching row lives and its display name; nothing else of the row.
	 *
	 * `url` is the owning app's own page for the row when that app claimed the
	 * register and schema with a deep link. It is resolved from the row's uuid
	 * and the register and schema alone, so no property of the row (such as the
	 * number that matched) can reach it.
	 *
	 * @param array<string, mixed> $provider The provider row.
	 * @param ObjectEntity         $entity   The matching row.
	 *
	 * @return array{app: string, register: string, schema: string, id: string, displayName: string, url?: string}
	 */
	private function matchOf(array $provider, ObjectEntity $entity): array {
		$match = [
			'app'         => (string) ($provider['appId'] ?? ''),
			'register'    => (string) ($provider['registerSlug'] ?? ''),
			'schema'      => (string) ($provider['schemaSlug'] ?? ''),
			'id'          => (string) $entity->getUuid(),
			'displayName' => ($entity->getName() ?? ''),
		];

		$url = $this->pageOf(provider: $provider, uuid: $match['id']);
		if ($url !== '') {
			$match['url'] = $url;
		}

		return $match;
	}//end matchOf()

	/**
	 * The owning app's page for a row, '' when no app claimed the register and schema.
	 *
	 * @param array<string, mixed> $provider The provider row.
	 * @param string               $uuid     The row's uuid.
	 *
	 * @return string The URL, or ''.
	 */
	private function pageOf(array $provider, string $uuid): string {
		$deepLinks = $this->options->deepLinks;
		if ($deepLinks === null || self::linkable(provider: $provider, uuid: $uuid) === false) {
			return '';
		}

		return $this->resolvedPage(deepLinks: $deepLinks, provider: $provider, uuid: $uuid);
	}//end pageOf()

	/**
	 * The page the deep-link registry resolves for a linkable row, '' when it cannot.
	 *
	 * @param DeepLinkResolverInterface $deepLinks The owning apps' own pages.
	 * @param array<string, mixed>      $provider  The provider row.
	 * @param string                    $uuid      The row's uuid.
	 *
	 * @return string The URL, or ''.
	 */
	private function resolvedPage(DeepLinkResolverInterface $deepLinks, array $provider, string $uuid): string {
		try {
			$url = $deepLinks->resolveUrl(
				registerId: (int) $provider['register'],
				schemaId: (int) $provider['schema'],
				objectData: ['uuid' => $uuid, 'id' => $uuid, 'register' => (string) $provider['register'], 'schema' => (string) $provider['schema']]
			);
		} catch (Throwable $e) {
			$this->logger->warning(message: '[IdentifierMatch] Could not resolve the owning app\'s page', context: ['exception' => $e->getMessage()]);
			return '';
		}

		return self::usableUrl(url: $url);
	}//end resolvedPage()

	/**
	 * Whether a row can have a page: it has a uuid and a numeric register and schema.
	 *
	 * @param array<string, mixed> $provider The provider row.
	 * @param string               $uuid     The row's uuid.
	 *
	 * @return bool
	 */
	private static function linkable(array $provider, string $uuid): bool {
		return $uuid !== ''
			&& is_numeric($provider['register'] ?? null) === true
			&& is_numeric($provider['schema'] ?? null) === true;
	}//end linkable()

	/**
	 * A resolved page URL, or '' when it is not one.
	 *
	 * A template that asks for a field of the row stays unresolved: no link rather than a broken one.
	 *
	 * @param mixed $url What the deep-link registry resolved.
	 *
	 * @return string
	 */
	private static function usableUrl(mixed $url): string {
		if (is_string($url) === false || str_contains($url, '{') === true) {
			return '';
		}

		return $url;
	}//end usableUrl()
}//end class
