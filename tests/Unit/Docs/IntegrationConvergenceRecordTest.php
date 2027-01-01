<?php

/**
 * The integration-registry versus IReferenceProvider decision record says what its spec requires, grounded in the code.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Docs
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-registry-reference-provider-convergence/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Docs;

use OCA\OpenRegister\Reference\ObjectReferenceProvider;
use OCA\OpenRegister\Service\Integration\IntegrationProvider;
use OCP\Collaboration\Reference\IReferenceProvider;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads docs/development-notes/integration-registry-vs-reference-provider.md section by section.
 */
#[CoversNothing]
final class IntegrationConvergenceRecordTest extends TestCase {

	/**
	 * The record, relative to the repository root.
	 *
	 * @var string
	 */
	private const RECORD = 'docs/development-notes/integration-registry-vs-reference-provider.md';

	/**
	 * The three recommendations the spec allows.
	 *
	 * @var list<string>
	 */
	private const RECOMMENDATIONS = ['PARTIAL-CONVERGE', 'KEEP-SEPARATE-BUT-ALIGN', 'CONVERGE'];

	/**
	 * The absolute path of a file under the repository root.
	 *
	 * @param string $relative The path from the repository root.
	 *
	 * @return string
	 */
	private static function path(string $relative): string {
		return dirname(__DIR__, 3).'/'.$relative;
	}//end path()

	/**
	 * The body of one `## ` section of the record, without its heading.
	 *
	 * @param string $heading The section heading, without the hashes.
	 *
	 * @return string
	 */
	private function section(string $heading): string {
		$record = (string) file_get_contents(self::path(relative: self::RECORD));
		$parts  = preg_split('/^## /m', $record);
		foreach ($parts as $part) {
			if (str_starts_with($part, $heading) === true) {
				return substr($part, strlen($heading));
			}
		}

		$this->fail('The record has no section "'.$heading.'".');
	}//end section()

	/**
	 * The rows of the first markdown table in a section, each as its trimmed cells.
	 *
	 * @param string $section The section body.
	 *
	 * @return list<list<string>>
	 */
	private static function tableRows(string $section): array {
		$rows = [];
		foreach (explode("\n", $section) as $line) {
			if (str_starts_with($line, '|') === false || preg_match('/^\|[-| ]+\|$/', $line) === 1) {
				continue;
			}

			$rows[] = array_map('trim', array_slice(explode('|', $line), 1, -1));
		}

		return array_slice($rows, 1);
	}//end tableRows()

	/**
	 * Every responsibility the spec lists is a matrix row in exactly one bucket, and says whether IReferenceProvider covers it.
	 *
	 * @spec openspec/specs/integration-registry-reference-provider-convergence/spec.md#scenario-matrix-classifies-read-vs-value-add-responsibilities
	 *
	 * @return void
	 */
	public function testMatrixClassifiesEveryResponsibilityOnce(): void {
		$rows = self::tableRows(section: $this->section(heading: 'Why (responsibilities matrix)'));
		$this->assertNotEmpty($rows);

		$needles = ['`list(', '`get(', '`create', 'update', 'delete', '`getId/getLabel/getIcon/getGroup`', '_links` tables', '`(register, schema, objectId)` scoping'];
		foreach ($needles as $needle) {
			$matching = array_filter($rows, static fn (array $row): bool => str_contains($row[0], $needle));
			$this->assertCount(1, $matching, 'Exactly one matrix row names '.$needle.'.');
		}

		foreach ($rows as $row) {
			$this->assertCount(3, $row, 'Every matrix row has a responsibility, a bucket and a coverage answer.');
			$isRead     = str_contains($row[1], 'READ');
			$isValueAdd = str_contains($row[1], 'VALUE-ADD');
			$this->assertTrue($isRead !== $isValueAdd, 'The row '.$row[0].' sits in exactly one bucket, not "'.$row[1].'".');
			if ($isRead === true) {
				$this->assertMatchesRegularExpression('/^\**(Yes|No|Partial)\b/', $row[2], 'The READ row '.$row[0].' says whether IReferenceProvider covers it.');
			}
		}
	}//end testMatrixClassifiesEveryResponsibilityOnce()

	/**
	 * The matrix names methods that exist and the reference provider OpenRegister already ships.
	 *
	 * @spec openspec/specs/integration-registry-reference-provider-convergence/spec.md#scenario-matrix-is-grounded-in-the-actual-code
	 *
	 * @return void
	 */
	public function testMatrixIsGroundedInTheCode(): void {
		$matrix   = $this->section(heading: 'Why (responsibilities matrix)');
		$contract = new \ReflectionClass(IntegrationProvider::class);
		foreach (['getId', 'getLabel', 'getIcon', 'getGroup', 'getStorageStrategy'] as $method) {
			$this->assertStringContainsString($method, $matrix);
			$this->assertTrue($contract->hasMethod($method), 'IntegrationProvider declares '.$method.'().');
		}

		$providers = array_merge(
			glob(self::path(relative: 'lib/Service/Integration/BuiltinProviders/*.php')),
			glob(self::path(relative: 'lib/Service/Integration/Providers/*.php'))
		);
		$sources   = implode("\n", array_map('file_get_contents', $providers));
		foreach (['list', 'get', 'create', 'update', 'delete'] as $verb) {
			$this->assertMatchesRegularExpression('/public function '.$verb.'\(ObjectRef \$ref/', $sources, 'A built-in provider implements the '.$verb.' verb the matrix names.');
		}

		$this->assertStringContainsString('ObjectReferenceProvider', $matrix.$this->section(heading: 'Headline recommendation'));
		$this->assertTrue(is_subclass_of(ObjectReferenceProvider::class, IReferenceProvider::class));
	}//end testMatrixIsGroundedInTheCode()

	/**
	 * The headline states exactly one recommendation, and the rationale names the matrix and ADR-041.
	 *
	 * @spec openspec/specs/integration-registry-reference-provider-convergence/spec.md#scenario-recommendation-is-explicit-and-singular
	 *
	 * @return void
	 */
	public function testRecommendationIsExplicitAndSingular(): void {
		$headline = $this->section(heading: 'Headline recommendation');
		preg_match_all('/\*\*([A-Z-]+)\.\*\*/', $headline, $bold);
		$stated = array_values(array_intersect($bold[1], self::RECOMMENDATIONS));
		$this->assertCount(1, $stated, 'The headline states exactly one recommendation in bold.');

		$record = (string) file_get_contents(self::path(relative: self::RECORD));
		$this->assertStringContainsString('ADR-041', $record);
		$this->assertStringContainsString('## Why (responsibilities matrix)', $record);
	}//end testRecommendationIsExplicitAndSingular()

	/**
	 * The follow-up lists its phases in order and the risks are enumerated.
	 *
	 * @spec openspec/specs/integration-registry-reference-provider-convergence/spec.md#scenario-phased-plan-and-risks-accompany-a-converging-recommendation
	 *
	 * @return void
	 */
	public function testPhasesAreOrderedAndRisksEnumerated(): void {
		preg_match_all('/^- \*\*Phase ([A-Z])\b/m', $this->section(heading: 'Phased follow-up'), $phases);
		$this->assertGreaterThanOrEqual(2, count($phases[1]));
		$this->assertSame(array_slice(range('A', 'Z'), 0, count($phases[1])), $phases[1], 'The phases run A, B, C, ... in order.');

		preg_match_all('/^- \*\*R(\d+)\*\*/m', $this->section(heading: 'Risks'), $risks);
		$this->assertNotEmpty($risks[1]);
		$this->assertSame(range(1, count($risks[1])), array_map('intval', $risks[1]), 'The risks are numbered R1, R2, ... in order.');
	}//end testPhasesAreOrderedAndRisksEnumerated()

	/**
	 * The blast radius names the load-bearing dependents and the effect of each choice on them.
	 *
	 * @spec openspec/specs/integration-registry-reference-provider-convergence/spec.md#scenario-blast-radius-names-the-load-bearing-dependents
	 *
	 * @return void
	 */
	public function testBlastRadiusNamesTheDependents(): void {
		$section = $this->section(heading: 'Migration blast radius');
		$rows    = self::tableRows(section: $section);
		$named   = implode("\n", array_column($rows, 0));
		foreach (['referenceType', 'useIntegrationRegistry', 'single-entity', 'ADR-019', 'ADR-036'] as $dependent) {
			$this->assertStringContainsString($dependent, $section);
		}

		$this->assertMatchesRegularExpression('/\b\d+ built-in providers\b/', $named);

		foreach ($rows as $row) {
			$this->assertCount(3, $row);
			foreach ([$row[1], $row[2]] as $effect) {
				$this->assertMatchesRegularExpression('/BREAK|CONTRADICT|ORPHAN|Preserve|Transparent/i', $effect, 'The effect on '.$row[0].' is stated.');
			}
		}
	}//end testBlastRadiusNamesTheDependents()
}//end class
