<?php

/**
 * A data-provider leaf and an IReferenceProvider stay two mechanisms: no code bridges them.
 *
 * The leaf-reference-boundary decision says a leaf is not required to become a reference
 * provider, and that no adapter surfaces one as the other. A file that names both the
 * reference-provider contract and the leaf registration event is exactly such a bridge,
 * so this test finds none, and proves the scan sees both families.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/leaf-reference-boundary/spec.md#requirement-the-leaf-and-reference-provider-mechanisms-coexist-as-separate-contracts
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class LeafReferenceBoundaryTest extends TestCase {

	private const REFERENCE = '/\b(ADiscoverableReferenceProvider|IReferenceProvider|ISearchableReferenceProvider)\b/';

	private const LEAF = '/\b(RegisterLeafProvidersEvent|LeafRegistry|LeafRegistryInterface)\b/';

	/**
	 * Repo-relative lib files whose source matches a pattern.
	 *
	 * @param string $pattern The pattern.
	 *
	 * @return array<int, string> The files.
	 */
	private function filesMatching(string $pattern): array {
		$root = dirname(__DIR__, 3) . '/lib';
		$hits = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			if (preg_match($pattern, (string)file_get_contents($file->getPathname())) === 1) {
				$hits[] = substr($file->getPathname(), strlen($root) + 1);
			}
		}

		sort($hits);

		return $hits;
	}//end filesMatching()

	public function testTheScanSeesBothMechanisms(): void {
		$this->assertContains('Reference/ObjectReferenceProvider.php', $this->filesMatching(self::REFERENCE));
		$this->assertContains('Service/Integration/LeafRegistry.php', $this->filesMatching(self::LEAF));
	}//end testTheScanSeesBothMechanisms()

	public function testNoFileBridgesAReferenceProviderAndALeaf(): void {
		$this->assertSame([], array_values(array_intersect($this->filesMatching(self::REFERENCE), $this->filesMatching(self::LEAF))));
	}//end testNoFileBridgesAReferenceProviderAndALeaf()
}//end class
