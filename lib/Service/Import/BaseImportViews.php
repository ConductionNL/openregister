<?php

/**
 * BaseImportViews: carries a base's record views over as saved views.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\PrivateViewCreatorInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Saves one view per record view of each imported table (REQ-WBB-001, task 3.1).
 *
 * Each view is named after the source view, owned by the administrator who
 * imported the base, private, and lists the objects of the table's new type
 * in its register. The source view's filters, sorts, hidden fields and layout
 * are not carried over: the products describe them in their own terms, and a
 * view that shows all records is safer than one that silently drops some.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
class BaseImportViews {

	/**
	 * Constructor.
	 *
	 * @param PrivateViewCreatorInterface $views  Saves the views.
	 * @param LoggerInterface             $logger Notes a view that could not be saved.
	 */
	public function __construct(
		private readonly PrivateViewCreatorInterface $views,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Save the views of every imported table.
	 *
	 * @param BaseSet            $set        The base that was imported.
	 * @param int                $registerId The register it became.
	 * @param array<string, int> $schemaIds  The type each table became, by table name.
	 * @param string             $owner      Who imported it.
	 *
	 * @return array{saved: int, failed: int, ids: array<int, int>} How many views were saved, how many were not, and the ids saved.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function save(BaseSet $set, int $registerId, array $schemaIds, string $owner): array {
		$outcomes = [];
		foreach ($set->tables as $table) {
			$schemaId = ($schemaIds[$table->name] ?? null);
			if ($schemaId !== null) {
				$query = self::viewQuery(registerId: $registerId, schemaId: (int) $schemaId);
				array_push($outcomes, ...$this->saveTableViews(table: $table, query: $query, owner: $owner));
			}
		}

		$ids = array_values(array_filter($outcomes, static fn (?int $id): bool => $id !== null));

		return ['saved' => count($ids), 'failed' => count($outcomes) - count($ids), 'ids' => $ids];
	}//end save()

	/**
	 * The saved-search query of a view over one imported table.
	 *
	 * @param int $registerId The register the base became.
	 * @param int $schemaId   The type the table became.
	 *
	 * @return array<string, mixed> The query.
	 */
	private static function viewQuery(int $registerId, int $schemaId): array {
		return [
			'registers'     => [$registerId],
			'schemas'       => [$schemaId],
			'source'        => 'auto',
			'searchTerms'   => [],
			'facetFilters'  => [],
			'enabledFacets' => [],
		];
	}//end viewQuery()

	/**
	 * Save every view of one table, the table's name as each view's description;
	 * a view that cannot be saved is noted in the log and counted as null.
	 *
	 * @param BaseTable            $table The imported table.
	 * @param array<string, mixed> $query The query of its views.
	 * @param string               $owner Who imported it.
	 *
	 * @return array<int, int|null> Per view, in order, the saved id or null when it was not saved.
	 */
	private function saveTableViews(BaseTable $table, array $query, string $owner): array {
		$outcomes = [];
		foreach ($table->views as $name) {
			$outcomes[] = $this->saveView(table: $table, name: $name, query: $query, owner: $owner);
		}

		return $outcomes;
	}//end saveTableViews()

	/**
	 * Save one view of a table, the table's name as its description;
	 * a view that cannot be saved is noted in the log and returns null.
	 *
	 * @param BaseTable            $table The imported table.
	 * @param string               $name  The view's name.
	 * @param array<string, mixed> $query The query of the view.
	 * @param string               $owner Who imported it.
	 *
	 * @return int|null The saved id, or null when it was not saved.
	 */
	private function saveView(BaseTable $table, string $name, array $query, string $owner): ?int {
		try {
			return $this->views->createPrivateView(
				view: ['name' => $name, 'description' => $table->name, 'query' => $query],
				owner: $owner
			);
		} catch (Throwable $error) {
			$this->logger->warning(
				message: '[BaseImportViews] View "'.$name.'" of table "'.$table->name.'" was not saved: '.$error->getMessage()
			);
			return null;
		}
	}//end saveView()
}//end class
