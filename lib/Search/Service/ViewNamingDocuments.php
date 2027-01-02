<?php

/**
 * ViewNamingDocuments: every saved view as the document a rename preview reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\ViewNamingDocumentsInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the saved views the caller may read, as their query and presentation.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#1.2
 */
class ViewNamingDocuments implements ViewNamingDocumentsInterface {

	/**
	 * Constructor.
	 *
	 * @param ViewMapperInterface $views  The saved views.
	 * @param LoggerInterface     $logger Logs an unreadable list.
	 */
	public function __construct(
		private readonly ViewMapperInterface $views,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every readable saved view as a document; none when the list cannot be read.
	 *
	 * @return list<array{kind: string, id: mixed, name: string|null, content: array<mixed>}>
	 *
	 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#1.2
	 */
	#[\Override]
	public function namingDocuments(): array {
		$documents = [];
		foreach ($this->readableViews() as $view) {
			if (($view instanceof ViewInterface) === true) {
				$documents[] = self::documentOf(view: $view);
			}
		}

		return $documents;
	}//end namingDocuments()

	/**
	 * Every saved view, or none when the list cannot be read; the failure is
	 * logged, since the rename preview then does not check views.
	 *
	 * @return array<mixed> The views.
	 *
	 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#1.2
	 */
	private function readableViews(): array {
		try {
			return $this->views->findAll();
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ViewNamingDocuments] Could not list the saved views; the rename preview does not check them',
				context: ['error' => $e->getMessage()]
			);
			return [];
		}
	}//end readableViews()

	/**
	 * One saved view as a naming document: its uuid (else id), name, query and presentation.
	 *
	 * @param ViewInterface $view The saved view.
	 *
	 * @return array{kind: string, id: mixed, name: string|null, content: array<mixed>}
	 *
	 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#1.2
	 */
	private static function documentOf(ViewInterface $view): array {
		return [
			'kind'    => 'view',
			'id'      => ($view->getUuid() ?? $view->getId()),
			'name'    => $view->getName(),
			'content' => ['query' => ($view->getQuery() ?? []), 'presentation' => ($view->getPresentation() ?? [])],
		];
	}//end documentOf()
}//end class
