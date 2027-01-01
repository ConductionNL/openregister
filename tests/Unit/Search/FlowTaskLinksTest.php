<?php

/**
 * Unit tests for FlowTaskLinks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Search\FlowTaskEntries;
use OCA\OpenRegister\Search\FlowTaskLinks;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A flow task search result opens in the subject app when it registered a task route, else on the task page.
 *
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
 */
#[CoversClass(\OCA\OpenRegister\Search\FlowTaskLinks::class)]
#[CoversMethod(\OCA\OpenRegister\Search\FlowTaskEntries::class, 'heading')]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\FlowTaskEntries::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FlowTaskLinksTest extends TestCase {

	/**
	 * The links over a route generator that names the route and the uuid it was given.
	 *
	 * @param AppDeepLinksInterface|null $deepLinks The deep link registry, if any.
	 *
	 * @return FlowTaskLinks
	 */
	private function links(?AppDeepLinksInterface $deepLinks = null): FlowTaskLinks {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(static fn (string $route, array $params): string => $route . '/' . $params['uuid']);

		return new FlowTaskLinks($urls, $deepLinks);
	}//end links()

	/**
	 * Without a deep link registry every task opens on OpenRegister's task page.
	 *
	 * @return void
	 */
	public function testWithoutARegistryTheTaskPageOpens(): void {
		$this->assertSame('openregister.task.open/t-1', $this->links()->forRow(['uuid' => 't-1', 'registerId' => 4, 'schemaId' => 17]));
	}//end testWithoutARegistryTheTaskPageOpens()

	/**
	 * A registered app route wins over the task page and receives the whole row.
	 *
	 * @return void
	 */
	public function testTheAppsOwnRouteWins(): void {
		$row       = ['uuid' => 't-1', 'registerId' => '4', 'schemaId' => '17'];
		$deepLinks = $this->createMock(AppDeepLinksInterface::class);
		$deepLinks->expects($this->once())->method('resolveTaskUrl')->with(4, 17, $row)->willReturn('/apps/dossiq/#/tasks/t-1');

		$this->assertSame('/apps/dossiq/#/tasks/t-1', $this->links($deepLinks)->forRow($row));
	}//end testTheAppsOwnRouteWins()

	/**
	 * A row without numeric register and schema ids never asks the registry.
	 *
	 * @return void
	 */
	public function testARowWithoutIdsNeverAsksTheRegistry(): void {
		$deepLinks = $this->createMock(AppDeepLinksInterface::class);
		$deepLinks->expects($this->never())->method('resolveTaskUrl');

		$this->assertSame('openregister.task.open/t-2', $this->links($deepLinks)->forRow(['uuid' => 't-2', 'registerId' => 'abc']));
	}//end testARowWithoutIdsNeverAsksTheRegistry()

	/**
	 * A registry that answers empty or fails falls back to the task page.
	 *
	 * @return void
	 */
	public function testAnEmptyOrFailingRegistryFallsBackToTheTaskPage(): void {
		$deepLinks = $this->createMock(AppDeepLinksInterface::class);
		$answers   = ['', null, new RuntimeException('down')];
		$deepLinks->method('resolveTaskUrl')->willReturnCallback(static function () use (&$answers): ?string {
			$answer = array_shift($answers);
			if ($answer instanceof RuntimeException) {
				throw $answer;
			}

			return $answer;
		});
		$links = $this->links($deepLinks);

		foreach (['t-3', 't-4', 't-5'] as $uuid) {
			$this->assertSame('openregister.task.open/' . $uuid, $links->forRow(['uuid' => $uuid, 'registerId' => 1, 'schemaId' => 2]));
		}
	}//end testAnEmptyOrFailingRegistryFallsBackToTheTaskPage()

	/**
	 * A row without a uuid still gets the task page route, with an empty uuid.
	 *
	 * @return void
	 */
	public function testARowWithoutAUuidGetsAnEmptyOne(): void {
		$this->assertSame('openregister.task.open/', $this->links()->forRow([]));
	}//end testARowWithoutAUuidGetsAnEmptyOne()

	/**
	 * The heading of the results is the translated word Tasks.
	 *
	 * @return void
	 */
	public function testTheHeadingIsTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())->method('t')->with('Tasks')->willReturn('Taken');

		$this->assertSame('Taken', (new FlowTaskEntries($l10n, $this->createMock(IDateTimeFormatter::class)))->heading());
	}//end testTheHeadingIsTranslated()
}//end class
