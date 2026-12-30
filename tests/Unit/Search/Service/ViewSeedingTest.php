<?php

/**
 * ViewSeeding writes a view from declared fields through the view service and store, under the caller's uuid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\Search\ViewSeedInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\SearchWiring;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewSeeding;
use OCA\OpenRegister\Search\Service\ViewService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(ViewSeeding::class)]
#[UsesClass(View::class)]
#[UsesClass(ViewAudience::class)]
#[UsesClass(ViewDefinition::class)]
#[UsesClass(ViewEdit::class)]
final class ViewSeedingTest extends TestCase {

	private ViewService&MockObject $service;

	private ViewMapperInterface&MockObject $mapper;

	protected function setUp(): void {
		$this->service = $this->createMock(ViewService::class);
		$this->mapper  = $this->createMock(ViewMapperInterface::class);
	}

	private function seeding(): ViewSeeding {
		return new ViewSeeding(service: $this->service, mapper: $this->mapper);
	}

	public function testSearchBindsThePortToTheSeeding(): void {
		$this->assertSame(ViewSeeding::class, SearchWiring::bindings()[ViewSeedInterface::class] ?? null);
		$this->assertInstanceOf(ViewSeedInterface::class, $this->seeding());
	}

	public function testSeedCreatesTheDeclaredViewAndStoresItUnderTheUuid(): void {
		$created = new View();
		$edit    = null;
		$this->service->expects($this->once())->method('create')->willReturnCallback(
			function (ViewEdit $given) use ($created, &$edit): View {
				$edit = $given;
				return $created;
			}
		);
		$this->mapper->expects($this->once())->method('update')->with($created)->willReturn($created);

		$this->seeding()->seed(
			uuid: 'v-1',
			data: [
				'name'         => 'Lindelaan',
				'owner'        => 'esra',
				'isPublic'     => true,
				'query'        => ['search' => 'Lindelaan'],
				'presentation' => ['columns' => ['name']],
				'alert'        => ['operator' => 'gte', 'threshold' => 12],
				'sharedWith'   => [['user' => 'ann'], ['group' => 'staff', 'mode' => 'write']],
			]
		);

		$this->assertSame('v-1', $created->getUuid());
		$this->assertInstanceOf(ViewEdit::class, $edit);
		$this->assertSame('Lindelaan', $edit->definition->name);
		$this->assertSame('', $edit->definition->description);
		$this->assertSame(['search' => 'Lindelaan'], $edit->definition->query);
		$this->assertSame(['columns' => ['name']], $edit->definition->presentation);
		$this->assertSame('esra', $edit->audience->owner);
		$this->assertTrue($edit->audience->isPublic);
		$this->assertFalse($edit->audience->isDefault);
		$this->assertSame([['user' => 'ann', 'mode' => 'read'], ['group' => 'staff', 'mode' => 'write']], $edit->audience->sharedWith);
		$this->assertSame(['operator' => 'gte', 'threshold' => 12], $edit->alert);
	}

	public function testAViewWithoutOptionalFieldsIsPrivateWithoutPresentationOrAlert(): void {
		$this->service->expects($this->once())->method('revise')->with(
			'v-2',
			$this->callback(
				static fn (ViewEdit $edit): bool => $edit->definition->presentation === null
					&& $edit->alert === null
					&& $edit->audience->isPublic === false
					&& $edit->audience->sharedWith === []
					&& $edit->definition->query === []
			)
		)->willReturn(new View());

		$this->seeding()->reseed(uuid: 'v-2', data: ['name' => 'Open', 'owner' => 'ann', 'isPublic' => 'yes']);
	}

	public function testStoredReadsWithoutRbacOrTenancyAndAnswersNullWhenMissing(): void {
		$view = new View();
		$this->mapper->method('find')->willReturnCallback(
			static function ($id, bool $rbac, bool $tenancy) use ($view): View {
				if ($rbac !== false || $tenancy !== false || $id !== 'here') {
					throw new DoesNotExistException('no view');
				}

				return $view;
			}
		);

		$this->assertSame($view, $this->seeding()->stored(uuid: 'here'));
		$this->assertNull($this->seeding()->stored(uuid: 'gone'));
	}

	public function testRemoveDeletesTheViewItFindsWithoutRbacOrTenancy(): void {
		$view = new View();
		$this->mapper->expects($this->once())->method('find')->with('v-3', false, false)->willReturn($view);
		$this->mapper->expects($this->once())->method('delete')->with($view)->willReturn($view);

		$this->seeding()->remove(uuid: 'v-3');
	}

	public function testRemoveOfAMissingViewThrows(): void {
		$this->mapper->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->mapper->expects($this->never())->method('delete');

		$this->expectException(DoesNotExistException::class);
		$this->seeding()->remove(uuid: 'v-4');
	}
}//end class
