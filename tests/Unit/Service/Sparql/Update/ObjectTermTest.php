<?php

/**
 * Unit tests for ObjectTerm.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\Update\ObjectTerm;
use PHPUnit\Framework\TestCase;

/**
 * ObjectTerm reads the parser's term and builds the datatype refusal.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
class ObjectTermTest extends TestCase {

	/**
	 * The term's kind, value and language are read from the parser's array.
	 *
	 * @return void
	 */
	public function testReadsTheParsersTerm(): void {
		$term = new ObjectTerm(term: ['type' => 'literal', 'value' => 'Huis', 'lang' => 'nl', 'datatype' => null], subject: 'https://s.example/');
		$this->assertSame(expected: 'literal', actual: $term->type);
		$this->assertSame(expected: 'Huis', actual: $term->value);
		$this->assertSame(expected: 'nl', actual: $term->lang);
		$this->assertSame(expected: 'https://s.example/', actual: $term->subject);
	}//end testReadsTheParsersTerm()

	/**
	 * A missing key reads as an empty kind or value and no language.
	 *
	 * @return void
	 */
	public function testMissingKeysReadAsEmpty(): void {
		$term = new ObjectTerm(term: [], subject: 's');
		$this->assertSame(expected: '', actual: $term->type);
		$this->assertSame(expected: '', actual: $term->value);
		$this->assertNull(actual: $term->lang);
	}//end testMissingKeysReadAsEmpty()

	/**
	 * The refusal names the subject and quotes the value.
	 *
	 * @return void
	 */
	public function testMismatchNamesTheSubjectAndValue(): void {
		$refusal = (new ObjectTerm(term: ['type' => 'literal', 'value' => 'ja'], subject: 'https://s.example/'))->mismatch();
		$this->assertSame(expected: 'datatype_mismatch', actual: $refusal->refusal);
		$this->assertSame(expected: 'https://s.example/', actual: $refusal->iri);
		$this->assertStringContainsString(needle: '"ja"', haystack: $refusal->getMessage());
	}//end testMismatchNamesTheSubjectAndValue()
}//end class
