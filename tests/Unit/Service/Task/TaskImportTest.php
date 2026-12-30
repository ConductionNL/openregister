<?php

/**
 * A task import reads its creation moment and completion from the carry-over it is given.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use DateTime;
use OCA\OpenRegister\Service\Task\TaskCarryOver;
use OCA\OpenRegister\Service\Task\TaskImport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskImport::class)]
#[CoversClass(TaskCarryOver::class)]
final class TaskImportTest extends TestCase {
	public function testACarriedOverTaskKeepsItsCreationMomentAndCompletion(): void {
		$created    = new DateTime(datetime: '2025-03-01 09:00:00');
		$completion = ['completedAt' => '2025-03-02T10:00:00+00:00', 'completedBy' => 'rita'];
		$blocker    = static fn (): bool => true;

		$import = new TaskImport(
			data: ['title' => 'T'],
			actor: 'rita',
			mayReadBlocker: $blocker,
			carryOver: new TaskCarryOver(createdAt: $created, completion: $completion)
		);

		$this->assertSame(['title' => 'T'], $import->data);
		$this->assertSame('rita', $import->actor);
		$this->assertSame($blocker, $import->mayReadBlocker);
		$this->assertSame($created, $import->createdAt);
		$this->assertSame($completion, $import->completion);
	}

	public function testATaskCreatedNowHasNoCreationMomentOrCompletion(): void {
		$import = new TaskImport(data: ['title' => 'T'], actor: 'rita');

		$this->assertNull($import->mayReadBlocker);
		$this->assertNull($import->createdAt);
		$this->assertNull($import->completion);
	}

	public function testACarryOverMayNameOnlyOneOfTheTwo(): void {
		$import = new TaskImport(data: [], actor: null, carryOver: new TaskCarryOver(completion: ['completedBy' => 'sys']));

		$this->assertNull($import->createdAt);
		$this->assertSame(['completedBy' => 'sys'], $import->completion);
	}
}
