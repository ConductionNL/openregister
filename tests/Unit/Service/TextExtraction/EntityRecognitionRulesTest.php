<?php

/**
 * EntityRecognitionRulesTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionPeople;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionRules;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\JurisdictionPatternSets;
use OCA\OpenRegister\Kernel\Contracts\DetectionPolicyInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\Anonymisation\OfficialsDirectory;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The rule bundle of the entity recognition handler keeps the old optional defaults.
 */
#[CoversClass(EntityRecognitionRules::class)]
#[CoversClass(EntityRecognitionPeople::class)]
#[UsesClass(JurisdictionPatternSets::class)]
final class EntityRecognitionRulesTest extends TestCase {

	public function testTheDefaultsAreTheOldOptionalDefaults(): void {
		$rules = new EntityRecognitionRules();

		$this->assertNull($rules->fileSettings);
		$this->assertNull($rules->policy);
		$this->assertInstanceOf(JurisdictionPatternSets::class, $rules->patternSets);
		$this->assertNull($rules->people->officials);
		$this->assertNull($rules->people->personRegisters);
	}

	public function testEveryCollaboratorIsCarriedAsGiven(): void {
		$settings  = $this->createMock(RedactionSettingsInterface::class);
		$patterns  = new JurisdictionPatternSets();
		$policy    = $this->createMock(DetectionPolicyInterface::class);
		$officials = $this->createMock(OfficialsDirectory::class);
		$registers = $this->createMock(PersonRegisterMatcher::class);

		$rules = new EntityRecognitionRules(
			fileSettings: $settings,
			patternSets: $patterns,
			policy: $policy,
			people: new EntityRecognitionPeople(officials: $officials, personRegisters: $registers)
		);

		$this->assertSame($settings, $rules->fileSettings);
		$this->assertSame($patterns, $rules->patternSets);
		$this->assertSame($policy, $rules->policy);
		$this->assertSame($officials, $rules->people->officials);
		$this->assertSame($registers, $rules->people->personRegisters);
	}
}
