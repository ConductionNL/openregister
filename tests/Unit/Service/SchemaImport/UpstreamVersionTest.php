<?php

/**
 * Unit test for UpstreamVersion.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport;

use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\UpstreamVersion::class)]
class UpstreamVersionTest extends TestCase {

	public function testAVersionAloneFillsTheOptionalFieldsWithTheirDefaults(): void {
		$version = new UpstreamVersion(['version' => 'v1.2.0']);

		$this->assertSame('v1.2.0', $version->version);
		$this->assertSame('', $version->url);
		$this->assertNull($version->etag);
		$this->assertNull($version->commit);
		$this->assertNull($version->fetchedAt);
	}

	public function testEveryFieldOfTheRecordIsKept(): void {
		$version = new UpstreamVersion([
			'version'   => '2026-12-01',
			'url'       => 'https://example.org/schema.json',
			'etag'      => '"abc123"',
			'commit'    => '0f1e2d3c',
			'fetchedAt' => '2026-12-29T10:00:00+00:00',
		]);

		$this->assertSame('2026-12-01', $version->version);
		$this->assertSame('https://example.org/schema.json', $version->url);
		$this->assertSame('"abc123"', $version->etag);
		$this->assertSame('0f1e2d3c', $version->commit);
		$this->assertSame('2026-12-29T10:00:00+00:00', $version->fetchedAt);
	}

	public function testToArrayCarriesEverySetFieldInItsFixedOrder(): void {
		$version = new UpstreamVersion([
			'fetchedAt' => '2026-12-29T10:00:00+00:00',
			'commit'    => '0f1e2d3c',
			'etag'      => '"abc123"',
			'url'       => 'https://example.org/schema.json',
			'version'   => '2026-12-01',
		]);

		$this->assertSame(
			[
				'version'   => '2026-12-01',
				'url'       => 'https://example.org/schema.json',
				'etag'      => '"abc123"',
				'commit'    => '0f1e2d3c',
				'fetchedAt' => '2026-12-29T10:00:00+00:00',
			],
			$version->toArray()
		);
	}

	public function testToArrayLeavesOutAnEmptyUrlAndTheFieldsThatAreNotKnown(): void {
		$version = new UpstreamVersion(['version' => 'v3', 'etag' => 'W/"x"']);

		$this->assertSame(['version' => 'v3', 'etag' => 'W/"x"'], $version->toArray());
	}

	public function testToArrayLeavesOutAnEmptyStringForAnyField(): void {
		$version = new UpstreamVersion([
			'version'   => 'v4',
			'url'       => '',
			'etag'      => '',
			'commit'    => '',
			'fetchedAt' => '',
		]);

		$this->assertSame(['version' => 'v4'], $version->toArray());
	}

	public function testANullFieldInTheRecordOverridesNothingAndStaysNull(): void {
		$version = new UpstreamVersion(['version' => 'v5', 'commit' => null, 'url' => 'https://example.org/v5']);

		$this->assertNull($version->commit);
		$this->assertSame(['version' => 'v5', 'url' => 'https://example.org/v5'], $version->toArray());
	}
}//end class
