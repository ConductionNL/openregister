<?php

/**
 * OpenRegister Schema Import — BrowseQuery value object.
 *
 * One browse request against a provider: a search term, a tree node and a page.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport;

/**
 * A browse request: `q` searches, `path` walks a tree, `page` pages.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class BrowseQuery {
	/**
	 * Candidates per page.
	 *
	 * @var int
	 */
	public const PER_PAGE = 50;

	/**
	 * The page number, at least 1.
	 *
	 * @var int
	 */
	public readonly int $page;

	/**
	 * Optional record keys and their defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = ['query' => '', 'path' => '', 'page' => 1];

	/**
	 * The search term; empty lists the start of the provider.
	 *
	 * @var string
	 */
	public readonly string $query;

	/**
	 * The tree node to list; empty is the root.
	 *
	 * @var string
	 */
	public readonly string $path;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: query, path, page (query, path, page optional).
	 */
	public function __construct(array $record) {
		$record = $record + self::DEFAULTS;
		$this->query = $record['query'];
		$this->path = $record['path'];
		$this->page = max(1, $record['page']);
	
	}//end __construct()

	/**
	 * Build a query from request parameters `q`, `path` and `page`.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return self The query.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public static function fromArray(array $params): self {
		$page = 1;
		if (isset($params['page']) === true && is_numeric($params['page']) === true) {
			$page = (int) $params['page'];
		}

		return new self(record: [
			'query' => trim(self::stringOf(value: ($params['q'] ?? ''))),
			'path' => trim(self::stringOf(value: ($params['path'] ?? '')), '/'),
			'page' => $page,
		]);
	}//end fromArray()

	/**
	 * A request value as a string; anything that is not a scalar reads as empty.
	 *
	 * @param mixed $value The request value.
	 *
	 * @return string The string.
	 */
	private static function stringOf(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string) $value;
		}

		return '';
	}//end stringOf()

	/**
	 * The offset of the first candidate on this page.
	 *
	 * @return int The zero-based offset.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function offset(): int {
		return (($this->page - 1) * self::PER_PAGE);
	}//end offset()

	/**
	 * This query's page of an in-memory candidate list.
	 *
	 * @param array<int, array<string, mixed>> $candidates      Every candidate that matched, in order.
	 * @param UpstreamVersion                  $upstreamVersion The provider's current upstream version.
	 *
	 * @return BrowseResult The page this query asks for.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function pageOf(array $candidates, UpstreamVersion $upstreamVersion): BrowseResult {
		$list = array_values($candidates);
		return new BrowseResult(record: [
			'items' => array_slice($list, $this->offset(), self::PER_PAGE),
			'upstreamVersion' => $upstreamVersion,
			'query' => $this,
			'hasMore' => count($list) > ($this->offset() + self::PER_PAGE),
		]);
	}//end pageOf()
}//end class
