<?php

/**
 * Unit tests for ExampleSetStepRuns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ExampleSetStepRuns;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\ExampleSetStepRuns::class)]
final class ExampleSetStepRunsTest extends TestCase {
	public function testRowsNameEverySetAndKeepAGivenName(): void {
		$sets = $this->createMock(ExampleSetAdminServiceInterface::class);
		$sets->method('sets')->willReturn([
			['id' => 'kvk', 'apps' => [], 'loaded' => false, 'run' => null],
			['id' => 'zuiddrecht', 'name' => 'Gemeente Zuiddrecht', 'apps' => [], 'loaded' => true, 'run' => null],
		]);

		$rows = (new ExampleSetStepRuns($sets))->rows();

		$this->assertSame('Kvk', $rows[0]['name']);
		$this->assertSame('Gemeente Zuiddrecht', $rows[1]['name']);
	}

	public function testRunQueuesEachSetWithTheAdoptList(): void {
		$sets = $this->createMock(ExampleSetAdminServiceInterface::class);
		$sets->expects($this->exactly(2))->method('start')
			->willReturnCallback(static fn (string $action, string $set, array $adopt): array => ['outcome' => 'queued', 'message' => $action.' '.$set.' '.implode(',', $adopt), 'run' => ['set' => $set]]);

		$answer = (new ExampleSetStepRuns($sets))->run('install', ['kvk', 'zuidwaard'], ['admin']);

		$this->assertSame(202, $answer['status']);
		$this->assertTrue($answer['data']['success']);
		$this->assertSame(['install kvk admin', 'install zuidwaard admin'], $answer['data']['preview']);
		$this->assertSame(['set' => 'kvk'], $answer['data']['run']);
	}

	public function testRunAnswersTheFirstRefusalAndStillTriesEverySet(): void {
		$sets = $this->createMock(ExampleSetAdminServiceInterface::class);
		$sets->expects($this->exactly(3))->method('start')->willReturnOnConsecutiveCalls(
			['outcome' => 'queued', 'message' => 'a', 'run' => null],
			['outcome' => 'busy', 'message' => 'b', 'run' => null],
			['outcome' => 'unknown-set', 'message' => 'c', 'run' => null],
		);

		$answer = (new ExampleSetStepRuns($sets))->run('check', ['a', 'b', 'c']);

		$this->assertSame(409, $answer['status']);
		$this->assertFalse($answer['data']['success']);
	}

	public function testAnUnknownOutcomeIsABadRequest(): void {
		$sets = $this->createMock(ExampleSetAdminServiceInterface::class);
		$sets->method('start')->willReturn(['outcome' => 'unknown-action', 'message' => 'x', 'run' => null]);

		$this->assertSame(400, (new ExampleSetStepRuns($sets))->run('bogus', ['kvk'])['status']);
	}
}
