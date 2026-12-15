<?php

/**
 * Tail tests for GenericObjectShareableConfigType: bundle entries that are not objects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Config\Types;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Config\Types\GenericObjectShareableConfigType;
use OCA\OpenRegister\Service\Config\Types\ShareableTypeIdentity;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Only array entries of a bundle are installed.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(GenericObjectShareableConfigType::class)]
#[UsesClass(ShareableTypeIdentity::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(ObjectSaveOptions::class)]
#[UsesClass(ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
final class GenericObjectShareableConfigTypeTailTest extends TestCase {

	/**
	 * A scalar entry is skipped; the object entry beside it is saved once.
	 *
	 * @return void
	 */
	public function testAScalarBundleEntryIsSkipped(): void {
		$saved = new ObjectEntity();
		$saved->setUuid('new');
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('saveObject')
			->with(['name' => 'Imported'], $this->isInstanceOf(ObjectSaveOptions::class))
			->willReturn($saved);
		$type = new GenericObjectShareableConfigType(
			$objects,
			new ShareableTypeIdentity('procest.casetype', 'Case type (Procest)', 'procest-casetype'),
			'procest',
			'casetype'
		);

		$this->assertSame(['installed' => ['new']], $type->deserialise(['objects' => ['not-an-object', ['name' => 'Imported', 'uuid' => 'x']]]));
	}//end testAScalarBundleEntryIsSkipped()
}//end class
