<?php

/**
 * ProcessingAnnotationValidator unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Service\Schemas\ProcessingAnnotationValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The faults of a processing annotation block.
 *
 */
#[CoversClass(\OCA\OpenRegister\Service\Schemas\ProcessingAnnotationValidator::class)]
final class ProcessingAnnotationValidatorTest extends TestCase {

	/**
	 * The copied vocabulary stays equal to the record's.
	 *
	 * @return void
	 */
	public function testTheLegalBasesAreTheRecordsVocabulary(): void {
		$this->assertSame(expected: Verwerkingsactiviteit::LEGAL_BASIS_VOCABULARY, actual: ProcessingAnnotationValidator::LEGAL_BASES);
	}//end testTheLegalBasesAreTheRecordsVocabulary()

	/**
	 * An unknown legal basis is named by its path, a hyphenated one reads as its underscore form.
	 *
	 * @return void
	 */
	public function testALegalBasisIsCheckedPerEntryAndOnTheBlock(): void {
		$faults = (new ProcessingAnnotationValidator())->faults(
			[
				'rechtsgrond' => 'marketing',
				'activities'  => [['rechtsgrond' => 'public-task'], ['legalBasis' => 'nope'], 'not an entry'],
			]
		);

		$this->assertCount(expectedCount: 2, haystack: $faults);
		$this->assertStringStartsWith(prefix: 'annotation.rechtsgrond', string: $faults[0]);
		$this->assertStringStartsWith(prefix: 'activities[1].legalBasis', string: $faults[1]);
	}//end testALegalBasisIsCheckedPerEntryAndOnTheBlock()

	/**
	 * An empty legal basis counts as not declared, so it is no fault; a non-string one is.
	 *
	 * @return void
	 */
	public function testAnEmptyLegalBasisIsNotDeclared(): void {
		$validator = new ProcessingAnnotationValidator();

		$this->assertSame([], $validator->faults(['rechtsgrond' => '', 'activities' => [['legalBasis' => null]]]));
		$this->assertCount(1, $validator->faults(['legalBasis' => 7]));
	}//end testAnEmptyLegalBasisIsNotDeclared()

	/**
	 * Only a real boolean is a logReads.
	 *
	 * @return void
	 */
	public function testLogReadsMustBeABoolean(): void {
		$this->assertSame(expected: [], actual: (new ProcessingAnnotationValidator())->faults(['logReads' => false]));
		$this->assertSame(expected: ['logReads must be true or false.'], actual: (new ProcessingAnnotationValidator())->faults(['logReads' => 'yes']));
		$this->assertSame(expected: [], actual: (new ProcessingAnnotationValidator())->faults([]));
	}//end testLogReadsMustBeABoolean()
}//end class
