<?php

/**
 * Unit tests for how a client-sent slug is read and compared with the stored one.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-client-supplied-slug-must-follow-the-same-uniqueness-and-freeze-rules
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A client slug is stored slugified and cut to the column width, and only a slug that
 * still differs after that normalisation counts as asking for another slug.
 */
#[CoversClass(ObjectSlugClientValue::class)]
#[UsesClass(MetadataHydrationHandler::class)]
class ObjectSlugClientValueTest extends TestCase {

	/**
	 * The value under test, over the real slugify routine.
	 *
	 * @var ObjectSlugClientValue
	 */
	private ObjectSlugClientValue $value;

	/**
	 * Build the value over the slugify routine that produced every stored slug.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->value = new ObjectSlugClientValue(
			hydrator: new MetadataHydrationHandler(
				logger: $this->createMock(LoggerInterface::class),
				cacheHandler: $this->createMock(CacheHandlerInterface::class)
			)
		);
	}//end setUp()

	/**
	 * Values that count as not sent.
	 *
	 * @return array<string, array{0: string|null}>
	 */
	public static function notSent(): array {
		return [
			'nothing sent'               => [null],
			'an empty string'            => [''],
			'only whitespace'            => ["  \t "],
			'only characters it removes' => ['!!! ???'],
			'only hyphens'               => ['---'],
		];
	}//end notSent()

	/**
	 * A value that is missing, blank, or slugifies to nothing is treated as not sent.
	 *
	 * @param string|null $sent The client slug.
	 *
	 * @return void
	 */
	#[DataProvider('notSent')]
	public function testAValueThatSlugifiesToNothingCountsAsNotSent(?string $sent): void {
		$this->assertNull($this->value->normalise(clientSlug: $sent));
	}//end testAValueThatSlugifiesToNothingCountsAsNotSent()

	/**
	 * Client values and the slug they are stored as.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function stored(): array {
		return [
			'already a slug'               => ['my-object', 'my-object'],
			'capitals and spaces'          => ['My Object', 'my-object'],
			'surrounding whitespace'       => ['  my object  ', 'my-object'],
			'underscores become hyphens'   => ['my_object', 'my-object'],
			'punctuation removed'          => ['Café & Co.', 'caf-co'],
			'hyphen runs collapsed'        => ['a -- b', 'a-b'],
			'leading and trailing hyphens' => ['-edge-', 'edge'],
		];
	}//end stored()

	/**
	 * A sent value is stored the way the slugify routine writes it.
	 *
	 * @param string $sent     The client slug.
	 * @param string $expected The stored slug.
	 *
	 * @return void
	 */
	#[DataProvider('stored')]
	public function testASentValueIsStoredSlugified(string $sent, string $expected): void {
		$this->assertSame($expected, $this->value->normalise(clientSlug: $sent));
	}//end testASentValueIsStoredSlugified()

	/**
	 * A slug longer than the column is cut to the column width.
	 *
	 * @return void
	 */
	public function testALongSlugIsCutToTheColumnWidth(): void {
		$slug = $this->value->normalise(clientSlug: str_repeat('a', ObjectSlugClientValue::MAX_LENGTH + 40));

		$this->assertSame(255, ObjectSlugClientValue::MAX_LENGTH);
		$this->assertSame(str_repeat('a', ObjectSlugClientValue::MAX_LENGTH), $slug);
	}//end testALongSlugIsCutToTheColumnWidth()

	/**
	 * Client values that do not ask for a slug other than the stored `my-object`.
	 *
	 * @return array<string, array{0: string|null}>
	 */
	public static function sameAsStored(): array {
		return [
			'nothing sent'                     => [null],
			'an empty string'                  => [''],
			'the stored slug itself'           => ['my-object'],
			'the stored slug in another case'  => ['My-Object'],
			'the title it was made from'       => ['My Object'],
			'a value that slugifies to nothing' => ['???'],
		];
	}//end sameAsStored()

	/**
	 * Re-sending the stored slug, in any case or format, is not a change request.
	 *
	 * @param string|null $sent The client slug.
	 *
	 * @return void
	 */
	#[DataProvider('sameAsStored')]
	public function testResendingTheStoredSlugIsNoChange(?string $sent): void {
		$this->assertFalse($this->value->differsFromStored(clientSlug: $sent, stored: 'my-object'));
	}//end testResendingTheStoredSlugIsNoChange()

	/**
	 * A slug that still differs after normalisation asks for another slug.
	 *
	 * @return void
	 */
	public function testADifferentSlugIsAChangeRequest(): void {
		$this->assertTrue($this->value->differsFromStored(clientSlug: 'Other Object', stored: 'my-object'));
		$this->assertTrue($this->value->differsFromStored(clientSlug: 'my-object-2', stored: 'my-object'));
	}//end testADifferentSlugIsAChangeRequest()

	/**
	 * A stored slug that is not itself normalised still differs from its normalised form.
	 *
	 * @return void
	 */
	public function testAnUnnormalisedStoredSlugDiffersFromItsNormalisedForm(): void {
		$this->assertFalse($this->value->differsFromStored(clientSlug: 'Legacy Slug', stored: 'Legacy Slug'));
		$this->assertTrue($this->value->differsFromStored(clientSlug: 'legacy slug', stored: 'Legacy Slug'));
	}//end testAnUnnormalisedStoredSlugDiffersFromItsNormalisedForm()
}//end class
