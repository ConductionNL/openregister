<?php

/**
 * Tests for the queued reindex run a job argument names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Operations\ReindexRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReindexRun::class)]
final class ReindexRunTest extends TestCase {

	public function testAnArgumentWithTheRunAndItsAdministratorNamesBoth(): void {
		$run = new ReindexRun(argument: ['run' => 'k1', 'actor' => 'admin']);

		$this->assertSame(expected: 'k1', actual: $run->runKey);
		$this->assertSame(expected: 'admin', actual: $run->actor);
	}

	/**
	 * Arguments that do not name both the run key and the administrator as non-empty strings.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function incompleteArguments(): array {
		return [
			'not an array'       => ['k1'],
			'no actor'           => [['run' => 'k1']],
			'no run key'         => [['actor' => 'admin']],
			'empty run key'      => [['run' => '', 'actor' => 'admin']],
			'empty actor'        => [['run' => 'k1', 'actor' => '']],
			'a non-string actor' => [['run' => 'k1', 'actor' => 7]],
		];
	}

	#[DataProvider('incompleteArguments')]
	public function testAnArgumentThatDoesNotNameBothIsRefused(mixed $argument): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'A reindex run names its run key and the administrator who started it.');

		new ReindexRun(argument: $argument);
	}
}
