<?php

/**
 * The PDF anonymisation path runs on Conduction's sapp fork, pinned to one commit.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Reads composer.json the way a maintainer does.
 */
class ComposerSappForkTest extends TestCase {

	/**
	 * Composer.json lists the fork as a repository, and ddn/sapp resolves to a
	 * dev branch of it pinned to a full commit hash.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md#scenario-composer-manifest-carries-the-fork-repository
	 *
	 * @return void
	 */
	public function testTheManifestCarriesTheForkPinnedToACommit(): void {
		$manifest = json_decode((string) file_get_contents(__DIR__ . '/../../../composer.json'), true, 512, JSON_THROW_ON_ERROR);

		$this->assertContains(
			'https://github.com/ConductionNL/sapp',
			array_column($manifest['repositories'] ?? [], 'url')
		);
		$this->assertMatchesRegularExpression('/^dev-[\w\/.-]+#[0-9a-f]{40}$/', (string) ($manifest['require']['ddn/sapp'] ?? ''));
	}//end testTheManifestCarriesTheForkPinnedToACommit()
}//end class
