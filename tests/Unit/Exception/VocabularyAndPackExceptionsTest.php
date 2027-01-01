<?php

/**
 * Five exceptions that turn one refusal into a list of errors: three
 * property-vocabulary refusals and two migration-pack refusals
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\BuiltinPackSlugLockedException;
use OCA\OpenRegister\Exception\InvalidPackDefinitionException;
use OCA\OpenRegister\Exception\PackSlugExistsException;
use OCA\OpenRegister\Service\Schemas\CodedChoiceException;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierException;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyException;
use OCA\OpenRegister\Service\Schemas\ReferenceFilterException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each exception's message and error list, tested on the exception itself
 * rather than through the validators that throw it.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class VocabularyAndPackExceptionsTest extends TestCase {

	/**
	 * The three vocabulary refusals with the code and key they default to.
	 *
	 * @return array<string, array{0: class-string<PropertyVocabularyException>, 1: string, 2: string}>
	 */
	public static function vocabularyRefusals(): array {
		return [
			'generated identifier' => [GeneratedIdentifierException::class, 'generated-identifier-invalid', 'x-openregister-generated'],
			'reference filter'     => [ReferenceFilterException::class, 'reference-filter-invalid', 'x-openregister-reference-filter'],
			'coded choice'         => [CodedChoiceException::class, 'coded-choice-invalid', 'conceptScheme'],
		];
	}//end vocabularyRefusals()

	/**
	 * A vocabulary refusal carries one error naming its code, key, path and
	 * message, in that order, and keeps the message as its own.
	 *
	 * @param class-string<PropertyVocabularyException> $class The refusal class.
	 * @param string                                    $code  The code it defaults to.
	 * @param string                                    $key   The annotation key it defaults to.
	 *
	 * @return void
	 */
	#[DataProvider('vocabularyRefusals')]
	public function testAVocabularyRefusalCarriesOneErrorWithItsDefaults(string $class, string $code, string $key): void {
		$refusal = new $class('The value is not allowed.', 'properties.status');

		$this->assertInstanceOf(PropertyVocabularyException::class, $refusal);
		$this->assertSame('The value is not allowed.', $refusal->getMessage());
		$this->assertSame(
			[['code' => $code, 'key' => $key, 'path' => 'properties.status', 'message' => 'The value is not allowed.']],
			$refusal->getErrors()
		);
	}//end testAVocabularyRefusalCarriesOneErrorWithItsDefaults()

	/**
	 * Without a path, the error names an empty path rather than leaving the
	 * key out.
	 *
	 * @param class-string<PropertyVocabularyException> $class The refusal class.
	 *
	 * @return void
	 */
	#[DataProvider('vocabularyRefusals')]
	public function testAVocabularyRefusalWithoutAPathNamesAnEmptyOne(string $class, string $code, string $key): void {
		$refusal = new $class('Broken.');

		$this->assertSame('', $refusal->getErrors()[0]['path']);
	}//end testAVocabularyRefusalWithoutAPathNamesAnEmptyOne()

	/**
	 * The reference-filter and coded-choice refusals take a caller's own code
	 * and key in place of their defaults.
	 *
	 * @return void
	 */
	public function testTheCodeAndKeyCanBeNamedByTheCaller(): void {
		$filter = new ReferenceFilterException('Unknown field.', 'properties.zaak', 'reference-filter-field', 'x-filter');
		$choice = new CodedChoiceException('Unknown scheme.', 'properties.soort', 'coded-choice-scheme', 'scheme');

		$this->assertSame(
			[['code' => 'reference-filter-field', 'key' => 'x-filter', 'path' => 'properties.zaak', 'message' => 'Unknown field.']],
			$filter->getErrors()
		);
		$this->assertSame(
			[['code' => 'coded-choice-scheme', 'key' => 'scheme', 'path' => 'properties.soort', 'message' => 'Unknown scheme.']],
			$choice->getErrors()
		);
	}//end testTheCodeAndKeyCanBeNamedByTheCaller()

	/**
	 * A taken pack slug is an invalid pack definition whose one error names
	 * the slug in quotes.
	 *
	 * @return void
	 */
	public function testATakenPackSlugNamesTheSlug(): void {
		$refusal = new PackSlugExistsException('gemeente-basis');

		$this->assertInstanceOf(InvalidPackDefinitionException::class, $refusal);
		$this->assertSame(['A migration pack with id "gemeente-basis" already exists'], $refusal->getErrors());
		$this->assertSame(
			'Invalid migration pack definition: A migration pack with id "gemeente-basis" already exists',
			$refusal->getMessage()
		);
	}//end testATakenPackSlugNamesTheSlug()

	/**
	 * A locked built-in slug is an invalid pack definition carrying the
	 * caller's sentence as its only error.
	 *
	 * @return void
	 */
	public function testALockedBuiltinSlugCarriesTheCallersSentence(): void {
		$refusal = new BuiltinPackSlugLockedException('The built-in pack "core" cannot be changed.');

		$this->assertInstanceOf(InvalidPackDefinitionException::class, $refusal);
		$this->assertSame(['The built-in pack "core" cannot be changed.'], $refusal->getErrors());
		$this->assertSame(
			'Invalid migration pack definition: The built-in pack "core" cannot be changed.',
			$refusal->getMessage()
		);
	}//end testALockedBuiltinSlugCarriesTheCallersSentence()
}//end class
