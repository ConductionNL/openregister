<?php

/**
 * Unit tests for the auto-transition decision value object.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionCandidate;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionDecision;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionSubject;
use PHPUnit\Framework\TestCase;

/**
 * AutoTransitionDecisionTest.
 */
class AutoTransitionDecisionTest extends TestCase {


	/**
	 * Build a decision for a fixed subject and candidate.
	 *
	 * @param string|null $version The version at decision time.
	 * @param mixed       $updated The updated stamp as the entity holds it.
	 *
	 * @return AutoTransitionDecision The decision.
	 */
	private function decision(?string $version, mixed $updated): AutoTransitionDecision {
		return new AutoTransitionDecision(
			subject: new AutoTransitionSubject('uuid-1', 'reg-1', 'sch-1', 'case'),
			candidate: new AutoTransitionCandidate('close', 'open', 'closed', 'auto'),
			version: $version,
			updated: $updated,
		);
	}//end decision()


	/**
	 * The subject identity is copied onto the decision.
	 *
	 * @return void
	 */
	public function testIdentityIsCopiedFromTheSubject(): void {
		$decision = $this->decision(version: '1.2.3', updated: null);

		self::assertSame('uuid-1', $decision->uuid);
		self::assertSame('reg-1', $decision->register);
		self::assertSame('sch-1', $decision->schema);
		self::assertSame('case', $decision->schemaSlug);
		self::assertSame('1.2.3', $decision->version);
	}//end testIdentityIsCopiedFromTheSubject()


	/**
	 * The candidate is kept as given.
	 *
	 * @return void
	 */
	public function testCandidateIsKept(): void {
		$decision = $this->decision(version: null, updated: null);

		self::assertSame('close', $decision->candidate->action);
		self::assertSame('closed', $decision->candidate->to);
		self::assertNull($decision->version);
	}//end testCandidateIsKept()


	/**
	 * A date object is normalised to an ISO 8601 string.
	 *
	 * @return void
	 */
	public function testDateObjectIsNormalisedToIso8601(): void {
		$stamp    = new DateTimeImmutable('2026-12-29T10:15:30+00:00');
		$decision = $this->decision(version: null, updated: $stamp);

		self::assertSame('2026-12-29T10:15:30+00:00', $decision->updated);
	}//end testDateObjectIsNormalisedToIso8601()


	/**
	 * A string stamp is kept unchanged.
	 *
	 * @return void
	 */
	public function testStringStampIsKept(): void {
		$decision = $this->decision(version: null, updated: '2026-12-29 10:15:30');

		self::assertSame('2026-12-29 10:15:30', $decision->updated);
	}//end testStringStampIsKept()


	/**
	 * Anything that is neither a date nor a string becomes null.
	 *
	 * @return void
	 */
	public function testOtherStampsBecomeNull(): void {
		self::assertNull($this->decision(version: null, updated: null)->updated);
		self::assertNull($this->decision(version: null, updated: 1735467330)->updated);
		self::assertNull($this->decision(version: null, updated: ['x'])->updated);
	}//end testOtherStampsBecomeNull()
}//end class
