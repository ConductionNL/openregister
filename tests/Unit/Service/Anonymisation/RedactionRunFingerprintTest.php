<?php

/**
 * Unit test for RedactionRunFingerprint.
 *
 * The fingerprint of a redaction run depends on what was found (entity type,
 * value and position), not on the order or repetition of the detections, nor
 * on the case and surrounding whitespace of a value.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\RedactionRunFingerprint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RedactionRunFingerprint::class)]
final class RedactionRunFingerprintTest extends TestCase {
	private const NAME = ['entity_type' => 'person', 'entity_value' => 'Jan Jansen', 'position_start' => 4];
	private const MAIL = ['entity_type' => 'EMAIL', 'entity_value' => 'jan@example.org', 'position_start' => 30];

	public function testTheFingerprintIsTheHashOfTheSortedLines(): void {
		$line = 'PERSON|' . hash('sha256', 'jan jansen') . '|4';

		$this->assertSame(hash('sha256', $line), RedactionRunFingerprint::of([self::NAME]));
	}//end testTheFingerprintIsTheHashOfTheSortedLines()

	public function testNoDetectionsHashTheEmptyString(): void {
		$this->assertSame(hash('sha256', ''), RedactionRunFingerprint::of([]));
	}//end testNoDetectionsHashTheEmptyString()

	public function testOrderAndRepetitionDoNotChangeIt(): void {
		$this->assertSame(
			RedactionRunFingerprint::of([self::NAME, self::MAIL]),
			RedactionRunFingerprint::of([self::MAIL, self::NAME, self::MAIL])
		);
	}//end testOrderAndRepetitionDoNotChangeIt()

	public function testValueCaseAndOuterWhitespaceDoNotChangeIt(): void {
		$shouted = ['entity_type' => 'Person', 'entity_value' => "  JAN JANSEN\n", 'position_start' => '4'];

		$this->assertSame(RedactionRunFingerprint::of([self::NAME]), RedactionRunFingerprint::of([$shouted]));
	}//end testValueCaseAndOuterWhitespaceDoNotChangeIt()

	public function testAnotherValueTypeOrPositionChangesIt(): void {
		$base = RedactionRunFingerprint::of([self::NAME]);

		$this->assertNotSame($base, RedactionRunFingerprint::of([array_merge(self::NAME, ['entity_value' => 'Piet'])]));
		$this->assertNotSame($base, RedactionRunFingerprint::of([array_merge(self::NAME, ['entity_type' => 'LOCATION'])]));
		$this->assertNotSame($base, RedactionRunFingerprint::of([array_merge(self::NAME, ['position_start' => 5])]));
	}//end testAnotherValueTypeOrPositionChangesIt()

	public function testMissingFieldsReadAsEmptyAndZero(): void {
		$line = '|' . hash('sha256', '') . '|0';

		$this->assertSame(hash('sha256', $line), RedactionRunFingerprint::of([[]]));
	}//end testMissingFieldsReadAsEmptyAndZero()

	public function testTheValueItselfIsNotInTheLine(): void {
		$withValue    = RedactionRunFingerprint::of([self::MAIL]);
		$plainLine    = 'EMAIL|jan@example.org|30';
		$this->assertNotSame(hash('sha256', $plainLine), $withValue);
	}//end testTheValueItselfIsNotInTheLine()
}//end class
