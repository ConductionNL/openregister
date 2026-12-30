<?php

/**
 * OfficialsReader reads a groups or a schema source and leaves failures to its caller (REQ-DKP-001).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-1.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Anonymisation\OfficialsDirectory;
use OCA\OpenRegister\Service\Anonymisation\OfficialsReader;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

class OfficialsReaderTest extends TestCase {

	public function testAnUnknownSourceTypeListsNoOfficialsWithoutReadingAnything(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('get');
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertSame([], (new OfficialsReader($groups, $container))->read(source: ['type' => 'ldap']));
		$this->assertSame([], (new OfficialsReader($groups, $container))->read(source: []));
	}//end testAnUnknownSourceTypeListsNoOfficialsWithoutReadingAnything()

	public function testAGroupWithAnUnknownCapacityIsLeftOut(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getDisplayName')->willReturn('P. de Vries');
		$college = $this->createMock(IGroup::class);
		$college->method('getUsers')->willReturn([$user]);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturn($college);

		$officials = (new OfficialsReader($groups, $this->createMock(ContainerInterface::class)))->read(
			source: ['type' => 'groups', 'groups' => ['college' => 'koning', 'raad' => 'public-office']]
		);

		$this->assertSame([['name' => 'P. de Vries', 'capacity' => 'public-office']], $officials);
	}//end testAGroupWithAnUnknownCapacityIsLeftOut()

	public function testASchemaSourceIsReadUpToTheLimitAsTheSystem(): void {
		$objectService = $this->createMock(ObjectOperationsInterface::class);
		$objectService->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => '5', 'schema' => '9'], 'limit' => 1000], false, false)
			->willReturn([['name' => 'J. Bakker', 'capacity' => 'professional']]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objectService);

		$officials = (new OfficialsReader($this->createMock(IGroupManager::class), $container))->read(
			source: ['type' => 'schema', 'register' => '5', 'schema' => '9', 'nameProperty' => 'name', 'capacityProperty' => 'capacity']
		);

		$this->assertSame([['name' => 'J. Bakker', 'capacity' => 'professional']], $officials);
		$this->assertSame(OfficialsReader::LIMIT, OfficialsDirectory::LIMIT);
	}//end testASchemaSourceIsReadUpToTheLimitAsTheSystem()

	public function testAnUnreadableSourceThrowsToItsCaller(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('register gone'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('register gone');

		(new OfficialsReader($this->createMock(IGroupManager::class), $container))->read(
			source: ['type' => 'schema', 'register' => '5', 'schema' => '9', 'nameProperty' => 'name', 'capacityProperty' => 'capacity']
		);
	}//end testAnUnreadableSourceThrowsToItsCaller()
}//end class
