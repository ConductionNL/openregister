<?php

/**
 * The v2 manifest schema lives in exactly two places in the repository and both are the same file.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/openregister-app-manifest/spec.md#requirement-req-or-man-001-manifest-file-exists-at-canonical-location
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

#[CoversNothing]
class ManifestSchemaCopiesTest extends TestCase {

	private const SCHEMA_FILE = 'app-manifest-v2.schema.json';

	private const CANONICAL_URL = 'https://raw.githubusercontent.com/ConductionNL/nextcloud-vue/main/src/schemas/app-manifest-v2.schema.json';

	private const ALLOWED_COPIES = ['lib/Settings/schemas/app-manifest-v2.schema.json', 'tests/schemas/app-manifest-v2.schema.json'];

	/**
	 * The manifest points at the published schema, not at a local file.
	 *
	 * @return void
	 */
	public function testTheManifestReferencesTheCanonicalSchemaUrl(): void {
		$manifest = json_decode(file_get_contents($this->root().'/src/manifest.json') ?: '', true);

		$this->assertIsArray($manifest);
		$this->assertSame(expected: self::CANONICAL_URL, actual: $manifest['$schema'] ?? null);
	}//end testTheManifestReferencesTheCanonicalSchemaUrl()

	/**
	 * Only the runtime copy and the CI fallback exist; a third copy fails the test.
	 *
	 * @return void
	 */
	public function testOnlyTheRuntimeAndTheTestCopyExist(): void {
		$found = $this->copiesInRepository();
		sort($found);

		$this->assertSame(expected: self::ALLOWED_COPIES, actual: $found);
	}//end testOnlyTheRuntimeAndTheTestCopyExist()

	/**
	 * The two copies are byte for byte the same, so neither drifts from the other.
	 *
	 * @return void
	 */
	public function testTheTwoCopiesAreIdentical(): void {
		$runtime  = file_get_contents($this->root().'/'.self::ALLOWED_COPIES[0]);
		$fallback = file_get_contents($this->root().'/'.self::ALLOWED_COPIES[1]);

		$this->assertNotFalse($runtime);
		$this->assertNotSame(expected: '', actual: $runtime);
		$this->assertSame(expected: $runtime, actual: $fallback);
	}//end testTheTwoCopiesAreIdentical()

	/**
	 * The repository root, found from this file.
	 *
	 * @return string The absolute path of the repository root.
	 */
	private function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * Every schema copy under the repository, skipping installed dependencies and git data.
	 *
	 * @return list<string> The copies' paths relative to the repository root.
	 */
	private function copiesInRepository(): array {
		$root    = $this->root();
		$skipped = ['vendor', 'node_modules', '.git', 'js', 'build'];
		$tree    = new RecursiveDirectoryIterator($root, (FilesystemIterator::SKIP_DOTS));
		$filter  = new RecursiveCallbackFilterIterator(
			$tree,
			static function (\SplFileInfo $entry) use ($skipped, $root): bool {
				$relative = ltrim(substr($entry->getPathname(), strlen($root)), '/');
				return ($entry->isDir() === false) || (in_array($relative, $skipped, true) === false);
			}
		);

		$copies = [];
		foreach (new RecursiveIteratorIterator($filter) as $file) {
			if ($file->getFilename() === self::SCHEMA_FILE) {
				$copies[] = ltrim(substr($file->getPathname(), strlen($root)), '/');
			}
		}

		return $copies;
	}//end copiesInRepository()
}//end class
