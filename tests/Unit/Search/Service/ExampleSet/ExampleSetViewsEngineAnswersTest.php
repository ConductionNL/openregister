<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Search\SeededViewStoreInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews;
use OCA\OpenRegister\Search\Service\SeededViewStore;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * What the example-set engine asks the views row kind besides writing:
 * its rows, noun, that it updates in place, whether an entry is lost, and reverting one.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
#[\PHPUnit\Framework\Attributes\UsesClass(SeededViewStore::class)]
class ExampleSetViewsEngineAnswersTest extends TestCase {

	private function views(?ViewMapperInterface $mapper = null): ExampleSetViews {
		$container = $this->createMock(ContainerInterface::class);
		$mapper  ??= $this->createMock(ViewMapperInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				SeededViewStoreInterface::class => new SeededViewStore(container: $container),
				ViewMapperInterface::class => $mapper,
			}
		);
		return new ExampleSetViews($container);
	}//end views()

	public function testItIsItsOwnRowsAndAViewThatUpdatesInPlace(): void {
		$views = $this->views();
		$this->assertSame($views, $views->rows());
		$this->assertSame('view', $views->noun());
		$this->assertSame('views', $views->part());
		$this->assertTrue($views->updatesInPlace());
	}//end testItIsItsOwnRowsAndAViewThatUpdatesInPlace()

	public function testAnEntryIsLostOnlyWhenItsViewCannotBeFoundWithoutRbacOrTenancy(): void {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('find')->willReturnCallback(static function ($id, bool $rbac, bool $tenancy): View {
			if ($rbac !== false || $tenancy !== false) {
				throw new RuntimeException('must read without rbac and tenancy');
			}

			if ($id === 'gone') {
				throw new DoesNotExistException('gone');
			}

			return new View();
		});
		$views = $this->views($mapper);

		$this->assertFalse($views->lost(['uuid' => 'here']));
		$this->assertTrue($views->lost(['uuid' => 'gone']));
	}//end testAnEntryIsLostOnlyWhenItsViewCannotBeFoundWithoutRbacOrTenancy()

	public function testRevertDeletesTheViewItFinds(): void {
		$view = new View();
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->expects($this->once())->method('find')->with('v-1', false, false)->willReturn($view);
		$mapper->expects($this->once())->method('delete')->with($view)->willReturn($view);

		$this->assertSame('removed', $this->views($mapper)->revert(['uuid' => 'v-1']));
	}//end testRevertDeletesTheViewItFinds()

	public function testRevertOfAViewAlreadyGoneIsRemovedWithoutADelete(): void {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('find')->willThrowException(new DoesNotExistException('gone'));
		$mapper->expects($this->never())->method('delete');

		$this->assertSame('removed', $this->views($mapper)->revert(['uuid' => 'v-1']));
	}//end testRevertOfAViewAlreadyGoneIsRemovedWithoutADelete()

	public function testAFailedDeleteIsReportedAsFailed(): void {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('find')->willReturn(new View());
		$mapper->method('delete')->willThrowException(new RuntimeException('locked'));

		$this->assertSame('failed', $this->views($mapper)->revert(['uuid' => 'v-1']));
	}//end testAFailedDeleteIsReportedAsFailed()
}//end class
