<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Service\Operations\IndexReconciliationProbes;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The probe definitions IndexReconciliationProbes reads from index-reconciliation-probes.json:
 * each one names a public static query builder of the class and a repair kind it knows.
 */
#[CoversClass(\OCA\OpenRegister\Service\Operations\IndexReconciliationProbes::class)]
class IndexReconciliationProbesFileTest extends TestCase {

	/**
	 * @return array<string, array<string, string|null>>
	 */
	private function definitions(): array {
		$probes      = new IndexReconciliationProbes($this->createStub(IAppConfig::class));
		$definitions = new ReflectionMethod($probes, 'definitions');

		return $definitions->invoke(null);
	}

	public function testEveryProbeNamesAPublicStaticQueryBuilder(): void {
		foreach ($this->definitions() as $slug => $probe) {
			$this->assertTrue(method_exists(IndexReconciliationProbes::class, (string) $probe['query']), $slug);
			$method = new ReflectionMethod(IndexReconciliationProbes::class, (string) $probe['query']);
			$this->assertTrue($method->isPublic() && $method->isStatic(), $slug);
		}
	}

	public function testEveryProbeHasAKnownRepairKindAndATable(): void {
		$kinds = [
			IndexReconciliationProbes::REPAIR_DELETE,
			IndexReconciliationProbes::REPAIR_QUEUE_FILE_EXTRACTION,
			IndexReconciliationProbes::REPAIR_MARK_FOR_VECTORISATION,
		];
		$definitions = $this->definitions();

		$slugs       = ['index-file-missing', 'index-chunk-orphaned', 'index-object-chunk-orphaned', 'index-chunk-stale', 'index-embedding-missing', 'index-embedding-orphaned'];

		$this->assertSame($slugs, array_keys($definitions));
		foreach ($definitions as $slug => $probe) {
			$this->assertContains($probe['repairKind'], $kinds, $slug);
			$this->assertNotSame('', (string) $probe['table'], $slug);
		}
	}
}
