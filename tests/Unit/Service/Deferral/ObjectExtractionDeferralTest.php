<?php

/**
 * ObjectExtractionDeferralTest
 *
 * What ObjectExtractionDeferral hands the shared deferral buffer for one
 * object: the chunk job, the id-only entry, the chunk size and the dedupe key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Deferral
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deferral;

use OCA\OpenRegister\BackgroundJob\ObjectTextExtractionChunkJob;
use OCA\OpenRegister\Kernel\Contracts\ObjectExtractionDeferralInterface;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralInterface;
use OCA\OpenRegister\Service\Deferral\ObjectExtractionDeferral;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One object id becomes one deduplicated entry of an ObjectTextExtractionChunkJob buffer.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */
class ObjectExtractionDeferralTest extends TestCase {

	/**
	 * Stored chunk size (null = unset, 'conflict' = unreadable) => the chunk size handed on.
	 *
	 * @return array<string, array{0: int|string|null, 1: int}>
	 */
	public static function chunkSizes(): array {
		return [
			'unset'      => [null, 100],
			'configured' => [25, 25],
			'zero'       => [0, 100],
			'negative'   => [-5, 100],
			'unreadable' => ['conflict', 100],
		];
	}//end chunkSizes()

	/**
	 * The object id goes to the chunk job's buffer, keyed on itself, with the configured chunk size.
	 *
	 * @param int|string|null $stored   The stored textExtractionChunkSize.
	 * @param int             $expected The chunk size handed to the buffer.
	 *
	 * @return void
	 */
	#[DataProvider('chunkSizes')]
	public function testDefersTheObjectIdToTheChunkJob(int|string|null $stored, int $expected): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			static function (string $app, string $key, int $default = 0) use ($stored): int {
				if ($stored === 'conflict') {
					throw new AppConfigTypeConflictException('stored as a string');
				}

				return $key === ObjectExtractionDeferralInterface::CHUNK_SIZE_KEY && $stored !== null ? $stored : $default;
			}
		);

		$deferral = $this->createMock(ListenerDeferralInterface::class);
		$deferral->expects($this->once())
			->method('defer')
			->with(ObjectTextExtractionChunkJob::class, ['id' => 42], $expected, '42');

		(new ObjectExtractionDeferral(deferral: $deferral, appConfig: $appConfig))->deferObjectExtraction(objectId: 42);
	}//end testDefersTheObjectIdToTheChunkJob()

	/**
	 * Two objects that share numeric id 42 in different magic tables are both queued, keyed on their uuids.
	 *
	 * @return void
	 */
	public function testTwoObjectsWithTheSameIdAreKeyedOnTheirUuids(): void {
		$calls    = [];
		$deferral = $this->createMock(ListenerDeferralInterface::class);
		$deferral->expects($this->exactly(2))
			->method('defer')
			->willReturnCallback(
				static function (string $jobClass, array $entry, int $chunkSize, ?string $dedupeKey) use (&$calls): void {
					$calls[] = [$entry, $dedupeKey];
				}
			);

		$subject = new ObjectExtractionDeferral(deferral: $deferral, appConfig: $this->createMock(IAppConfig::class));
		$subject->deferObjectExtraction(objectId: 42, objectUuid: 'uuid-in-table-a');
		$subject->deferObjectExtraction(objectId: 42, objectUuid: 'uuid-in-table-b');

		$this->assertSame(
			[
				[['id' => 42, 'uuid' => 'uuid-in-table-a'], 'uuid-in-table-a'],
				[['id' => 42, 'uuid' => 'uuid-in-table-b'], 'uuid-in-table-b'],
			],
			$calls
		);
	}//end testTwoObjectsWithTheSameIdAreKeyedOnTheirUuids()

	/**
	 * Whether extraction is deferred follows the shared kill switch.
	 *
	 * @return void
	 */
	public function testDeferralFollowsTheKillSwitch(): void {
		$deferral = $this->createMock(ListenerDeferralInterface::class);
		$deferral->method('isDeferralEnabled')->willReturnOnConsecutiveCalls(true, false);
		$subject = new ObjectExtractionDeferral(deferral: $deferral, appConfig: $this->createMock(IAppConfig::class));

		$this->assertTrue($subject->isDeferralEnabled());
		$this->assertFalse($subject->isDeferralEnabled());
	}//end testDeferralFollowsTheKillSwitch()
}//end class
