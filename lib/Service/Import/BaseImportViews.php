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

use OCA\OpenRegister\Kernel\Contracts\ViewCreatorInterface;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewEdit;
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
	 * @param ViewCreatorInterface $views  Saves the views.
	 * @param LoggerInterface $logger Notes a view that could not be saved.
	 */
	public function __construct(
		private readonly ViewCreatorInterface $views,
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
		$result = ['saved' => 0, 'failed' => 0, 'ids' => []];
		foreach ($set->tables as $table) {
			$schemaId = ($schemaIds[$table->name] ?? null);
			if ($schemaId === null) {
				continue;
			}

			foreach ($table->views as $name) {
				try {
					$view = $this->views->create(
						edit: new ViewEdit(
							definition: new ViewDefinition(
								name: $name,
								description: $table->name,
								query: [
									'registers'     => [$registerId],
									'schemas'       => [(int) $schemaId],
									'source'        => 'auto',
									'searchTerms'   => [],
									'facetFilters'  => [],
									'enabledFacets' => [],
								]
							),
							audience: new ViewAudience(owner: $owner)
						)
					);
					$result['saved']++;
					$result['ids'][] = (int) $view->getId();
				} catch (Throwable $error) {
					$result['failed']++;
					$this->logger->warning(
						message: '[BaseImportViews] View "'.$name.'" of table "'.$table->name.'" was not saved: '.$error->getMessage()
					);
				}
			}//end foreach
		}//end foreach

		return $result;
	}//end save()
}//end class
