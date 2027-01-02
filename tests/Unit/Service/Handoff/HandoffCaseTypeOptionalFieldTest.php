<?php

/**
 * Unit test for the optional `caseType` field of the ns#Case handoff contract.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Service\Handoff\HandoffBindings;
use OCA\OpenRegister\Service\Handoff\HandoffContractBindingValidator;
use OCA\OpenRegister\Service\Handoff\HandoffKindContracts;
use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use OCA\OpenRegister\Service\Handoff\HandoffMappingSource;
use OCA\OpenRegister\Service\Handoff\HandoffProviders;
use OCA\OpenRegister\Kernel\Contracts\Core\SemanticTypeResolverInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins that a case handoff can name the case type and that an implementer that does not bind it still accepts the handoff.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
#[CoversClass(HandoffBindings::class)]
#[CoversClass(HandoffContractBindingValidator::class)]
#[CoversClass(HandoffMappingEvaluator::class)]
#[UsesClass(HandoffKindContracts::class)]
#[UsesClass(HandoffMappingSource::class)]
#[UsesClass(HandoffProviders::class)]
class HandoffCaseTypeOptionalFieldTest extends TestCase {

	private const CASE_URI = 'https://openregister.app/ns#Case';

	/**
	 * The case schema of an implementer, binding the mandatory fields and, when asked, the case type.
	 *
	 * @param bool $bindsCaseType Whether the implementer binds `caseType` to its own property.
	 *
	 * @return array<string, mixed>
	 */
	private function implementer(bool $bindsCaseType): array {
		$map = [
			'title' => 'onderwerp',
			'summary' => 'omschrijving',
			'channel' => 'kanaal',
			'source' => 'herkomst',
		];
		if ($bindsCaseType === true) {
			$map['caseType'] = 'zaaktype';
		}

		return [
			'properties' => array_fill_keys(array_values($map), ['type' => 'string']),
			'implements' => [self::CASE_URI],
			'handoffContract' => [self::CASE_URI => $map],
		];
	}//end implementer()

	/**
	 * The bindings over a resolver that is never asked.
	 *
	 * @return HandoffBindings
	 */
	private function bindings(): HandoffBindings {
		return new HandoffBindings(
			providers: new HandoffProviders(
				semanticTypeResolver: $this->createMock(originalClassName: SemanticTypeResolverInterface::class),
				mappingEvaluator: new HandoffMappingEvaluator()
			)
		);
	}//end bindings()

	/**
	 * The contract lists `caseType` as optional, and an implementer is accepted with or without binding it.
	 *
	 * @return void
	 */
	public function testAnImplementerIsAcceptedWithOrWithoutTheCaseTypeBinding(): void {
		$this->assertContains(needle: 'caseType', haystack: HandoffKindContracts::allFields(kindUri: self::CASE_URI));
		$this->assertNotContains(needle: 'caseType', haystack: HandoffKindContracts::mandatoryFields(kindUri: self::CASE_URI));

		$validator = new HandoffContractBindingValidator();
		$this->assertSame(expected: [], actual: $validator->validate(schema: $this->implementer(bindsCaseType: true)));
		$this->assertSame(expected: [], actual: $validator->validate(schema: $this->implementer(bindsCaseType: false)));
	}//end testAnImplementerIsAcceptedWithOrWithoutTheCaseTypeBinding()

	/**
	 * The emitted case type lands on the implementer's own property when it binds it, and is left out when it does not.
	 *
	 * @return void
	 */
	public function testTheCreatedCaseCarriesTheCaseTypeOnlyWhereItIsBound(): void {
		$emitted = (new HandoffMappingEvaluator())->evaluate(
			mapping: [
				'title' => ['from' => 'subject'],
				'summary' => ['from' => 'details'],
				'channel' => ['const' => 'web'],
				'caseType' => ['const' => 'vergunning'],
			],
			source: new HandoffMappingSource(data: ['subject' => 'Kapotte lantaarnpaal', 'details' => 'Voor de deur'], provenance: [])
		);
		$this->assertSame(expected: 'vergunning', actual: $emitted['caseType']);

		$bound   = $this->bindings()->translateThroughBinding(
			fieldMap: $this->implementer(bindsCaseType: true)['handoffContract'][self::CASE_URI],
			contractData: $emitted
		);
		$unbound = $this->bindings()->translateThroughBinding(
			fieldMap: $this->implementer(bindsCaseType: false)['handoffContract'][self::CASE_URI],
			contractData: $emitted
		);

		$this->assertSame(expected: 'vergunning', actual: $bound['zaaktype']);
		$this->assertSame(expected: 'Kapotte lantaarnpaal', actual: $unbound['onderwerp']);
		$this->assertArrayNotHasKey(key: 'zaaktype', array: $unbound);
	}//end testTheCreatedCaseCarriesTheCaseTypeOnlyWhereItIsBound()
}//end class
