<?php

/**
 * OpenRegister KanbanGrouping
 *
 * Resolves the schema a kanban board groups on and refuses a grouping the
 * caller may not read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;

/**
 * The grouping property of a kanban board: its enum, after the access check.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-kanban-columns-and-cards-req-view-kanban-02
 */
class KanbanGrouping {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface        $schemaMapper    Schema mapper for the grouped property.
	 * @param PropertyAccessInterface      $propertyRbac    Judges whether the caller may group on a governed property.
	 * @param RegisterMapperInterface|null $registerMapper  Reads the board's register for a register-scoped schema slug.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly PropertyAccessInterface $propertyRbac,
		private readonly ?RegisterMapperInterface $registerMapper = null,
	) {
	}//end __construct()

	/**
	 * Read a kanban view's config, refusing a view that is not a usable kanban board.
	 *
	 * @param View $view The view.
	 *
	 * @return array<string, mixed> The kanban config, with a non-empty string groupByField.
	 *
	 * @throws InvalidArgumentException If the view is not a kanban view or has no groupByField.
	 */
	public function config(View $view): array {
		$presentation = $view->getPresentation();
		$viewType = $presentation['viewType'] ?? 'table';
		if ($viewType !== 'kanban') {
			throw new InvalidArgumentException('View is not a kanban view (viewType is "' . $viewType . '")');
		}

		$kanbanConfig = $presentation['kanban'] ?? [];
		$groupByField = $kanbanConfig['groupByField'] ?? null;
		if (is_string($groupByField) === false || $groupByField === '') {
			throw new InvalidArgumentException('Kanban view is missing kanban.groupByField');
		}

		return $kanbanConfig;
	}//end config()


	/**
	 * The register and schema references a view's query names.
	 *
	 * @param array<string, mixed> $query The view's stored query.
	 * @param string               $kind  The view kind, for the refusal message.
	 *
	 * @return array{0: mixed, 1: mixed} The register and schema references.
	 *
	 * @throws InvalidArgumentException If the query names no register or no schema.
	 */
	public function scopeOf(array $query, string $kind): array {
		$registerRef = $query['registers'][0] ?? null;
		$schemaRef = $query['schemas'][0] ?? null;
		if ($registerRef === null || $schemaRef === null) {
			throw new InvalidArgumentException($kind . ' view requires a register and schema in its query');
		}

		return [$registerRef, $schemaRef];
	}//end scopeOf()

	/**
	 * The grouped property's `enum`, if any, once the caller is allowed to group on it.
	 *
	 * @param mixed  $registerRef   The board's register reference.
	 * @param mixed  $schemaRef     The board's schema reference.
	 * @param string $groupByField  The grouping property.
	 *
	 * @return mixed The grouped property's `enum`, if any.
	 *
	 * @throws InvalidArgumentException If the caller may not see the property's values.
	 */
	public function enumOf(mixed $registerRef, mixed $schemaRef, string $groupByField): mixed {
		// The board's own register first: the same register setSchema() resolves
		// the slug in, so the grouping and the cards name one schema.
		$schema = (new SchemaRefInRegister(schemas: $this->schemaMapper, registers: $this->registerMapper))
			->find(schemaRef: $schemaRef, register: $registerRef);

		// 🔴 A COLUMN HEADING IS A VALUE. This board is one column per DISTINCT
		// VALUE of `groupByField`, so a governed grouping property becomes a row
		// of headings naming every value it holds, to anybody who may open the
		// view. The cards inside the columns are stripped correctly by the
		// render path, which is exactly what makes this hard to notice: the
		// board looks empty and correct while its headings are the leak.
		if ($this->propertyRbac->maySummariseValues(schema: $schema, property: $groupByField) === false) {
			throw new InvalidArgumentException(
				sprintf(
					'This board groups on \'%s\', which you may not read, so it cannot be drawn for you.',
					$groupByField
				)
			);
		}

		return $schema->getProperties()[$groupByField]['enum'] ?? null;
	}//end enumOf()
}//end class
