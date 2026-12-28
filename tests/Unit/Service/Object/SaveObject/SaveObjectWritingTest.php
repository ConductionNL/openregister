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
	 * Every helper passed in is the one read back, and the dispatcher stays optional.
	 *
	 * @return void
	 */
	public function testKeepsTheHelpersItWasBuiltWith(): void {
		$versions   = new ObjectVersionHandler();
		$nestedSave = new NestedSaveTransaction(db: null);
		$ownId      = new OwnIdProperty();
		$dispatcher = $this->createMock(IEventDispatcher::class);

		$writing = new SaveObjectWriting(versions: $versions, nestedSave: $nestedSave, ownId: $ownId, dispatcher: $dispatcher);

		self::assertSame($versions, $writing->versions);
		self::assertSame($nestedSave, $writing->nestedSave);
		self::assertSame($ownId, $writing->ownId);
		self::assertSame($dispatcher, $writing->dispatcher);

		$withoutDispatcher = new SaveObjectWriting(versions: $versions, nestedSave: $nestedSave, ownId: $ownId);
		self::assertNull($withoutDispatcher->dispatcher);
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
