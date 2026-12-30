<?php

/**
 * Unit tests for ViewNamingDocuments.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\ViewNamingDocuments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-rename-without-loss/tasks.md#1.2
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\ViewNamingDocuments::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
class ViewNamingDocumentsTest extends TestCase {

	public function testEverySavedViewIsADocumentOfItsQueryAndPresentation(): void {
		$view = new View();
		$view->setUuid('v-1');
		$view->setName('Open meldingen');
		$view->setQuery(['_order' => ['omschrijving' => 'asc']]);
		$view->setPresentation(['columns' => ['omschrijving']]);
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('findAll')->willReturn([$view, 'not-a-view']);

		$this->assertSame(
			[[
				'kind' => 'view',
				'id' => 'v-1',
				'name' => 'Open meldingen',
				'content' => ['query' => ['_order' => ['omschrijving' => 'asc']], 'presentation' => ['columns' => ['omschrijving']]],
			]],
			(new ViewNamingDocuments($mapper, $this->createMock(LoggerInterface::class)))->namingDocuments()
		);
	}

	public function testAViewWithoutUuidQueryOrPresentationIsNamedByIdWithEmptyContent(): void {
		$view = new View();
		$view->setId(7);
		$view->setName('Leeg');
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('findAll')->willReturn([$view]);

		$this->assertSame(
			[['kind' => 'view', 'id' => 7, 'name' => 'Leeg', 'content' => ['query' => [], 'presentation' => []]]],
			(new ViewNamingDocuments($mapper, $this->createMock(LoggerInterface::class)))->namingDocuments()
		);
	}

	public function testANonViewBetweenViewsLeavesAListAndAViewWithoutUuidOrQueryFallsBack(): void {
		$first = new View();
		$first->setUuid('v-1');
		$first->setName('First');
		$bare = new View();
		$bare->setId(7);
		$bare->setName('Bare');
		$bare->setQuery(null);
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('findAll')->willReturn([$first, 'not-a-view', $bare]);

		$documents = (new ViewNamingDocuments($mapper, $this->createMock(LoggerInterface::class)))->namingDocuments();

		$this->assertSame([0, 1], array_keys($documents));
		$this->assertSame(['kind' => 'view', 'id' => 7, 'name' => 'Bare', 'content' => ['query' => [], 'presentation' => []]], $documents[1]);
	}

	public function testAnUnreadableListGivesNoDocumentsAndIsLogged(): void {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('findAll')->willThrowException(new \Exception('no read permission'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertSame([], (new ViewNamingDocuments($mapper, $logger))->namingDocuments());
	}
}
