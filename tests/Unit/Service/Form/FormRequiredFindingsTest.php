<?php

/**
 * The required family of findings: required properties nothing fills.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-openregister-must-judge-a-forms-mapping-against-its-destination-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormRequiredFindings;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Form\FormRequiredFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ServerFilledProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFinding::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class FormRequiredFindingsTest extends TestCase {

	private FormRequiredFindings $findings;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => $parameters === [] ? $text : vsprintf($text, $parameters)
		);

		$this->findings = new FormRequiredFindings(l10n: $l10n);
	}//end setUp()

	public function testOnlyRequiredPropertiesNothingFillsAreFindings(): void {
		$schema = new Schema();
		$schema->setRequired(['title', 'caseType', 'reference']);
		$schema->setProperties(
			[
				'title' => ['type' => 'string'],
				'caseType' => ['type' => 'string'],
				'reference' => ['type' => 'string', 'default' => 'Z-0001'],
				'channel' => ['type' => 'string', 'required' => true],
			]
		);

		$findings = $this->findings->findings(schema: $schema, sourced: ['title']);

		$this->assertSame(['caseType', 'channel'], array_column($findings, 'property'));
		$this->assertSame([FormDestinationValidator::REQUIRED_UNMAPPED, FormDestinationValidator::REQUIRED_UNMAPPED], array_column($findings, 'code'));
	}//end testOnlyRequiredPropertiesNothingFillsAreFindings()
}//end class
