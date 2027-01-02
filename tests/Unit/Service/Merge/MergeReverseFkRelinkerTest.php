<?php

/**
 * MergeReverseFkRelinker repoints reverse-FK source records onto the survivor.
 *
 * Without a reverse-FK descriptor nothing is queried. With one, only the
 * sources that still point at the merged-away master are repointed, each
 * giving a move a reversal can undo; a source that cannot be saved is logged
 * and left out, and a failing query relinks nothing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-reverse-fk-source-resolution/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Merge\MergeObjectStore;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeReverseFkRelinker;
use OCA\OpenRegister\Service\Merge\MergeRun;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class MergeReverseFkRelinkerTest extends TestCase {

	private ObjectService&MockObject $objectService;

	private array $saved = [];

	private array $warnings = [];

	private const DESCRIPTOR = ['sourceRegister' => 'crm', 'sourceSchema' => 'contact', 'referenceField' => 'master'];

	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
	}//end setUp()

	private function object(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('crm');
		$entity->setSchema('contact');
		$entity->setObject($data);

		return $entity;
	}//end object()

	private function relinker(?array $descriptor, array $refuses = []): MergeReverseFkRelinker {
		$resolver = $this->createMock(SourceRecordResolver::class);
		$resolver->method('reverseFkDescriptor')->willReturn($descriptor);
		$resolver->method('schemaQueryFilter')->willReturn('7');
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options) use ($refuses) {
				if (in_array((string)$options->uuid, $refuses, true) === true) {
					throw new RuntimeException('save refused');
				}

				$this->saved[(string)$options->uuid] = $object->getObject();
				return $object;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message): void {
				$this->warnings[] = (string)$message;
			}
		);

		return new MergeReverseFkRelinker($this->objectService, new MergeObjectStore($this->objectService), $resolver, $logger);
	}//end relinker()

	private function mergeRun(): MergeRun {
		return new MergeRun(
			new MergeInstruction(from: 'from-uuid', into: 'into-uuid', reason: 'dup', mergedBy: 'admin'),
			new MergePair($this->object('from-uuid', []), $this->object('into-uuid', []), null, [])
		);
	}//end mergeRun()

	public function testWithoutADescriptorNothingIsQueried(): void {
		$this->objectService->expects($this->never())->method('findAll');

		$this->assertSame([], $this->relinker(null)->relinkReverseFk($this->mergeRun(), []));
	}//end testWithoutADescriptorNothingIsQueried()

	public function testOnlySourcesStillPointingAtTheLoserAreRepointed(): void {
		$this->objectService->expects($this->once())->method('findAll')->willReturnCallback(
			function (array $config): array {
				$this->assertSame(['schema' => '7', 'master' => 'from-uuid', 'register' => 'crm'], $config['filters']);

				return [
					$this->object('s1', ['master' => 'from-uuid']),
					$this->object('s2', ['master' => 'someone-else']),
					$this->object('s3', ['master' => 'from-uuid']),
				];
			}
		);

		$moves = $this->relinker(self::DESCRIPTOR, ['s3'])->relinkReverseFk($this->mergeRun(), []);

		$this->assertSame([['sourceUuid' => 's1', 'referenceField' => 'master', 'prior' => 'from-uuid']], $moves);
		$this->assertSame('into-uuid', $this->saved['s1']['master']);
		$this->assertArrayNotHasKey('s2', $this->saved);
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('s3', $this->warnings[0]);
	}//end testOnlySourcesStillPointingAtTheLoserAreRepointed()

	public function testAFailingQueryRelinksNothing(): void {
		$this->objectService->method('findAll')->willThrowException(new RuntimeException('index down'));

		$this->assertSame([], $this->relinker(self::DESCRIPTOR)->relinkReverseFk($this->mergeRun(), []));
		$this->assertStringContainsString('index down', $this->warnings[0]);
	}//end testAFailingQueryRelinksNothing()
}//end class
