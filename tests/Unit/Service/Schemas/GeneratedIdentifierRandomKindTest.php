<?php

/**
 * Unit tests for GeneratedIdentifierDeclaration.
 *
 * Characterisation tests for the random kind of a generated identifier.
 * Characterisation tests for the random kind of a generated identifier.
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-property-declares-a-generated-identifier-from-a-sequence-and-a-format
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use DateTimeImmutable;
use LogicException;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierDeclaration;
use OCA\OpenRegister\Service\Schemas\GeneratedIdentifierException;
use OCA\OpenRegister\Service\Schemas\SequenceDraw;
use PHPUnit\Framework\TestCase;

/**
 * The random kind: what it refuses when declared, and that it renders only with its key.
 */
class GeneratedIdentifierRandomKindTest extends TestCase {

	/**
	 * A property declaring a generated identifier with the given settings.
	 *
	 * @param array $settings The annotation's settings.
	 *
	 * @return array The property.
	 */
	private function property(array $settings): array {
		return [
			'type' => 'string',
			GeneratedIdentifierDeclaration::ANNOTATION => array_merge(['sequence' => 'case', 'format' => 'Z-{seq}'], $settings),
		];
	}

	/**
	 * A kind other than counter or random is refused, naming the path.
	 *
	 * @return void
	 */
	public function testAnUnknownKindIsRefused(): void {
		$this->expectException(GeneratedIdentifierException::class);
		$this->expectExceptionMessage("x-openregister-generated.kind at 'identifier' must be counter or random.");
		GeneratedIdentifierDeclaration::fromProperty(property: $this->property(['kind' => 'uuid']), path: 'identifier');
	}

	/**
	 * A random kind needs a whole-number length.
	 *
	 * @return void
	 */
	public function testARandomKindWithoutAWholeNumberLengthIsRefused(): void {
		$this->expectException(GeneratedIdentifierException::class);
		$this->expectExceptionMessage("x-openregister-generated at 'identifier' is random, so it needs a whole-number length and a text alphabet.");
		GeneratedIdentifierDeclaration::fromProperty(property: $this->property(['kind' => 'random', 'length' => '6']), path: 'identifier');
	}

	/**
	 * A random kind needs a text alphabet.
	 *
	 * @return void
	 */
	public function testARandomKindWithANonTextAlphabetIsRefused(): void {
		$this->expectException(GeneratedIdentifierException::class);
		$this->expectExceptionMessage('needs a whole-number length and a text alphabet');
		GeneratedIdentifierDeclaration::fromProperty(property: $this->property(['kind' => 'random', 'length' => 6, 'alphabet' => ['A']]), path: 'identifier');
	}

	/**
	 * A random declaration whose alphabet and length cannot hold a code is refused with RandomSequenceCode's reason.
	 *
	 * @return void
	 */
	public function testARandomKindThatCannotHoldACodeIsRefused(): void {
		$this->expectException(GeneratedIdentifierException::class);
		$this->expectExceptionMessage("x-openregister-generated at 'identifier': ");
		GeneratedIdentifierDeclaration::fromProperty(property: $this->property(['kind' => 'random', 'length' => 0]), path: 'identifier');
	}

	/**
	 * A valid random declaration renders a code of its length from its alphabet, and the same key gives the same code.
	 *
	 * @return void
	 */
	public function testARandomDeclarationRendersWithItsKey(): void {
		$declaration = GeneratedIdentifierDeclaration::fromProperty(
			property: $this->property(['kind' => 'random', 'length' => 6, 'alphabet' => 'ABCDEFGH']),
			path: 'identifier'
		);
		$this->assertTrue($declaration->isRandom());

		$moment = new DateTimeImmutable('2026-03-04 10:00:00');
		$first  = $declaration->render(draw: new SequenceDraw(value: 7, randomKey: 'k1'), moment: $moment);
		$this->assertMatchesRegularExpression('/^Z-[A-H]{6}$/', $first);
		$this->assertSame($first, $declaration->render(draw: new SequenceDraw(value: 7, randomKey: 'k1'), moment: $moment));
		$this->assertNotSame($first, $declaration->render(draw: new SequenceDraw(value: 8, randomKey: 'k1'), moment: $moment));
	}

	/**
	 * A random declaration refuses to render without its key, and a counter declaration needs none.
	 *
	 * @return void
	 */
	public function testARandomDeclarationNeedsItsKey(): void {
		$counter = GeneratedIdentifierDeclaration::fromProperty(property: $this->property([]), path: 'identifier');
		$this->assertFalse($counter->isRandom());
		$this->assertSame('Z-7', $counter->render(draw: new SequenceDraw(value: 7), moment: new DateTimeImmutable()));

		$random = GeneratedIdentifierDeclaration::fromProperty(
			property: $this->property(['kind' => 'random', 'length' => 6]),
			path: 'identifier'
		);
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('A random sequence is rendered with its key.');
		$random->render(draw: new SequenceDraw(value: 7, randomKey: ''), moment: new DateTimeImmutable());
	}
}
