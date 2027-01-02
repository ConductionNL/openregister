<?php

/**
 * Unit tests for MergeReverseFkRelinker.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Merge\MergeObjectWrites;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCA\OpenRegister\Service\Merge\MergeReverseFkRelinker;
use OCA\OpenRegister\Service\Merge\MergeRun;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeReverseFkRelinker
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Kernel\Contracts\MergeInstruction
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget
 * @uses   \OCA\OpenRegister\Service\Merge\MergeObjectWrites
 * @uses   \OCA\OpenRegister\Service\Merge\MergePair
 * @uses   \OCA\OpenRegister\Service\Merge\MergeReportingServices
 * @uses   \OCA\OpenRegister\Service\Merge\MergeRun
 * @uses   \OCA\OpenRegister\Service\Merge\RoundTripDates
 */
final class MergeReverseFkRelinkerTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private SourceRecordResolver&MockObject $resolver;

	private LoggerInterface&MockObject $logger;

	private MergeReverseFkRelinker $relinker;

	protected function setUp(): void {
		$this->objects  = $this->createMock(ObjectOperationsInterface::class);
		$this->resolver = $this->createMock(SourceRecordResolver::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
		$reporting      = new MergeReportingServices($this->createMock(IEventDispatcher::class), $this->createMock(AuditTrailMapperInterface::class), $this->logger);
		$this->relinker = new MergeReverseFkRelinker(new MergeObjectWrites($this->objects, $reporting), $this->resolver);
	}//end setUp()

	private function run_(): MergeRun {
		$from = new ObjectEntity();
		$from->setRegister('reg');
		$into = new ObjectEntity();
		return new MergeRun(new MergeInstruction('from-1', 'into-1', 'dup', 'ann'), new MergePair($from, $into, null, []));
	}//end run_()

	private function source(string $uuid, string $holds): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject(['master' => $holds]);
		return $entity;
	}//end source()

	private function descriptor(): array {
		return ['referenceField' => 'master', 'sourceSchema' => 'src', 'sourceRegister' => ''];
	}//end descriptor()

	public function testNothingMovesWhenTheSchemaIsNotReverseFk(): void {
		$this->resolver->method('reverseFkDescriptor')->willReturn(null);
		$this->objects->expects($this->never())->method('findAll');
		$this->assertSame([], $this->relinker->relinkReverseFk($this->run_(), []));
	}//end testNothingMovesWhenTheSchemaIsNotReverseFk()

	public function testSourcesHoldingTheLoserAreRepointedAtTheSurvivor(): void {
		$this->resolver->method('reverseFkDescriptor')->willReturn($this->descriptor());
		$this->resolver->method('schemaQueryFilter')->willReturn('src');
		$this->objects->method('findAll')->willReturn([$this->source('s1', 'from-1'), $this->source('s2', 'other'), 'junk']);
		$saved = [];
		$this->objects->method('saveObject')->willReturnCallback(function (ObjectEntity $object, ObjectSaveOptions $options) use (&$saved): ObjectEntity {
			$saved[] = $object->getObject()['master'];
			return $object;
		});
		$moves = $this->relinker->relinkReverseFk($this->run_(), []);
		$this->assertSame([['sourceUuid' => 's1', 'referenceField' => 'master', 'prior' => 'from-1']], $moves);
		$this->assertSame(['into-1'], $saved);
	}//end testSourcesHoldingTheLoserAreRepointedAtTheSurvivor()

	public function testAFailedSaveIsLoggedAndSkipped(): void {
		$this->resolver->method('reverseFkDescriptor')->willReturn($this->descriptor());
		$this->resolver->method('schemaQueryFilter')->willReturn('src');
		$this->objects->method('findAll')->willReturn([$this->source('s1', 'from-1')]);
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('locked'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('could not move source "s1": locked'));
		$this->assertSame([], $this->relinker->relinkReverseFk($this->run_(), []));
	}//end testAFailedSaveIsLoggedAndSkipped()

	public function testAFailedQueryIsLoggedAndGivesNoMoves(): void {
		$this->resolver->method('reverseFkDescriptor')->willReturn($this->descriptor());
		$this->resolver->method('schemaQueryFilter')->willReturn('src');
		$this->objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('could not query sources for master "from-1": down'));
		$this->assertSame([], $this->relinker->relinkReverseFk($this->run_(), []));
	}//end testAFailedQueryIsLoggedAndGivesNoMoves()

	public function testIsReverseFkAsksTheResolver(): void {
		$this->resolver->method('isReverseFk')->willReturn(true);
		$this->assertTrue($this->relinker->isReverseFk(['x' => 1]));
	}//end testIsReverseFkAsksTheResolver()
}//end class
