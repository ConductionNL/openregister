<?php

/**
 * NlGovDateTimeRules: formats that are not RFC 3339, a date format on a non-string,
 * and examples or defaults that do not match their format, at every depth of a schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-validation/spec.md#requirement-every-rule-of-the-nlgov-api-design-rules-is-reported
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use OCA\OpenRegister\Service\Oas\NlGovDateTimeRules;
use OCA\OpenRegister\Service\Oas\NlGovFindings;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Oas\NlGovDateTimeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Oas\OasIssueLog::class)]
class NlGovDateTimeRulesTest extends TestCase {

	private const FORMAT = '/core/date-time/format';

	private const OMIT_TIME = '/core/date-time/date-omit-time-portion';

	/**
	 * Check a document whose only schema is `Zaak` and return the report.
	 *
	 * @param array<string, mixed> $zaak The schema.
	 *
	 * @return OasValidationReport
	 */
	private static function checked(array $zaak): OasValidationReport {
		$report = new OasValidationReport();
		(new NlGovDateTimeRules(new NlGovFindings($report)))->check(['components' => ['schemas' => ['Zaak' => $zaak]]]);

		return $report;
	}//end checked()

	/**
	 * The paths the report flags for one rule.
	 *
	 * @param OasValidationReport $report The report.
	 * @param string              $rule   The rule id.
	 *
	 * @return list<string>
	 */
	private static function pathsFor(OasValidationReport $report, string $rule): array {
		return array_values(
			array_map(
				static fn (array $issue): string => $issue['path'],
				array_filter($report->getWarnings(), static fn (array $issue): bool => ($issue['rule'] ?? null) === $rule)
			)
		);
	}//end pathsFor()

	/**
	 * A document without schemas, or with schemas that are not a map, is not checked.
	 *
	 * @return void
	 */
	public function testADocumentWithoutSchemasHasNoFindings(): void {
		$report = new OasValidationReport();
		$rules = new NlGovDateTimeRules(new NlGovFindings($report));
		$rules->check([]);
		$rules->check(['components' => ['schemas' => 'none']]);
		$rules->check(['components' => ['schemas' => ['Zaak' => 'not a schema']]]);

		$this->assertSame([], $report->getWarnings());
	}//end testADocumentWithoutSchemasHasNoFindings()

	/**
	 * A date format outside RFC 3339 is flagged in every spelling; other formats are left alone.
	 *
	 * @return void
	 */
	public function testANonRfcDateFormatIsFlaggedAndOtherFormatsAreNot(): void {
		$report = self::checked(
			[
				'type' => 'object',
				'properties' => [
					'a' => ['type' => 'string', 'format' => 'date_time'],
					'b' => ['type' => 'integer', 'format' => 'Unix-Time'],
					'c' => ['type' => 'string', 'format' => 'timestamp'],
					'd' => ['type' => 'string', 'format' => 'email'],
					'e' => ['type' => 'string', 'format' => 'uuid'],
				],
			]
		);

		$this->assertSame(
			[
				'components.schemas.Zaak.properties.a.format',
				'components.schemas.Zaak.properties.b.format',
				'components.schemas.Zaak.properties.c.format',
			],
			self::pathsFor($report, self::FORMAT)
		);
		$this->assertStringContainsString('"date_time" is not an RFC 3339 format', $report->getWarnings()[0]['message']);
	}//end testANonRfcDateFormatIsFlaggedAndOtherFormatsAreNot()

	/**
	 * An RFC 3339 format on a type that is not a string is flagged on `type`; a nullable string is fine.
	 *
	 * @return void
	 */
	public function testAnRfcFormatOnANonStringIsFlaggedOnItsType(): void {
		$report = self::checked(
			[
				'properties' => [
					'when' => ['type' => 'integer', 'format' => 'date-time'],
					'pair' => ['type' => ['number', 'null'], 'format' => 'date'],
					'ok' => ['type' => ['string', 'null'], 'format' => 'date'],
					'untyped' => ['format' => 'time'],
				],
			]
		);

		$this->assertSame(
			['components.schemas.Zaak.properties.when.type', 'components.schemas.Zaak.properties.pair.type'],
			self::pathsFor($report, self::FORMAT)
		);
		$this->assertStringContainsString('declared on type "number|null"', $report->getWarnings()[1]['message']);
	}//end testAnRfcFormatOnANonStringIsFlaggedOnItsType()

	/**
	 * Examples and defaults must match their format; a date with a time portion has its own rule.
	 *
	 * @return void
	 */
	public function testExamplesAndDefaultsMustMatchTheirFormat(): void {
		$report = self::checked(
			[
				'properties' => [
					'goodDate' => ['type' => 'string', 'format' => 'date', 'example' => '2026-12-28', 'default' => '2026-01-01'],
					'goodTime' => ['type' => 'string', 'format' => 'date-time', 'example' => '2026-12-28T10:00:00.5+01:00'],
					'goodClock' => ['type' => 'string', 'format' => 'time', 'example' => '10:00:00Z'],
					'dateWithTime' => ['type' => 'string', 'format' => 'date', 'example' => '2026-12-28T10:00:00Z'],
					'dateWithSpace' => ['type' => 'string', 'format' => 'date', 'default' => '2026-12-28 10:00'],
					'noZone' => ['type' => 'string', 'format' => 'date-time', 'example' => '2026-12-28T10:00:00'],
					'dutch' => ['type' => 'string', 'format' => 'date', 'default' => '28-12-2026'],
					'notText' => ['type' => 'string', 'format' => 'date', 'example' => 20261228],
				],
			]
		);

		$this->assertSame(
			[
				'components.schemas.Zaak.properties.dateWithTime.example',
				'components.schemas.Zaak.properties.dateWithSpace.default',
			],
			self::pathsFor($report, self::OMIT_TIME)
		);
		$this->assertSame(
			[
				'components.schemas.Zaak.properties.noZone.example',
				'components.schemas.Zaak.properties.dutch.default',
			],
			self::pathsFor($report, self::FORMAT)
		);
	}//end testExamplesAndDefaultsMustMatchTheirFormat()

	/**
	 * The rules reach properties, items, additionalProperties and every member of allOf, anyOf and oneOf.
	 *
	 * @return void
	 */
	public function testNestedSchemasAreWalked(): void {
		$bad = ['type' => 'string', 'format' => 'datetime'];
		$report = self::checked(
			[
				'properties' => ['list' => ['type' => 'array', 'items' => ['properties' => ['deep' => $bad]]]],
				'additionalProperties' => $bad,
				'allOf' => [['type' => 'object'], $bad],
				'anyOf' => [$bad],
				'oneOf' => 'not a list',
			]
		);

		$this->assertSame(
			[
				'components.schemas.Zaak.properties.list.items.properties.deep.format',
				'components.schemas.Zaak.additionalProperties.format',
				'components.schemas.Zaak.allOf.1.format',
				'components.schemas.Zaak.anyOf.0.format',
			],
			self::pathsFor($report, self::FORMAT)
		);
	}//end testNestedSchemasAreWalked()
}//end class
