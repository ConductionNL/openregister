<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\Search\SeededViewStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\SearchWiring;
use OCA\OpenRegister\Search\Service\SeededViewStore;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Each seeded-view write is the view service or view mapper call the example set made itself.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
#[CoversClass(SeededViewStore::class)]
#[UsesClass(View::class)]
#[UsesClass(ViewAudience::class)]
#[UsesClass(ViewDefinition::class)]
#[UsesClass(ViewEdit::class)]
final class SeededViewStoreTest extends TestCase {

	private ViewService&MockObject $service;

	private ViewMapperInterface&MockObject $mapper;

	protected function setUp(): void {
		$this->service = $this->createMock(ViewService::class);
		$this->mapper  = $this->createMock(ViewMapperInterface::class);
	}//end setUp()

	private function store(): SeededViewStore {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				ViewService::class => $this->service,
				ViewMapperInterface::class => $this->mapper,
			}
		);

		return new SeededViewStore(container: $container);
	}//end store()

	private static function edit(): ViewEdit {
		return new ViewEdit(
			definition: new ViewDefinition(name: 'Open cases', description: '', query: [], presentation: null),
			audience: new ViewAudience(owner: 'ann', isPublic: false, isDefault: false, sharedWith: []),
			alert: null
		);
	}//end edit()

	public function testSearchBindsThePortToTheStore(): void {
		$this->assertSame(SeededViewStore::class, SearchWiring::BINDINGS[SeededViewStoreInterface::class]);
	}//end testSearchBindsThePortToTheStore()

	public function testCreateGoesThroughTheServiceThenStoresTheViewUnderItsUuid(): void {
		$edit    = self::edit();
		$created = new View();
		$this->service->expects($this->once())->method('create')->with($edit)->willReturn($created);
		$this->mapper->expects($this->once())->method('update')->with($created)->willReturn($created);

		$this->assertSame($created, $this->store()->createWithUuid(edit: $edit, uuid: 'u-1'));
		$this->assertSame('u-1', $created->getUuid());
	}//end testCreateGoesThroughTheServiceThenStoresTheViewUnderItsUuid()

	public function testReviseGoesThroughTheService(): void {
		$edit    = self::edit();
		$revised = new View();
		$this->service->expects($this->once())->method('revise')->with('u-1', $edit)->willReturn($revised);

		$this->assertSame($revised, $this->store()->revise(id: 'u-1', edit: $edit));
	}//end testReviseGoesThroughTheService()

	public function testFindReadsWithoutRbacOrTenancy(): void {
		$view = new View();
		$this->mapper->expects($this->once())->method('find')->with('u-1', false, false)->willReturn($view);

		$this->assertSame($view, $this->store()->findUnscoped(id: 'u-1'));
	}//end testFindReadsWithoutRbacOrTenancy()

	public function testDeleteGoesThroughTheMapper(): void {
		$view = new View();
		$this->mapper->expects($this->once())->method('delete')->with($view)->willReturn($view);

		$this->assertSame($view, $this->store()->delete(view: $view));
	}//end testDeleteGoesThroughTheMapper()

	public function testDeleteRefusesAViewTheStoreDidNotHandOut(): void {
		$this->mapper->expects($this->never())->method('delete');
		$this->expectException(\InvalidArgumentException::class);

		$this->store()->delete(view: $this->createMock(ViewInterface::class));
	}//end testDeleteRefusesAViewTheStoreDidNotHandOut()
}//end class
