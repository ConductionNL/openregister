<?php

/**
 * Tests for the write helpers bundle of a single-object save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\ObjectVersionHandler;
use OCA\OpenRegister\Service\Object\OwnIdProperty;
use OCA\OpenRegister\Service\Object\SaveObject\NestedSaveTransaction;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectWriting;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;

/**
 * SaveObjectWriting hands back exactly the helpers it was built with.
 */
class SaveObjectWritingTest extends TestCase {
	/**
	 * The helpers passed in are the ones read back, the dispatcher stays optional,
	 * and the version and own-identifier helpers are built once per bundle.
	 *
	 * @return void
	 */
	public function testKeepsTheHelpersItWasBuiltWith(): void {
		$nestedSave = new NestedSaveTransaction(db: null);
		$dispatcher = $this->createMock(IEventDispatcher::class);

		$writing = new SaveObjectWriting(nestedSave: $nestedSave, dispatcher: $dispatcher);

		self::assertSame($nestedSave, $writing->nestedSave);
		self::assertSame($dispatcher, $writing->dispatcher);
		self::assertInstanceOf(ObjectVersionHandler::class, $writing->versions);
		self::assertInstanceOf(OwnIdProperty::class, $writing->ownId);

		$withoutDispatcher = new SaveObjectWriting(nestedSave: $nestedSave);
		self::assertNull($withoutDispatcher->dispatcher);
		self::assertNotSame($writing->ownId, $withoutDispatcher->ownId, 'each bundle builds its own helpers');
	}//end testKeepsTheHelpersItWasBuiltWith()

	/**
	 * The own-identifier helper answers through the instance as it does statically.
	 *
	 * @return void
	 */
	public function testOwnIdHelperAnswersThroughTheInstance(): void {
		$ownId = new OwnIdProperty();
		$data  = ['title' => 'x'];

		self::assertSame(OwnIdProperty::withoutIdentifier(data: $data, schema: null), $ownId->withoutIdentifier(data: $data, schema: null));
	}//end testOwnIdHelperAnswersThroughTheInstance()
}//end class
