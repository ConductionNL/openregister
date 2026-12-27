<?php

/**
 * Tests for the inverse-relation write-back targets.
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Object\SaveObject\WriteBackTargets;
use OCA\OpenRegister\Service\Object\SaveObjectWriterInterface;
use PHPUnit\Framework\TestCase;

/**
 * WriteBackTargets picks the object identifiers out of a value and adds the source to a target's inverse list.
 */
final class WriteBackTargetsTest extends TestCase {

	private const SOURCE = '11111111-2222-3333-4444-555555555555';
	private const TARGET = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

	/**
	 * Identifiers are kept, in a list or alone; anything else is dropped.
	 *
	 * @return void
	 */
	public function testIdsKeepsOnlyObjectIdentifiers(): void {
		$targets = new WriteBackTargets(saver: $this->createMock(originalClassName: SaveObjectWriterInterface::class));

		self::assertSame(
			expected: [0 => self::TARGET, 2 => '42'],
			actual: $targets->ids(targets: [self::TARGET, 'not an id', '42', '', '  ', null, 7, ['nested']])
		);
		self::assertSame(expected: [self::TARGET], actual: $targets->ids(targets: self::TARGET));
		self::assertSame(expected: [], actual: $targets->ids(targets: 'https://example.com/objects/1'));
	}//end testIdsKeepsOnlyObjectIdentifiers()

	/**
	 * A target whose inverse property is a single value gets a list with the source added once.
	 *
	 * @return void
	 */
	public function testSaveAddsTheSourceToTheInverseList(): void {
		$target = new ObjectEntity();
		$target->setUuid(self::TARGET);
		$target->setObject(['title' => 'Case', 'related' => 'other-id']);

		$saver = $this->createMock(originalClassName: SaveObjectWriterInterface::class);
		$saver->expects($this->once())->method('saveObject')->with(
			['id' => self::TARGET, 'title' => 'Case', 'related' => ['other-id', self::SOURCE]],
			$this->callback(
				callback: static fn (ObjectSaveOptions $options): bool => $options->uuid === self::TARGET
					&& $options->target->register === '5'
					&& $options->target->schema === 'case'
			)
		)->willReturn($target);

		(new WriteBackTargets(saver: $saver))->save(
			target: $target,
			link: ['inverseProperty' => 'related', 'source' => self::SOURCE, 'register' => '5', 'schema' => 'case']
		);
	}//end testSaveAddsTheSourceToTheInverseList()

	/**
	 * A source already on the list is not added twice, and a missing list starts with the source.
	 *
	 * @return void
	 */
	public function testSaveDoesNotDuplicateTheSource(): void {
		$target = new ObjectEntity();
		$target->setUuid(self::TARGET);
		$target->setObject(['related' => [self::SOURCE]]);

		$saved = [];
		$saver = $this->createMock(originalClassName: SaveObjectWriterInterface::class);
		$saver->method('saveObject')->willReturnCallback(
			static function (array $data) use (&$saved, $target): ObjectEntity {
				$saved[] = $data;
				return $target;
			}
		);
		$link = ['inverseProperty' => 'related', 'source' => self::SOURCE, 'register' => '5', 'schema' => 'case'];

		(new WriteBackTargets(saver: $saver))->save(target: $target, link: $link);
		$target->setObject(['title' => 'Fresh']);
		(new WriteBackTargets(saver: $saver))->save(target: $target, link: $link);

		self::assertSame(
			expected: [
				['id' => self::TARGET, 'related' => [self::SOURCE]],
				['id' => self::TARGET, 'title' => 'Fresh', 'related' => [self::SOURCE]],
			],
			actual: $saved
		);
	}//end testSaveDoesNotDuplicateTheSource()
}//end class
