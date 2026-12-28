<?php

/**
 * The collaborators an approved erasure destroys and counts with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Erasure;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Gdpr\Erasure\CoSubjectProbe;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureCounters;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestructionSteps;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureSchemaResolver;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureScopeCounter;
use OCA\OpenRegister\Service\Gdpr\Erasure\SubjectPartyCounter;
use PHPUnit\Framework\TestCase;

/**
 * Both carriers hand back exactly the collaborators they were built with.
 *
 * @covers \OCA\OpenRegister\Service\Gdpr\Erasure\ErasureDestructionSteps
 * @covers \OCA\OpenRegister\Service\Gdpr\Erasure\ErasureCounters
 */
final class ErasureCarriersTest extends TestCase {

	/**
	 * The destruction steps carry the schema resolver, destruction and the object writer.
	 *
	 * @return void
	 */
	public function testTheDestructionStepsCarryTheirCollaborators(): void {
		$schemas     = $this->createMock(ErasureSchemaResolver::class);
		$destruction = $this->createMock(ObjectDestructionInterface::class);
		$objects     = $this->createMock(ObjectWriterInterface::class);

		$steps = new ErasureDestructionSteps(schemas: $schemas, destruction: $destruction, objects: $objects);

		$this->assertSame($schemas, $steps->schemas);
		$this->assertSame($destruction, $steps->destruction);
		$this->assertSame($objects, $steps->objects);
	}//end testTheDestructionStepsCarryTheirCollaborators()

	/**
	 * The counters carry the co-subject probe, the scope counter and the party counter.
	 *
	 * @return void
	 */
	public function testTheCountersCarryTheirCollaborators(): void {
		$coSubjects   = $this->createMock(CoSubjectProbe::class);
		$scopeCounter = $this->createMock(ErasureScopeCounter::class);
		$parties      = new SubjectPartyCounter();

		$counters = new ErasureCounters(coSubjects: $coSubjects, scopeCounter: $scopeCounter, parties: $parties);

		$this->assertSame($coSubjects, $counters->coSubjects);
		$this->assertSame($scopeCounter, $counters->scopeCounter);
		$this->assertSame($parties, $counters->parties);
	}//end testTheCountersCarryTheirCollaborators()
}//end class
