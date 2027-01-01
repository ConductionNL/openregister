<?php

/**
 * Tests for the schema and mapping check of a journey write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers take positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Form\FormDestination;
use OCA\OpenRegister\Service\Form\FormDestinationValidatorInterface;
use OCA\OpenRegister\Service\Form\JourneyWriteDestinationCheck;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An unknown schema is one finding; a found schema's mapping findings carry the step.
 */
#[CoversClass(JourneyWriteDestinationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class JourneyWriteDestinationCheckTest extends TestCase {

	/**
	 * A translator that returns the text untouched.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		return $l10n;
	}//end l10n()

	/**
	 * A schema the author cannot find gives one finding, and the mapping is not judged.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaIsNamed(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new RuntimeException('gone'));
		$destinations = $this->createMock(FormDestinationValidatorInterface::class);
		$destinations->expects($this->never())->method('validate');

		$check    = new JourneyWriteDestinationCheck(schemas: $schemas, destinations: $destinations, l10n: $this->l10n());
		$findings = $check->findings(write: ['schema' => ' missing '], stepId: 's1');

		$this->assertCount(expectedCount: 1, haystack: $findings);
		$this->assertSame(expected: 's1', actual: $findings[0]['step']);
		$this->assertSame(expected: JourneyWriteDestinationCheck::WRITE_SCHEMA, actual: $findings[0]['code']);
	}//end testAnUnknownSchemaIsNamed()

	/**
	 * A found schema's mapping is judged, the schema is looked up trimmed, and each finding carries the step.
	 *
	 * @return void
	 */
	public function testMappingFindingsCarryTheStep(): void {
		$schema  = new Schema();
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')->with('person')->willReturn($schema);
		$destinations = $this->createMock(FormDestinationValidatorInterface::class);
		$destinations->expects($this->once())->method('validate')
			->with(['fields' => ['a' => 'b']], $this->callback(static fn (FormDestination $d): bool => $d->schema === $schema))
			->willReturn([['code' => 'mapping-unknown', 'message' => 'x']]);

		$check    = new JourneyWriteDestinationCheck(schemas: $schemas, destinations: $destinations, l10n: $this->l10n());
		$findings = $check->findings(write: ['schema' => ' person ', 'mapping' => ['fields' => ['a' => 'b']]], stepId: 's2');

		$this->assertSame(expected: [['step' => 's2', 'code' => 'mapping-unknown', 'message' => 'x']], actual: $findings);
	}//end testMappingFindingsCarryTheStep()
}//end class
