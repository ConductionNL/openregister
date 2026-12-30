<?php

/**
 * Unit tests for ListedObjectsPass: which listed objects an import has, and how a skipped or failed one is reported.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Service\Configuration\ImportRun;
use OCA\OpenRegister\Service\Configuration\ListedObjectsPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Locks the listed objects bookkeeping ListedObjectsPass took over from ImportHandler.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(ListedObjectsPass::class)]
#[UsesClass(ImportRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Exception\HookStoppedException::class)]
final class ListedObjectsPassTest extends TestCase
{

	/** @var LoggerInterface&MockObject The logger double. */
	private LoggerInterface&MockObject $logger;

	/** @var ListedObjectsPass The class under test. */
	private ListedObjectsPass $pass;

	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->pass = new ListedObjectsPass(logger: $this->logger);
	}//end setUp()

	private function importRun(): ImportRun {
		$run = new ImportRun(data: [], configuration: new Configuration());
		$run->appId = 'myapp';
		$run->result = ['skipped' => ['objects' => 0], 'failed' => ['objects' => []]];
		return $run;
	}//end importRun()

	public function testListedObjectsComeFromBothBucketsFirstOccurrenceWins(): void {
		$byUuid = ['@self' => ['uuid' => 'u-1'], 'n' => 1];
		$byPath = ['@self' => ['register' => 'pub', 'schema' => 'page', 'slug' => 'home'], 'n' => 2];
		$noSelf = ['title' => 'no self'];

		$objects = $this->pass->listedSeedObjects(
			data: [
				'components' => ['objects' => [$byUuid, 'not-an-object', $byPath, $noSelf]],
				'objects' => [['@self' => ['id' => 'u-1'], 'n' => 3], $byPath, $noSelf, ['@self' => ['uuid' => 'u-2']]],
			]
		);

		$this->assertSame([$byUuid, $byPath, $noSelf, $noSelf, ['@self' => ['uuid' => 'u-2']]], $objects);
		$this->assertSame([], $this->pass->listedSeedObjects(data: ['components' => ['objects' => 'x'], 'objects' => 5]));
	}//end testListedObjectsComeFromBothBucketsFirstOccurrenceWins()

	public function testAnObjectWithoutASlugIsSkippedAndCounted(): void {
		$run = $this->importRun();
		$this->logger->expects($this->once())->method('warning');

		$this->assertFalse($this->pass->skipSluglessListedObject(run: $run, objectData: ['@self' => ['slug' => 'home']]));
		$this->assertTrue($this->pass->skipSluglessListedObject(run: $run, objectData: ['@self' => ['id' => 'u-1']]));
		$this->assertSame(1, $run->result['skipped']['objects']);
	}//end testAnObjectWithoutASlugIsSkippedAndCounted()

	public function testAFailedObjectIsCountedNamedAndWarned(): void {
		$run = $this->importRun();
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains("Skipping object 'home' - import failed: refused"));

		$failure = ListedObjectsPass::failedObjectEntry(
			objectData: ['@self' => ['slug' => 'home', 'register' => 'pub', 'schema' => 'page']],
			error: new HookStoppedException('refused')
		);
		$this->pass->recordFailedObject(run: $run, failure: $failure);

		$this->assertSame(1, $run->result['skipped']['objects']);
		$this->assertSame(
			[['slug' => 'home', 'register' => 'pub', 'schema' => 'page', 'error' => 'refused', 'refusedByListener' => true]],
			$run->result['failed']['objects']
		);
		$this->assertSame(
			['slug' => '', 'register' => null, 'schema' => null, 'error' => 'boom', 'refusedByListener' => false],
			ListedObjectsPass::failedObjectEntry(objectData: [], error: new RuntimeException('boom'))
		);
	}//end testAFailedObjectIsCountedNamedAndWarned()
}//end class
