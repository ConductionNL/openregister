<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An anonymisation run's records keep what the handler gave them, and an empty
 * run records no steps, no sanitisation, no profile and no verdict.
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\File\AnonymisationRunRecords;
use PHPUnit\Framework\TestCase;

final class AnonymisationRunRecordsTest extends TestCase {

	/**
	 * The records hold the steps, profile and verdict they were given.
	 *
	 * @return void
	 */
	public function testTheRecordsKeepWhatTheRunGave(): void {
		$run = new AnonymisationRunRecords(
			records: [
				'stepsRan'     => ['redact'],
				'sanitization' => null,
				'profile'      => ['name' => 'strict'],
				'verification' => ['verdict' => 'irreversible'],
			]
		);

		$this->assertSame(['redact'], $run->stepsRan);
		$this->assertNull($run->sanitization);
		$this->assertSame(['name' => 'strict'], $run->profile);
		$this->assertSame(['verdict' => 'irreversible'], $run->verification);
	}//end testTheRecordsKeepWhatTheRunGave()

	/**
	 * A run without records has no steps and nothing else.
	 *
	 * @return void
	 */
	public function testAnEmptyRunRecordsNothing(): void {
		$run = new AnonymisationRunRecords();

		$this->assertSame([], $run->stepsRan);
		$this->assertNull($run->sanitization);
		$this->assertNull($run->profile);
		$this->assertNull($run->verification);
	}//end testAnEmptyRunRecordsNothing()
}//end class
