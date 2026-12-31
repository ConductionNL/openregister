<?php

/**
 * QualityAuditDefinitionCheck: what is wrong with a quality audit definition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Service\Quality\QualityAuditDefinitionCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Quality\QualityAuditDefinitionCheck::class)]
final class QualityAuditDefinitionCheckTest extends TestCase {

	/**
	 * A sound audit: a name, a population, one rule and a tolerance.
	 *
	 * @var array<string, mixed>
	 */
	private const AUDIT = [
		'name' => 'Addresses complete',
		'population' => ['register' => 'bag', 'schema' => 'address', 'filters' => ['active' => true]],
		'rules' => [['type' => 'required', 'field' => 'postcode']],
		'tolerance' => 0.9,
	];

	/**
	 * A sound audit has no faults, also with a numeric register and schema and no filters.
	 *
	 * @return void
	 */
	public function testASoundAuditHasNoFaults(): void {
		$check = new QualityAuditDefinitionCheck();

		$this->assertSame([], $check->faults(audit: self::AUDIT));
		$this->assertSame([], $check->faults(audit: array_merge(self::AUDIT, ['population' => ['register' => 1, 'schema' => 2], 'tolerance' => 1])));
	}//end testASoundAuditHasNoFaults()

	/**
	 * Malformed audits, each with the faults it is refused for.
	 *
	 * @return array<string, array{array<string, mixed>, array<int, string>}>
	 */
	public static function malformed(): array {
		return [
			'no name' => [['name' => ' '], ['name: an audit needs a name.']],
			'population not an object' => [['population' => 'bag'], ['population: an audit needs a population naming a register and a schema.']],
			'empty register and schema' => [
				['population' => ['register' => '', 'schema' => 1.5]],
				['population.register: the population names no register.', 'population.schema: the population names no schema.'],
			],
			'filters as a list' => [['population' => ['register' => 'bag', 'schema' => 'address', 'filters' => ['active']]], ['population.filters: an object of field and value.']],
			'filters as text' => [['population' => ['register' => 'bag', 'schema' => 'address', 'filters' => 'active']], ['population.filters: an object of field and value.']],
			'no rules' => [['rules' => []], ['rules: an audit needs at least one rule.']],
			'second rule unknown, third without field' => [
				['rules' => [['type' => 'format', 'field' => 'email'], 'required', ['type' => 'freshness', 'field' => ' ']]],
				['rules[1]: the type is one of required, format, freshness.', 'rules[2]: the rule names no field.'],
			],
			'tolerance below 0' => [['tolerance' => -0.1], ['tolerance: a number from 0 to 1.']],
			'tolerance missing' => [['tolerance' => null], ['tolerance: a number from 0 to 1.']],
		];
	}//end malformed()

	/**
	 * A malformed audit is refused naming every fault, in order.
	 *
	 * @param array<string, mixed> $change The fields that differ from the sound audit.
	 * @param array<int, string>   $faults The faults named.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedAuditIsRefusedNamingEachFault(array $change, array $faults): void {
		$this->assertSame($faults, (new QualityAuditDefinitionCheck())->faults(audit: array_merge(self::AUDIT, $change)));
	}//end testAMalformedAuditIsRefusedNamingEachFault()

	/**
	 * An empty definition names every missing part at once.
	 *
	 * @return void
	 */
	public function testAnEmptyDefinitionNamesEveryMissingPart(): void {
		$this->assertSame(
			[
				'name: an audit needs a name.',
				'population: an audit needs a population naming a register and a schema.',
				'rules: an audit needs at least one rule.',
				'tolerance: a number from 0 to 1.',
			],
			(new QualityAuditDefinitionCheck())->faults(audit: [])
		);
	}//end testAnEmptyDefinitionNamesEveryMissingPart()
}//end class
