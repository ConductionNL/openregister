<?php

/**
 * Characterisation of how the link step finds the object a flow item stands for.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude characterisation of an existing helper of the link step; no requirement owns the subject lookup
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\LookupReadInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\LinkSubjects;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The subject of an item is read from its uuid, its @self block or its id, and a missing one is refused.
 */
final class LinkSubjectsTest extends TestCase {

	/**
	 * The subjects helper, over a lookup that runs the read it is given.
	 *
	 * @return LinkSubjects The helper.
	 */
	private function subjects(): LinkSubjects {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$lookups = $this->createMock(originalClassName: LookupReadInterface::class);
		$lookups->method('asLookup')->willReturnCallback(static fn (callable $operation): mixed => $operation());

		return new LinkSubjects(l10n: $l10n, lookups: $lookups);
	}//end subjects()

	/**
	 * The uuid key wins, and the register and schema come from the @self block.
	 *
	 * @return void
	 */
	public function testTheUuidKeyWinsAndTheRegisterAndSchemaComeFromSelf(): void {
		$subject = $this->subjects()->subjectOf(
			json: ['uuid' => ' u-1 ', 'id' => 'other', '@self' => ['id' => 'self-id', 'register' => 5, 'schema' => 9]]
		);

		$this->assertSame(expected: ['uuid' => 'u-1', 'register' => '5', 'schema' => '9'], actual: $subject);
	}//end testTheUuidKeyWinsAndTheRegisterAndSchemaComeFromSelf()

	/**
	 * Without a uuid the @self id is used, then the plain id, and a missing register stays empty.
	 *
	 * @return void
	 */
	public function testTheSelfIdThenThePlainIdStandInForAMissingUuid(): void {
		$bySelf = $this->subjects()->subjectOf(json: ['@self' => ['id' => 'self-id'], 'id' => 'plain']);
		$this->assertSame(expected: ['uuid' => 'self-id', 'register' => '', 'schema' => ''], actual: $bySelf);

		$byId = $this->subjects()->subjectOf(json: ['id' => 'plain']);
		$this->assertSame(expected: 'plain', actual: $byId['uuid']);
	}//end testTheSelfIdThenThePlainIdStandInForAMissingUuid()

	/**
	 * An item that does not say which object it is, is refused.
	 *
	 * @return void
	 */
	public function testAnItemWithoutAnIdentityIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The link step could not tell which object the item is.');

		$this->subjects()->subjectOf(json: ['uuid' => '  ']);
	}//end testAnItemWithoutAnIdentityIsRefused()

	/**
	 * The source object is found through a lookup by the item's uuid.
	 *
	 * @return void
	 */
	public function testTheSourceIsFoundByTheItemsUuid(): void {
		$entity  = new ObjectEntity();
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->with(id: 'u-1')->willReturn($entity);

		$this->assertSame(expected: $entity, actual: $this->subjects()->sourceOf(json: ['uuid' => 'u-1'], objects: $objects));
	}//end testTheSourceIsFoundByTheItemsUuid()

	/**
	 * A source that no longer exists is refused.
	 *
	 * @return void
	 */
	public function testASourceThatNoLongerExistsIsRefused(): void {
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'The object to link to no longer exists.');

		$this->subjects()->sourceOf(json: ['uuid' => 'u-1'], objects: $objects);
	}//end testASourceThatNoLongerExistsIsRefused()
}//end class
