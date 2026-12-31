<?php

/**
 * FlowSendItem: the object reference a notification links to, by uuid or by id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;
use OCA\OpenRegister\Service\Flow\FlowSendItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowSendItem::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class FlowSendItemReferenceBehaviourTest extends TestCase {

	public function testTheReferenceCarriesTheUuidFallingBackToTheId(): void {
		self::assertSame('u-1', (new FlowSendItem(json: ['uuid' => 'u-1', 'id' => 'i-1'], uids: [], addresses: []))->objectReference()->getUuid());
		self::assertSame('i-1', (new FlowSendItem(json: ['id' => 'i-1'], uids: [], addresses: []))->objectReference()->getUuid());
		self::assertNull((new FlowSendItem(json: ['uuid' => ''], uids: [], addresses: []))->objectReference()->getUuid());
	}//end testTheReferenceCarriesTheUuidFallingBackToTheId()

	public function testTheReferenceNamesTheRegisterAndSchemaFromTheEnvelope(): void {
		$ref = (new FlowSendItem(
			json: ['title' => 'Verlichting fietspad', '@self' => ['id' => 'c-1', 'register' => 12, 'schema' => '34']],
			uids: [],
			addresses: []
		))->objectReference();

		self::assertSame('c-1', $ref->getUuid());
		self::assertSame('Verlichting fietspad', $ref->getName());
		self::assertSame('12', $ref->getRegister());
		self::assertSame('34', $ref->getSchema());
	}//end testTheReferenceNamesTheRegisterAndSchemaFromTheEnvelope()

	public function testAnItemWithoutAnEnvelopeNamesNoRegisterOrSchema(): void {
		$ref = (new FlowSendItem(json: ['uuid' => 'u-1', '@self' => ['register' => '', 'schema' => null]], uids: [], addresses: []))->objectReference();

		self::assertNull($ref->getRegister());
		self::assertNull($ref->getSchema());
	}//end testAnItemWithoutAnEnvelopeNamesNoRegisterOrSchema()

	public function testTheReferenceNameFallsBackToTheTitleThenTheEnvelope(): void {
		self::assertSame('N', (new FlowSendItem(json: ['name' => 'N', 'title' => 'T'], uids: [], addresses: []))->objectReference()->getName());
		$titled = new FlowSendItem(json: ['title' => 'T', '@self' => ['name' => 'S']], uids: [], addresses: []);
		self::assertSame('T', $titled->objectReference()->getName());
		self::assertSame('S', (new FlowSendItem(json: ['@self' => ['name' => 'S']], uids: [], addresses: []))->objectReference()->getName());
		self::assertNull((new FlowSendItem(json: ['name' => '', 'title' => 'T'], uids: [], addresses: []))->objectReference()->getName());
	}

	public function testTheEnvelopeIdIsTheLastUuidFallbackAndIntegerPlacementsAreText(): void {
		$ref = (new FlowSendItem(json: ['@self' => ['id' => 's-1', 'register' => 4, 'schema' => ' 9 ']], uids: [], addresses: []))->objectReference();
		self::assertSame('s-1', $ref->getUuid());
		self::assertSame('4', $ref->getRegister());
		self::assertSame('9', $ref->getSchema());
		self::assertNull((new FlowSendItem(json: ['@self' => 'x', 'uuid' => 'u'], uids: [], addresses: []))->objectReference()->getRegister());
	}
}//end class
