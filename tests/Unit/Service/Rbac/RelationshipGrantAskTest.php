<?php

/**
 * Unit tests for the relationship grant ask.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\RelationshipGrantAsk;
use PHPUnit\Framework\TestCase;

/**
 * RelationshipGrantAskTest.
 */
class RelationshipGrantAskTest extends TestCase {


	/**
	 * A caller, a record and a readable verb make an askable ask.
	 *
	 * @return void
	 */
	public function testCallerRecordAndVerbMakeAnAskableAsk(): void {
		self::assertTrue((new RelationshipGrantAsk('alice', 'obj-1', 'read'))->isAskable());
		self::assertTrue((new RelationshipGrantAsk('alice', 'obj-1', 'update'))->isAskable());
	}//end testCallerRecordAndVerbMakeAnAskableAsk()


	/**
	 * An ask without a caller is not askable.
	 *
	 * @return void
	 */
	public function testMissingCallerIsNotAskable(): void {
		self::assertFalse((new RelationshipGrantAsk(null, 'obj-1', 'read'))->isAskable());
		self::assertFalse((new RelationshipGrantAsk('', 'obj-1', 'read'))->isAskable());
	}//end testMissingCallerIsNotAskable()


	/**
	 * An ask without a record is not askable.
	 *
	 * @return void
	 */
	public function testMissingRecordIsNotAskable(): void {
		self::assertFalse((new RelationshipGrantAsk('alice', null, 'read'))->isAskable());
		self::assertFalse((new RelationshipGrantAsk('alice', '', 'read'))->isAskable());
	}//end testMissingRecordIsNotAskable()


	/**
	 * The manage verb is never granted by a relationship, so the ask is not askable.
	 *
	 * @return void
	 */
	public function testManageVerbIsNotAskable(): void {
		self::assertFalse((new RelationshipGrantAsk('alice', 'obj-1', 'manage'))->isAskable());
	}//end testManageVerbIsNotAskable()


	/**
	 * The ask exposes what it was built with.
	 *
	 * @return void
	 */
	public function testAskKeepsItsParts(): void {
		$ask = new RelationshipGrantAsk('alice', 'obj-1', 'read');

		self::assertSame('alice', $ask->userId);
		self::assertSame('obj-1', $ask->objectUuid);
		self::assertSame('read', $ask->verb);
	}//end testAskKeepsItsParts()
}//end class
