<?php

declare(strict_types=1);

/**
 * The text that stands in for redacted content: written with its legal grounds, and read back the same way.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\PlaceholderText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlaceholderText::class)]
final class PlaceholderTextTest extends TestCase {

	public function testAPlaceholderNamesItsLabelNumberAndGrounds(): void {
		$this->assertSame('[Person: 3]', PlaceholderText::placeholder(label: 'Person', number: '3', grounds: []));
		$this->assertSame('[Person: 3; 5.1.2e, 5.2]', PlaceholderText::placeholder(label: 'Person', number: '3', grounds: ['5.1.2e', '5.2']));
	}

	public function testAMaskedValueGetsItsGroundsAfterIt(): void {
		$this->assertSame('j***@example.org', PlaceholderText::masked(masked: 'j***@example.org', grounds: []));
		$this->assertSame('j***@example.org [5.1.2e]', PlaceholderText::masked(masked: 'j***@example.org', grounds: ['5.1.2e']));
	}

	public function testAWrittenPlaceholderIsReadBackAsWritten(): void {
		$written = PlaceholderText::placeholder(label: 'Address', number: '12', grounds: ['5.1.2e', '5.2']);

		$this->assertSame(['type' => 'Address', 'id' => '12', 'grounds' => ['5.1.2e', '5.2']], PlaceholderText::parse(placeholder: $written));
		$this->assertSame(['type' => 'Address', 'id' => '12', 'grounds' => []], PlaceholderText::parse(placeholder: '[Address: 12]'));
		$this->assertSame(['type' => 'Address', 'id' => '12', 'grounds' => []], PlaceholderText::parse(placeholder: '[ Address :  12 ; ]'));
	}

	public function testTextThatIsNotAPlaceholderIsNull(): void {
		$this->assertNull(PlaceholderText::parse(placeholder: 'Address: 12'));
		$this->assertNull(PlaceholderText::parse(placeholder: '[Address 12]'));
		$this->assertNull(PlaceholderText::parse(placeholder: 'see [Address: 12]'));
		$this->assertNull(PlaceholderText::parse(placeholder: ''));
	}

	public function testGroundsAreReadFromAListOrItsJson(): void {
		$this->assertSame(['5.1.2e', '5.2'], PlaceholderText::groundsOf(bases: ['5.1.2e', '5.2']));
		$this->assertSame(['5.1.2e', '5.2'], PlaceholderText::groundsOf(bases: '["5.1.2e","5.2"]'));
	}

	public function testGroundsCannotBreakThePlaceholderTheyGoInto(): void {
		$grounds = PlaceholderText::groundsOf(bases: ['5.1]; injected', "a,b\nc", ' [x] ']);

		$this->assertSame(['5.1   injected', 'a b c', 'x'], $grounds);
		$placeholder = PlaceholderText::placeholder(label: 'Person', number: '1', grounds: $grounds);
		$this->assertSame($grounds, PlaceholderText::parse(placeholder: $placeholder)['grounds']);
	}

	public function testEmptyDuplicateAndNonTextGroundsAreDropped(): void {
		$this->assertSame(['5.2'], PlaceholderText::groundsOf(bases: ['5.2', ' 5.2 ', '', '[]', 7, null, ['5.3']]));
	}

	public function testBasesThatAreNotAListGiveNoGrounds(): void {
		$this->assertSame([], PlaceholderText::groundsOf(bases: null));
		$this->assertSame([], PlaceholderText::groundsOf(bases: 'not json'));
		$this->assertSame([], PlaceholderText::groundsOf(bases: '"5.2"'));
		$this->assertSame([], PlaceholderText::groundsOf(bases: 52));
	}
}
