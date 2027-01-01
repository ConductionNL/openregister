<?php

/**
 * How many files and timeline entries an erasure would destroy with an object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureBucket;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureSchemaResolver;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureScopeCounter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The destruction preview's file and timeline counts, or zeros when it cannot be read.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Erasure\ErasureScopeCounter::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ErasureScopeCounterTest extends TestCase {

	/**
	 * Destruction.
	 *
	 * @var ObjectDestructionInterface&MockObject
	 */
	private ObjectDestructionInterface&MockObject $destruction;

	/**
	 * The schema resolver.
	 *
	 * @var ErasureSchemaResolver&MockObject
	 */
	private ErasureSchemaResolver&MockObject $schemas;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The counter under test.
	 *
	 * @var ErasureScopeCounter
	 */
	private ErasureScopeCounter $counter;

	/**
	 * Build the counter over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->destruction = $this->createMock(ObjectDestructionInterface::class);
		$this->schemas     = $this->createMock(ErasureSchemaResolver::class);
		$this->logger      = $this->createMock(LoggerInterface::class);
		$this->counter     = new ErasureScopeCounter(destruction: $this->destruction, schemas: $this->schemas, logger: $this->logger);
	}//end setUp()

	/**
	 * The preview is asked with the object's schema, and its counts come back as integers.
	 *
	 * @return void
	 */
	public function testThePreviewCountsComeBack(): void {
		$object = $this->object();
		$schema = new Schema();
		$this->schemas->method('schemaOf')->with($object)->willReturn($schema);
		$this->destruction->expects($this->once())->method('previewDestruction')
			->with($object, $schema)
			->willReturn(['counts' => ['files' => '3', 'timeline' => 5, 'audit' => 9]]);
		$this->logger->expects($this->never())->method('warning');

		$this->assertSame(
			[ErasureBucket::FILES => 3, ErasureBucket::TIMELINE => 5],
			$this->counter->scopeCounts(object: $object)
		);
	}//end testThePreviewCountsComeBack()

	/**
	 * Missing counts are zero.
	 *
	 * @return void
	 */
	public function testMissingCountsAreZero(): void {
		$this->destruction->method('previewDestruction')->willReturn(['counts' => ['files' => 2]]);

		$this->assertSame(
			[ErasureBucket::FILES => 2, ErasureBucket::TIMELINE => 0],
			$this->counter->scopeCounts(object: $this->object())
		);
	}//end testMissingCountsAreZero()

	/**
	 * A preview that fails gives zeros and logs a warning with the object's uuid.
	 *
	 * @return void
	 */
	public function testAFailedPreviewGivesZerosAndIsLogged(): void {
		$this->destruction->method('previewDestruction')->willThrowException(new RuntimeException('no scope'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			['uuid' => 'obj-1', 'error' => 'no scope']
		);

		$this->assertSame(
			[ErasureBucket::FILES => 0, ErasureBucket::TIMELINE => 0],
			$this->counter->scopeCounts(object: $this->object())
		);
	}//end testAFailedPreviewGivesZerosAndIsLogged()

	/**
	 * An object with a uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		return $object;
	}//end object()
}//end class
