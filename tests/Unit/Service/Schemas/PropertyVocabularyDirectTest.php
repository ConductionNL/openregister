<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of PropertyVocabulary's lookups: known type names (exact
 * case), the constraints a type takes (its own plus the universal ones, in
 * declaration order), string formats without the empty format, and keys
 * including localised prose keys.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyTables;
use OCA\OpenRegister\Service\Schemas\PropertyVocabulary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Schemas\PropertyVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler::class)]
final class PropertyVocabularyDirectTest extends TestCase {

	private const UNIVERSAL = ['required', 'enum', 'const', 'default', 'oneOf', '$ref'];

	public function testTypesAreKnownByTheirExactName(): void {
		$vocabulary = new PropertyVocabulary();
		$this->assertTrue($vocabulary->hasType('string'));
		$this->assertTrue($vocabulary->hasType('NcFile'));
		$this->assertFalse($vocabulary->hasType('String'));
		$this->assertFalse($vocabulary->hasType('ncfile'));
		$this->assertFalse($vocabulary->hasType(''));
		$this->assertSame(array_keys(PropertyVocabularyTables::types()), $vocabulary->typeNames());
		$this->assertContainsOnly('string', $vocabulary->typeNames());
	}//end testTypesAreKnownByTheirExactName()

	public function testATypeTakesItsOwnAndTheUniversalConstraints(): void {
		$vocabulary = new PropertyVocabulary();
		$this->assertSame(['format', 'pattern', 'minLength', 'maxLength', ...self::UNIVERSAL], $vocabulary->constraintsFor('string'));
		$this->assertSame(self::UNIVERSAL, $vocabulary->constraintsFor('boolean'));
		$this->assertSame(self::UNIVERSAL, $vocabulary->constraintsFor('no-such-type'));
		$ncFile = [...self::UNIVERSAL, 'fileConfiguration', 'allowedMimeTypes', 'uploadMaxFiles', 'uploadMaxSizeMb'];
		$this->assertSame($ncFile, $vocabulary->constraintsFor('NcFile'));
		$this->assertContains('multipleOf', $vocabulary->constraintsFor('integer'));
		$this->assertNotContains('multipleOf', $vocabulary->constraintsFor('string'));
	}//end testATypeTakesItsOwnAndTheUniversalConstraints()

	public function testOnlyStringsHaveFormatsAndNeverTheEmptyOne(): void {
		$vocabulary = new PropertyVocabulary();
		$formats = $vocabulary->formatsFor('string');
		$this->assertNotContains('', $formats);
		$this->assertSame(array_keys($formats), range(0, (count($formats) - 1)));
		$this->assertSame(count(PropertyVocabularyTables::stringFormats()) - 1, count($formats));
		$this->assertContains('bsn', $formats);
		$this->assertSame([], $vocabulary->formatsFor('number'));
		$this->assertSame([], $vocabulary->formatsFor('String'));
	}//end testOnlyStringsHaveFormatsAndNeverTheEmptyOne()

	public function testKeysIncludeLocalisedProseKeys(): void {
		$vocabulary = new PropertyVocabulary();
		$this->assertTrue($vocabulary->hasKey('format'));
		$this->assertTrue($vocabulary->hasKey('title:nl'));
		$this->assertFalse($vocabulary->hasKey('nonsense'));
		$this->assertFalse($vocabulary->hasKey('format:nl'));
	}//end testKeysIncludeLocalisedProseKeys()

	public function testTheTypeRowsCarryConstraintsAndFormats(): void {
		$rows = array_column((new PropertyVocabulary())->types(), null, 'type');
		$this->assertSame((new PropertyVocabulary())->constraintsFor('string'), $rows['string']['constraints']);
		$this->assertSame((new PropertyVocabulary())->formatsFor('string'), $rows['string']['formats']);
		$this->assertSame([], $rows['integer']['formats']);
	}//end testTheTypeRowsCarryConstraintsAndFormats()
}//end class
