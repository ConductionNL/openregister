<?php

/**
 * OriginalCustodyScheduleTest
 *
 * OriginalCustodyService::scheduleOnPublication called directly: the
 * publishing handler's tests stub the custody service, so no test ran it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use DateTime;
use OCA\OpenRegister\Db\OriginalCustody;
use OCA\OpenRegister\Db\OriginalCustodyMapper;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyFiles;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Publishing a redacted copy schedules its original's deletion, or says why not.
 */
class OriginalCustodyScheduleTest extends TestCase {

	/**
	 * Rows inserted.
	 *
	 * @var array<int, OriginalCustody>
	 */
	private array $inserted = [];

	/**
	 * Log lines.
	 *
	 * @var array<int, array{0: string, 1: array}>
	 */
	private array $logLines = [];

	/**
	 * The service with a retention setting and a clock at 2026-11-14 12:00.
	 *
	 * @param string $retention The original-retention setting.
	 *
	 * @return OriginalCustodyService
	 */
	private function service(string $retention): OriginalCustodyService {
		$custody = $this->createMock(OriginalCustodyMapper::class);
		$custody->method('insert')->willReturnCallback(
			function (OriginalCustody $entity): OriginalCustody {
				$this->inserted[] = $entity;
				$entity->setId(77);
				return $entity;
			}
		);
		$settings = $this->createMock(RedactionSettingsInterface::class);
		$settings->method('originalRetention')->willReturn($retention);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): DateTime => new DateTime('2026-11-14 12:00:00'));

		$logger = new class($this->logLines) extends AbstractLogger {
			/**
			 * Collects lines.
			 *
			 * @param array $lines The shared list.
			 */
			public function __construct(private array &$lines) {
			}//end __construct()

			/**
			 * Record one line.
			 *
			 * @param mixed             $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->lines[] = [(string) $level . ' ' . (string) $message, $context];
			}//end log()
		};

		return new OriginalCustodyService($custody, $settings, new OriginalCustodyFiles($this->createMock(IRootFolder::class), $logger), $time);
	}//end service()

	/**
	 * A published file in a folder that holds the given names.
	 *
	 * @param string                $name     The published file's name.
	 * @param int                   $id       Its id.
	 * @param array<string, int>    $siblings Names beside it, with their ids.
	 * @param bool                  $broken   Whether reading the folder fails.
	 *
	 * @return File
	 */
	private function copy(string $name, int $id, array $siblings, bool $broken = false): File {
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturnCallback(
			static function (string $sibling) use ($siblings, $broken): bool {
				if ($broken === true) {
					throw new NotFoundException('folder gone');
				}

				return array_key_exists($sibling, $siblings);
			}
		);
		$parent->method('get')->willReturnCallback(
			function (string $sibling) use ($siblings): File {
				$node = $this->createMock(File::class);
				$node->method('getId')->willReturn($siblings[$sibling]);
				return $node;
			}
		);
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);
		$file->method('getId')->willReturn($id);
		$file->method('getParent')->willReturn($parent);

		return $file;
	}//end copy()

	/**
	 * A published redacted copy schedules its original beside it for deletion after the retention.
	 *
	 * @return void
	 */
	public function testAPublishedCopySchedulesItsOriginal(): void {
		$service = $this->service('P30D');

		$row = $service->scheduleOnPublication($this->copy('besluit_anonymized.pdf', 12, ['besluit.pdf' => 11]), 'obj-1');

		$this->assertNotNull($row);
		$this->assertCount(1, $this->inserted);
		$this->assertSame(11, $row->getOriginalFileId());
		$this->assertSame(12, $row->getCopyFileId());
		$this->assertSame('obj-1', $row->getObjectUuid());
		$this->assertSame('P30D', $row->getRetention());
		$this->assertSame('2026-11-14 12:00:00', $row->getPublishedAt()?->format('Y-m-d H:i:s'));
		$this->assertSame('2026-12-14 12:00:00', $row->getDeleteAfter()?->format('Y-m-d H:i:s'));
		$this->assertSame(OriginalCustody::STATUS_SCHEDULED, $row->getStatus());
		$this->assertSame([], $this->logLines);
	}//end testAPublishedCopySchedulesItsOriginal()

	/**
	 * Keeping originals schedules nothing, even for a copy.
	 *
	 * @return void
	 */
	public function testKeepingOriginalsSchedulesNothing(): void {
		$service = $this->service(RedactionSettingsInterface::ORIGINAL_RETENTION_KEEP);

		$this->assertNull($service->scheduleOnPublication($this->copy('besluit_anonymized.pdf', 12, ['besluit.pdf' => 11]), 'obj-1'));
		$this->assertSame([], $this->inserted);
	}//end testKeepingOriginalsSchedulesNothing()

	/**
	 * A published file that is not a redacted copy schedules nothing.
	 *
	 * @return void
	 */
	public function testAPlainFileSchedulesNothing(): void {
		$service = $this->service('P30D');

		$this->assertNull($service->scheduleOnPublication($this->copy('besluit.pdf', 11, ['besluit.pdf' => 11]), 'obj-1'));
		$this->assertSame([], $this->inserted);
		$this->assertSame([], $this->logLines);
	}//end testAPlainFileSchedulesNothing()

	/**
	 * A copy whose original is not beside it schedules nothing and says so with the copy's id.
	 *
	 * @return void
	 */
	public function testAMissingOriginalIsLoggedAndNothingScheduled(): void {
		$service = $this->service('P30D');

		$this->assertNull($service->scheduleOnPublication($this->copy('besluit_anonymized.pdf', 12, ['ander.pdf' => 9]), 'obj-1'));
		$this->assertSame([], $this->inserted);
		$this->assertCount(1, $this->logLines);
		$this->assertStringStartsWith('warning [OriginalCustodyService] The original of a published redacted copy was not found', $this->logLines[0][0]);
		$this->assertSame(['copyFileId' => 12], $this->logLines[0][1]);
	}//end testAMissingOriginalIsLoggedAndNothingScheduled()

	/**
	 * An unreadable folder reads as no original.
	 *
	 * @return void
	 */
	public function testAnUnreadableFolderReadsAsNoOriginal(): void {
		$service = $this->service('P30D');

		$this->assertNull($service->scheduleOnPublication($this->copy('besluit_anonymized.pdf', 12, ['besluit.pdf' => 11], true), 'obj-1'));
		$this->assertSame([], $this->inserted);
		$this->assertCount(1, $this->logLines);
	}//end testAnUnreadableFolderReadsAsNoOriginal()
}//end class
