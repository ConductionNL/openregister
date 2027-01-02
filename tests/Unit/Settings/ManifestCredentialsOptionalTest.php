<?php

/**
 * A manifest without a `credentials` field validates against the manifest schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;

/**
 * The vendored v2 manifest schema keeps `credentials` optional and typed.
 */
class ManifestCredentialsOptionalTest extends TestCase {

	private const SCHEMA_ID = 'https://raw.githubusercontent.com/ConductionNL/nextcloud-vue/main/src/schemas/app-manifest-v2.schema.json';

	/**
	 * An existing manifest with no `credentials` field still validates.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-manifest-without-credentials-still-validates
	 *
	 * @return void
	 */
	public function testAManifestWithoutCredentialsValidates(): void {
		$manifest = ['$schema' => self::SCHEMA_ID, 'version' => '1.0.0', 'menu' => [], 'pages' => []];

		self::assertArrayNotHasKey(key: 'credentials', array: $manifest);
		self::assertTrue(condition: $this->validates(manifest: $manifest));
	}//end testAManifestWithoutCredentialsValidates()

	/**
	 * The field is checked when it is present: a non-list is refused, a list is accepted.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-manifest-without-credentials-still-validates
	 *
	 * @return void
	 */
	public function testACredentialsFieldIsStillChecked(): void {
		$base = ['$schema' => self::SCHEMA_ID, 'version' => '1.0.0', 'menu' => [], 'pages' => []];

		self::assertTrue(condition: $this->validates(manifest: $base + ['credentials' => []]));
		self::assertFalse(condition: $this->validates(manifest: $base + ['credentials' => 'github']));
	}//end testACredentialsFieldIsStillChecked()

	/**
	 * Whether a manifest validates against the vendored v2 schema.
	 *
	 * @param array<string, mixed> $manifest The manifest.
	 *
	 * @return bool
	 */
	private function validates(array $manifest): bool {
		$schema = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/schemas/app-manifest-v2.schema.json'));
		$data   = json_decode((string)json_encode($manifest));

		return (new Validator())->validate($data, $schema)->isValid();
	}//end validates()
}//end class
