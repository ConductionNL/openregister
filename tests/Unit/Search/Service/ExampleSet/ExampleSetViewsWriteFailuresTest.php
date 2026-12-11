<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\ExampleSet;

use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViewIds;
use OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews;
use OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViewOwner;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewService;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetBackgroundRun;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRow;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetActingAs;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;

/**
 * A seeded view that already exists is updated where it is, a record entry whose view is gone is written again,
 * and a write or update the view service refuses answers its reason instead of an entry.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
 */
#[CoversClass(ExampleSetViews::class)]
#[UsesClass(View::class)]
#[UsesClass(ExampleSetViewIds::class)]
#[UsesClass(ExampleSetViewOwner::class)]
#[UsesClass(ViewAudience::class)]
#[UsesClass(ViewDefinition::class)]
#[UsesClass(ViewEdit::class)]
#[UsesClass(ExampleSetActingAs::class)]
#[UsesClass(ExampleSetBackgroundRun::class)]
#[UsesClass(ExampleSetRow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViewIds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViewOwner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewAudience::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewDefinition::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewEdit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\SeededViewStore::class)]
final class ExampleSetViewsWriteFailuresTest extends TestCase {

	private ViewService&MockObject $service;

	private ViewMapperInterface&MockObject $mapper;

	/**
	 * Uuids the mapper finds.
	 *
	 * @var list<string>
	 */
	private array $stored = [];

	protected function setUp(): void {
		$this->service = $this->createMock(ViewService::class);
		$this->mapper  = $this->createMock(ViewMapperInterface::class);
		$this->mapper->method('find')->willReturnCallback(
			function (string|int $id): View {
				if (in_array($id, $this->stored, true) === false) {
					throw new DoesNotExistException('no view');
				}

				return new View();
			}
		);
	}//end setUp()

	private function views(): ExampleSetViews {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				ViewService::class => $this->service,
				ViewMapperInterface::class => $this->mapper,
				\OCA\OpenRegister\Kernel\Contracts\Search\SeededViewStoreInterface::class => new \OCA\OpenRegister\Search\Service\SeededViewStore(container: $container),
				// A web request: the set does not act as the owner, so every call runs in the current context.
				ExampleSetActingAs::class => new ExampleSetActingAs(
					userSession: $this->createMock(IUserSession::class),
					userManager: $this->createMock(IUserManager::class),
					cli: false
				),
			}
		);

		return new ExampleSetViews(container: $container);
	}//end views()

	private static function row(): ExampleSetRow {
		return new ExampleSetRow(app: 'dossiq', key: 'open-cases', data: ['name' => 'Open cases', 'owner' => 'ann']);
	}//end row()

	public function testWritingAViewThatAlreadyExistsRevisesItUnderItsUuid(): void {
		$uuid = ExampleSetViewIds::uuidFor(app: 'dossiq', key: 'open-cases');
		$this->stored = [$uuid];
		$this->service->expects($this->never())->method('create');
		$this->service->expects($this->once())->method('revise')->with($uuid, $this->anything())->willReturn(new View());

		$this->assertSame(['error' => '', 'entry' => ['uuid' => $uuid]], $this->views()->write(self::row()));
	}//end testWritingAViewThatAlreadyExistsRevisesItUnderItsUuid()

	public function testAWriteTheServiceRefusesAnswersItsReason(): void {
		$this->service->method('create')->willThrowException(new \InvalidArgumentException('query names an unknown register'));
		$this->mapper->expects($this->never())->method('update');

		$this->assertSame(['error' => 'query names an unknown register', 'entry' => null], $this->views()->write(self::row()));
	}//end testAWriteTheServiceRefusesAnswersItsReason()

	public function testAnUpdateWhoseViewIsGoneWritesItAgain(): void {
		$uuid = ExampleSetViewIds::uuidFor(app: 'dossiq', key: 'open-cases');
		$created = new View();
		$this->service->expects($this->never())->method('revise');
		$this->service->expects($this->once())->method('create')->willReturn($created);
		$this->mapper->expects($this->once())->method('update')->with($created)->willReturn($created);

		$this->assertSame(['error' => '', 'entry' => ['uuid' => $uuid]], $this->views()->update([], self::row()));
		$this->assertSame($uuid, $created->getUuid());
	}//end testAnUpdateWhoseViewIsGoneWritesItAgain()

	public function testAnUpdateTheServiceRefusesAnswersItsReason(): void {
		$this->stored = ['kept-uuid'];
		$this->service->method('revise')->willThrowException(new \RuntimeException('view is locked'));

		$this->assertSame(['error' => 'view is locked', 'entry' => null], $this->views()->update(['uuid' => 'kept-uuid'], self::row()));
	}//end testAnUpdateTheServiceRefusesAnswersItsReason()
}//end class
