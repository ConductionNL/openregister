<?php

/**
 * Direct tests for LifecycleSeed::apply(): a new object's lifecycle field seeded from its parent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\LifecycleSeed;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject\LifecycleSeed::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
final class LifecycleSeedTest extends TestCase {

	private const LIFECYCLE = ['field' => 'status', 'initial' => ['from' => 'zaaktype', 'field' => 'beginstatus']];

	/**
	 * An empty lifecycle field is seeded from the parent's initial-value field.
	 *
	 * @return void
	 */
	public function testSeedsFromTheParent(): void {
		$finder = $this->finder(['beginstatus' => 'intake']);
		$finder->expects($this->once())->method('find')->with('zt-1');

		$data = (new LifecycleSeed($finder, $this->logger(0)))->apply($this->schema(self::LIFECYCLE), ['zaaktype' => 'zt-1', 'status' => '']);

		$this->assertSame(['zaaktype' => 'zt-1', 'status' => 'intake'], $data);
	}

	/**
	 * `property` names the field when `field` is absent.
	 *
	 * @return void
	 */
	public function testPropertyNamesTheFieldToo(): void {
		$lifecycle = ['property' => 'fase', 'initial' => ['from' => 'zaaktype', 'field' => 'beginstatus']];

		$data = (new LifecycleSeed($this->finder(['beginstatus' => 'intake']), $this->logger(0)))
			->apply($this->schema($lifecycle), ['zaaktype' => 'zt-1']);

		$this->assertSame('intake', $data['fase']);
	}

	/**
	 * A filled field, a schema without the annotation, or an incomplete one, leaves the data alone without a lookup.
	 *
	 * @return void
	 */
	public function testNothingToSeedLeavesTheDataAlone(): void {
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->expects($this->never())->method('find');
		$seed = new LifecycleSeed($finder, $this->logger(0));
		$data = ['zaaktype' => 'zt-1', 'status' => 'besluit'];

		$this->assertSame($data, $seed->apply($this->schema(self::LIFECYCLE), $data));
		$this->assertSame(['zaaktype' => 'zt-1'], $seed->apply($this->schema(null), ['zaaktype' => 'zt-1']));
		$this->assertSame(['zaaktype' => 'zt-1'], $seed->apply($this->schema(['field' => 'status', 'initial' => 'x']), ['zaaktype' => 'zt-1']));
		$this->assertSame(
			['zaaktype' => 'zt-1'],
			$seed->apply($this->schema(['field' => 'status', 'initial' => ['from' => 'zaaktype']]), ['zaaktype' => 'zt-1'])
		);
		$this->assertSame(['zaaktype' => 'zt-1'], $seed->apply($this->schema(['initial' => self::LIFECYCLE['initial']]), ['zaaktype' => 'zt-1']));
	}

	/**
	 * A zero is a filled value and is kept.
	 *
	 * @return void
	 */
	public function testZeroCountsAsFilled(): void {
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->expects($this->never())->method('find');

		$this->assertSame(['status' => 0], (new LifecycleSeed($finder, $this->logger(0)))->apply($this->schema(self::LIFECYCLE), ['status' => 0]));
	}

	/**
	 * No parent reference, a parent without the initial value, or a parent that cannot be loaded: no seed, one debug line.
	 *
	 * @return void
	 */
	public function testMissingParentOrValueIsANoOp(): void {
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->expects($this->never())->method('find');
		$this->assertSame(['status' => null], (new LifecycleSeed($finder, $this->logger(1)))->apply($this->schema(self::LIFECYCLE), ['status' => null]));

		$this->assertSame(
			['zaaktype' => 'zt-1'],
			(new LifecycleSeed($this->finder(['beginstatus' => '']), $this->logger(1)))->apply($this->schema(self::LIFECYCLE), ['zaaktype' => 'zt-1'])
		);

		$failing = $this->createMock(MagicObjectFinderInterface::class);
		$failing->method('find')->willThrowException(new DoesNotExistException('weg'));
		$this->assertSame(
			['zaaktype' => 'zt-9'],
			(new LifecycleSeed($failing, $this->logger(1)))->apply($this->schema(self::LIFECYCLE), ['zaaktype' => 'zt-9'])
		);
	}

	/**
	 * A finder whose parent holds the given data.
	 *
	 * @param array<string, mixed> $parentData The parent's data.
	 *
	 * @return MagicObjectFinderInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function finder(array $parentData): MagicObjectFinderInterface {
		$parent = new ObjectEntity();
		$parent->setObject($parentData);
		$finder = $this->createMock(MagicObjectFinderInterface::class);
		$finder->method('find')->willReturn($parent);

		return $finder;
	}

	/**
	 * A logger expecting the given number of debug lines.
	 *
	 * @param int $debugLines The expected debug lines.
	 *
	 * @return LoggerInterface
	 */
	private function logger(int $debugLines): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly($debugLines))->method('debug');

		return $logger;
	}

	/**
	 * A schema with the given lifecycle annotation, or none.
	 *
	 * @param mixed $lifecycle The annotation.
	 *
	 * @return Schema
	 */
	private function schema(mixed $lifecycle): Schema {
		$schema = new Schema();
		if ($lifecycle !== null) {
			$schema->setConfiguration(['x-openregister-lifecycle' => $lifecycle]);
		}

		return $schema;
	}
}
