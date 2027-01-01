<?php

/**
 * Unit tests for ArchivalDecisions and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalDestruction;
use OCA\OpenRegister\Controller\Support\ArchivalReview;
use OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalDecisions::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalDestruction::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalReview::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes::class)]
class ArchivalDecisionsTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$destructionService = $this->double(DestructionServiceInterface::class);
		$legalHoldService = $this->double(LegalHoldServiceInterface::class);
		$reviews = $this->double(DestructionReviewServiceInterface::class);
		$outcomes = $this->double(ReviewOutcomeServiceInterface::class);
		$conflictRefresh = $this->double(DestructionListConflictRefresh::class);

		$services = new ArchivalDecisions(
			destruction: new ArchivalDestruction(
				destructionService: $destructionService,
				legalHoldService: $legalHoldService
			),
			review: new ArchivalReview(
				outcomes: new ArchivalReviewOutcomes(
					reviews: $reviews,
					outcomes: $outcomes
				),
				conflictRefresh: $conflictRefresh
			)
		);

		$this->assertSame($destructionService, $services->destructionService);
		$this->assertSame($legalHoldService, $services->legalHoldService);
		$this->assertSame($reviews, $services->reviews);
		$this->assertSame($outcomes, $services->outcomes);
		$this->assertSame($conflictRefresh, $services->conflictRefresh);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$destructionService = $this->double(DestructionServiceInterface::class);
		$legalHoldService = $this->double(LegalHoldServiceInterface::class);
		$reviews = $this->double(DestructionReviewServiceInterface::class);
		$outcomes = $this->double(ReviewOutcomeServiceInterface::class);

		$services = new ArchivalDecisions(
			destruction: new ArchivalDestruction(
				destructionService: $destructionService,
				legalHoldService: $legalHoldService
			),
			review: new ArchivalReview(
				outcomes: new ArchivalReviewOutcomes(
					reviews: $reviews,
					outcomes: $outcomes
				)
			)
		);

		$this->assertNull($services->conflictRefresh);
	}//end testTheOptionalServicesDefaultToNull()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
