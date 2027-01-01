<?php

/**
 * OasDocumentReferenceWalk: every schema of a generated OpenAPI document reaches the reference repair, with its context.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Oas\OasDocumentReferenceWalk;
use OCA\OpenRegister\Service\Oas\OasReferenceRepair;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Oas\OasDocumentReferenceWalk::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasIssue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasReferenceRepair::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Oas\OasValidationReport::class)]
final class OasDocumentReferenceWalkTest extends TestCase {

	private const GONE = ['$ref' => '#/components/schemas/Gone'];

	private const STRING = ['type' => 'string', 'description' => 'Reference to Gone'];

	/**
	 * The paths of the issues the report holds.
	 *
	 * @param OasValidationReport $report The report.
	 *
	 * @return list<string>
	 */
	private static function issuePaths(OasValidationReport $report): array {
		return array_map(static fn ($issue): string => json_decode(json_encode($issue), true)['path'], $report->getIssues());
	}//end issuePaths()

	/**
	 * A dangling reference in a component schema, a request body and a response body is repaired in each place.
	 *
	 * @return void
	 */
	public function testEverySchemaOfTheDocumentIsRepaired(): void {
		$report = new OasValidationReport();
		$json   = ['application/json' => ['schema' => self::GONE]];
		$oas    = [
			'components' => ['schemas' => ['Known' => ['type' => 'object'], 'Bad' => self::GONE]],
			'paths'      => ['/x' => ['post' => ['requestBody' => ['content' => $json], 'responses' => ['200' => ['content' => $json]]]]],
		];

		$walk = new OasDocumentReferenceWalk(schemas: new OasReferenceRepair(['Known', 'Bad'], $report));
		$walk->repairComponentSchemas(oas: $oas);
		$walk->repairPaths(oas: $oas);

		$this->assertSame(self::STRING, $oas['components']['schemas']['Bad']);
		$this->assertSame(['type' => 'object'], $oas['components']['schemas']['Known']);
		$this->assertSame(self::STRING, $oas['paths']['/x']['post']['requestBody']['content']['application/json']['schema']);
		$this->assertSame(self::STRING, $oas['paths']['/x']['post']['responses']['200']['content']['application/json']['schema']);
		$this->assertSame(
			['components.schemas.Bad.$ref', 'paths./x.post.requestBody.$ref', 'paths./x.post.responses.200.$ref'],
			self::issuePaths(report: $report)
		);
	}//end testEverySchemaOfTheDocumentIsRepaired()

	/**
	 * Parts that are no arrays, or carry no content or schema, are passed over untouched.
	 *
	 * @return void
	 */
	public function testPartsWithoutSchemasArePassedOver(): void {
		$report = new OasValidationReport();
		$oas    = [
			'components' => ['schemas' => ['Odd' => 'not a schema']],
			'paths'      => [
				'/a' => 'not a path',
				'/b' => [
					'summary' => 'Things',
					'get'     => ['requestBody' => 'junk', 'responses' => ['200' => 'junk', '404' => ['description' => 'none']]],
					'put'     => ['requestBody' => ['content' => ['text/plain' => 'junk', 'application/json' => ['example' => 1]]]],
				],
			],
		];
		$before = $oas;

		$walk = new OasDocumentReferenceWalk(schemas: new OasReferenceRepair([], $report));
		$walk->repairComponentSchemas(oas: $oas);
		$walk->repairPaths(oas: $oas);

		$this->assertSame($before, $oas);
		$this->assertTrue($report->isEmpty());
	}//end testPartsWithoutSchemasArePassedOver()
}//end class
