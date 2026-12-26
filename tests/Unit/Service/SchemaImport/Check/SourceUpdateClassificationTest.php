<?php

/**
 * Unit tests for SourceUpdateClassification: a proposed schema is safe or breaking against the current one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Service\SchemaImport\Check\SourceUpdateClassification;
use PHPUnit\Framework\TestCase;

/**
 * The safe and the breaking outcome, and which changes the breaking list carries.
 */
class SourceUpdateClassificationTest extends TestCase {

	/**
	 * The current definition every case starts from.
	 *
	 * @var array<string, mixed>
	 */
	private const CURRENT = [
		'properties' => [
			'name'  => ['type' => 'string'],
			'email' => ['type' => 'string'],
		],
		'required'   => ['name'],
	];

	/**
	 * An unchanged definition is safe with no breaking changes.
	 *
	 * @return void
	 */
	public function testUnchangedIsSafe(): void {
		$result = (new SourceUpdateClassification())->classify(current: self::CURRENT, proposed: self::CURRENT);

		$this->assertSame(expected: ['classification' => 'safe', 'breaking' => []], actual: $result);
	}//end testUnchangedIsSafe()

	/**
	 * Adding an optional property is safe, and the breaking list stays empty.
	 *
	 * @return void
	 */
	public function testAddedOptionalPropertyIsSafe(): void {
		$proposed = self::CURRENT;
		$proposed['properties']['phone'] = ['type' => 'string'];

		$result = (new SourceUpdateClassification())->classify(current: self::CURRENT, proposed: $proposed);

		$this->assertSame(expected: 'safe', actual: $result['classification']);
		$this->assertSame(expected: [], actual: $result['breaking']);
	}//end testAddedOptionalPropertyIsSafe()

	/**
	 * Removing a property is breaking, and the removal is listed.
	 *
	 * @return void
	 */
	public function testRemovedPropertyIsBreaking(): void {
		$proposed = self::CURRENT;
		unset($proposed['properties']['email']);

		$result = (new SourceUpdateClassification())->classify(current: self::CURRENT, proposed: $proposed);

		$this->assertSame(expected: 'breaking', actual: $result['classification']);
		$this->assertCount(expectedCount: 1, haystack: $result['breaking']);
		$this->assertSame(expected: 'email', actual: $result['breaking'][0]['property']);
		$this->assertSame(expected: 'removed', actual: $result['breaking'][0]['kind']);
	}//end testRemovedPropertyIsBreaking()

	/**
	 * A breaking change and a safe change together list only the breaking one, re-indexed from zero.
	 *
	 * @return void
	 */
	public function testOnlyBreakingChangesAreListed(): void {
		$proposed = self::CURRENT;
		$proposed['properties']['phone'] = ['type' => 'string'];
		$proposed['required'][]          = 'email';

		$result = (new SourceUpdateClassification())->classify(current: self::CURRENT, proposed: $proposed);

		$this->assertSame(expected: 'breaking', actual: $result['classification']);
		$this->assertSame(expected: [0], actual: array_keys($result['breaking']));
		$this->assertSame(expected: 'email', actual: $result['breaking'][0]['property']);
		$this->assertSame(expected: 'required_added', actual: $result['breaking'][0]['kind']);
	}//end testOnlyBreakingChangesAreListed()

}//end class
