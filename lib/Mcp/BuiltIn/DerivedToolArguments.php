<?php

/**
 * Reads and checks the arguments of a schema-derived tool call.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction BV
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\BuiltIn;

use InvalidArgumentException;

/**
 * The paging, field and filter arguments of a derived tool call, split out of {@see SchemaDerivedToolProvider}.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */
final class DerivedToolArguments {

	/**
	 * What a derived read renders beyond the stored row: the schema's virtual
	 * (`materialise: false`) calculations, as `_extend=calculations` gives on REST.
	 * Without it an agent never sees a declared value such as a lead's staleness.
	 *
	 * @var list<string>
	 */
	public const READ_EXTEND = ['calculations'];

	/**
	 * The page window a `search` call asks for.
	 *
	 * @param array<string, mixed> $arguments The tool arguments, for `page` and `pageSize`.
	 *
	 * @return DerivedSearchPage
	 */
	public function page(array $arguments): DerivedSearchPage {
		return new DerivedSearchPage(
			page: $this->pageNumber(arguments: $arguments),
			pageSize: $this->pageSize(arguments: $arguments)
		);
	}//end page()
	/**
	 * The ObjectService query config of a page of filtered results.
	 *
	 * @param DerivedSearchPage    $window  The page window.
	 * @param array<string, mixed> $filters The declared filters asked for.
	 *
	 * @return array<string, mixed>
	 */
	public function windowConfig(DerivedSearchPage $window, array $filters): array {
		return [
			'limit' => $window->pageSize,
			'offset' => $window->offset(),
			'filters' => $filters,
			'extend' => self::READ_EXTEND,
		];
	}//end windowConfig()
	/**
	 * The optional field projection of a search: `fields` when it is a non-empty list, else nothing.
	 *
	 * @param array<string, mixed> $arguments The tool arguments, for `fields`.
	 *
	 * @return array<string, mixed>
	 */
	public function fieldsProjection(array $arguments): array {
		$fields = ($arguments['fields'] ?? null);
		if (is_array($fields) === true && count($fields) > 0) {
			return ['fields' => $fields];
		}

		return [];
	}//end fieldsProjection()
	/**
	 * The requested page, at least 1.
	 *
	 * @param array<string, mixed> $arguments Tool arguments.
	 *
	 * @return int The page.
	 */
	private function pageNumber(array $arguments): int {
		$page = (int)($arguments['page'] ?? 1);
		if ($page < 1) {
			$page = 1;
		}

		return $page;
	}//end pageNumber()
	/**
	 * The requested page size: the default when below 1, clamped to the maximum.
	 *
	 * @param array<string, mixed> $arguments Tool arguments.
	 *
	 * @return int The page size.
	 */
	private function pageSize(array $arguments): int {
		$pageSize = (int)($arguments['pageSize'] ?? DerivedToolDescriptors::DEFAULT_PAGE_SIZE);
		if ($pageSize < 1) {
			$pageSize = DerivedToolDescriptors::DEFAULT_PAGE_SIZE;
		}

		return min($pageSize, DerivedToolDescriptors::MAX_PAGE_SIZE);
	}//end pageSize()
	/**
	 * The requested search filters, refused when one is not declared by the schema.
	 *
	 * @param array<array-key, mixed> $declared  The filter names the schema declares.
	 * @param array<string, mixed> $arguments Tool arguments.
	 *
	 * @return array<string, mixed> The filters.
	 *
	 * @throws InvalidArgumentException If `filters` is not an object or names an undeclared property.
	 */
	public function filters(array $declared, array $arguments): array {
		$declaredFilters = $declared;

		$filters = ($arguments['filters'] ?? []);
		if (is_array($filters) === false) {
			throw new InvalidArgumentException('`filters` must be an object.');
		}

		foreach (array_keys($filters) as $filterKey) {
			if (in_array($filterKey, $declaredFilters, true) === false) {
				throw new InvalidArgumentException(
					sprintf('Undeclared search filter "%s". Declared filters: [%s].', (string)$filterKey, implode(', ', $declaredFilters))
				);
			}
		}

		return $filters;
	}//end filters()
	/**
	 * Assert a parameter is present in arguments.
	 *
	 * @param array<string, mixed> $arguments Tool arguments.
	 * @param string $param Required parameter name.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If parameter is missing.
	 */
	public function requireParam(array $arguments, string $param): void {
		if (isset($arguments[$param]) === false) {
			throw new InvalidArgumentException('Missing required parameter: ' . $param);
		}
	}//end requireParam()

}//end class
