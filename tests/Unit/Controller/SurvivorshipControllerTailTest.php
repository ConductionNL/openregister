<?php

/**
 * Tail test for SurvivorshipController: an object without a schema keeps its overrides in the default field.
 *
 * With no schema reference on the object there is no survivorship configuration
 * to read, so no schema is looked up and the override is written under the
 * default `attributeOverrides` field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/mdm-survivorship-override/tasks.md#1.4
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\SurvivorshipController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Tests\Unit\Controller\Support\SurvivorshipControllerFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(SurvivorshipController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SurvivorshipControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Survivorship\MasterRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
final class SurvivorshipControllerTailTest extends TestCase {

	public function testAnObjectWithoutASchemaKeepsItsOverrideInTheDefaultField(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnMap(
			[
				['attribute', '', 'legalName'],
				['clear', false, false],
				['value', null, 'Steward Co'],
				['rationale', null, null],
			]
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setObject(['legalName' => 'Gold Co']);
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($object);
		$objects->expects($this->once())->method('saveObject')
			->with($this->callback(static fn (ObjectEntity $saved): bool => ($saved->getObject()['attributeOverrides']['legalName']['value'] ?? null) === 'Steward Co'))
			->willReturnArgument(0);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->expects($this->never())->method('find');

		$controller = SurvivorshipControllerFactory::create(
			$request,
			$objects,
			$schemas,
			$this->createMock(SourceRecordResolver::class),
			$session
		);

		$response = $controller->override('obj-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('obj-1', $response->getData()['id']);
	}
}
