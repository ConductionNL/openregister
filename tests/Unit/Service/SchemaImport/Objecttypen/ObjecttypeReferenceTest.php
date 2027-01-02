<?php

/**
 * Unit tests for ObjecttypeReference: parsing <uuid> and <uuid>@<version>, and writing it back.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Objecttypen;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Objecttypen\ObjecttypeReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * parse() accepts and normalises a reference or refuses it with 422; toString() round-trips.
 */
class ObjecttypeReferenceTest extends TestCase {

	/**
	 * Accepted references: input, expected uuid, expected version, expected string form.
	 *
	 * @return array<string, array{0: string, 1: string, 2: int|null, 3: string}>
	 */
	public static function accepted(): array {
		$uuid = '0b2f6c1e-7a1d-4c3b-9e8f-1a2b3c4d5e6f';
		return [
			'bare uuid'                   => [$uuid, $uuid, null, $uuid],
			'uuid with version'           => [$uuid . '@3', $uuid, 3, $uuid . '@3'],
			'upper case is lower-cased'   => [strtoupper($uuid) . '@12', $uuid, 12, $uuid . '@12'],
			'surrounding space is trimmed' => ['  ' . $uuid . "\n", $uuid, null, $uuid],
			'version zero is kept'        => [$uuid . '@0', $uuid, 0, $uuid . '@0'],
		];
	}//end accepted()

	/**
	 * A valid reference parses into its uuid and version and writes back in canonical form.
	 *
	 * @param string   $input   The reference.
	 * @param string   $uuid    The expected uuid.
	 * @param int|null $version The expected version.
	 * @param string   $string  The expected canonical string.
	 *
	 * @return void
	 */
	#[DataProvider('accepted')]
	public function testParsesValidReference(string $input, string $uuid, ?int $version, string $string): void {
		$reference = ObjecttypeReference::parse(reference: $input);

		$this->assertSame(expected: $uuid, actual: $reference->uuid);
		$this->assertSame(expected: $version, actual: $reference->version);
		$this->assertSame(expected: $string, actual: $reference->toString());
	}//end testParsesValidReference()

	/**
	 * Refused references.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function refused(): array {
		return [
			'empty'               => [''],
			'not a uuid'          => ['zaaktype-1'],
			'empty version'       => ['0b2f6c1e-7a1d-4c3b-9e8f-1a2b3c4d5e6f@'],
			'non-numeric version' => ['0b2f6c1e-7a1d-4c3b-9e8f-1a2b3c4d5e6f@v2'],
			'trailing text'       => ['0b2f6c1e-7a1d-4c3b-9e8f-1a2b3c4d5e6f-extra'],
		];
	}//end refused()

	/**
	 * Anything else is refused as unprocessable, naming the reference.
	 *
	 * @param string $input The reference.
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testRefusesInvalidReference(string $input): void {
		try {
			ObjecttypeReference::parse(reference: $input);
			$this->fail(message: 'Expected a SchemaImportException.');
		} catch (SchemaImportException $exception) {
			$this->assertSame(expected: 422, actual: $exception->getHttpStatus());
			$this->assertStringContainsString(needle: 'Not an objecttype reference: ' . $input, haystack: $exception->getMessage());
		}
	}//end testRefusesInvalidReference()

}//end class
