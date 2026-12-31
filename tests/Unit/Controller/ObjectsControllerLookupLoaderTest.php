<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The draft-key loader of a listing finds one object by uuid with the listing's own find options.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-never-appear-as-objects-in-lists-or-search
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
class ObjectsControllerLookupLoaderTest extends TestCase {

	public function testTheLoaderFindsTheUuidWithTheListingsOptions(): void {
		$options = new ObjectFindOptions(register: 'r1', schema: 's1', render: false, audit: false);
		$found   = new ObjectEntity();
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->expects($this->once())
			->method('find')
			->with($this->identicalTo('uuid-1'), $this->identicalTo($options))
			->willReturn($found);

		$loader = (new ReflectionMethod(ObjectsController::class, 'lookupLoader'))->invoke(null, $service, $options);

		$this->assertSame($found, $loader('uuid-1'));
	}//end testTheLoaderFindsTheUuidWithTheListingsOptions()

	/**
	 * Each load is a lookup, not a person opening the object.
	 *
	 * @return void
	 */
	public function testEachLoadIsALookup(): void {
		(new WriteCause())->reset();
		$seen    = [];
		$service = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$service->method('find')->willReturnCallback(
			static function () use (&$seen): ObjectEntity {
				$seen[] = (new WriteCause())->current()['cause'];
				return new ObjectEntity();
			}
		);
		$options = new ObjectFindOptions(register: 'r1', schema: 's1', render: false, audit: false);

		$loader = (new ReflectionMethod(objectOrMethod: ObjectsController::class, method: 'lookupLoader'))->invoke(null, $service, $options);
		$loader('uuid-1');

		$this->assertSame(expected: [WriteCause::LOOKUP], actual: $seen);
		$this->assertSame(expected: WriteCause::PERSON, actual: (new WriteCause())->current()['cause'], message: 'the frame closes after the load');
	}//end testEachLoadIsALookup()
}//end class
