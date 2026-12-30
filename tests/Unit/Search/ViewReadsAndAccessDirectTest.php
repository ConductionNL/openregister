<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\ViewService;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * ViewService::findById and ::findAllFor (reads for a caller that judged access itself) and
 * View::setAccess (the caller's access, per request, in the serialised `@self`).
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewReadsAndAccessDirectTest extends TestCase {

	private function service(ViewMapperInterface $mapper): ViewService {
		return new ViewService(viewMapper: $mapper, logger: $this->createMock(LoggerInterface::class), edits: new \OCA\OpenRegister\Search\Service\ViewEditApplier(viewMapper: $mapper, viewAlerts: new \OCA\OpenRegister\Service\View\ViewAlertDeclarations(), presentationRules: new \OCA\OpenRegister\Search\Service\ViewPresentationRules(schemaMapper: $this->createMock(SchemaMapperInterface::class), objectAccess: new \OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess())));
	}//end service()

	public function testFindByIdReadsTheViewWithoutJudgingTheCaller(): void {
		$view = new View();
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->expects($this->once())->method('find')->with('v-1')->willReturn($view);
		$this->assertSame($view, $this->service($mapper)->findById('v-1'));
	}//end testFindByIdReadsTheViewWithoutJudgingTheCaller()

	public function testFindByIdLetsAMissingViewSurface(): void {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('find')->willThrowException(new DoesNotExistException('no view'));
		$this->expectException(DoesNotExistException::class);
		$this->service($mapper)->findById(9);
	}//end testFindByIdLetsAMissingViewSurface()

	public function testFindAllForListsWhatTheReachSees(): void {
		$reach = new ViewerReach('ann', ['kcc'], false);
		$views = [new View(), new View()];
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->expects($this->once())->method('findAllFor')->with($reach)->willReturn($views);
		$this->assertSame($views, $this->service($mapper)->findAllFor($reach));
	}//end testFindAllForListsWhatTheReachSees()

	public function testTheCallersAccessIsSerialisedAndNeverStored(): void {
		$view = new View();
		$this->assertNull($view->jsonSerialize()['@self']['access'], 'absent, not guessed, when nobody resolved it');

		$view->setAccess('write');
		$this->assertSame('write', $view->getAccess());
		$this->assertSame('write', $view->jsonSerialize()['@self']['access']);
		$this->assertArrayNotHasKey('access', $view->getUpdatedFields(), 'a per-request decoration is not a column change');

		$view->setAccess(null);
		$this->assertNull($view->getAccess());
	}//end testTheCallersAccessIsSerialisedAndNeverStored()
}//end class
