<?php

declare(strict_types=1);

/**
 * The uuids a rendered object refers to: its relations and the uuid-shaped values in its properties.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RenderedObjectUuids;
use OCA\OpenRegister\Formats\UuidFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RenderedObjectUuids::class)]
#[UsesClass(UuidFormat::class)]
final class RenderedObjectUuidsTest extends TestCase {

	private const OWN     = '11111111-1111-4111-8111-111111111111';
	private const AUTHOR  = '22222222-2222-4222-8222-222222222222';
	private const TAG_ONE = '33333333-3333-4333-8333-333333333333';
	private const TAG_TWO = '44444444-4444-4444-8444-444444444444';
	private const NESTED  = '55555555-5555-4555-8555-555555555555';
	private const REL_ONE = '66666666-6666-4666-8666-666666666666';
	private const REL_TWO = '77777777-7777-4777-8777-777777777777';

	public function testRelationsComeFirstThenThePropertiesUuidValues(): void {
		$rendered = [
			'@self' => [
				'relations' => ['author' => self::REL_ONE, 'tags' => [self::REL_TWO, 'not-a-uuid']],
			],
			'title'  => 'A title',
			'author' => self::AUTHOR,
			'tags'   => [self::TAG_ONE, self::TAG_TWO],
			'count'  => 3,
		];

		$this->assertSame(
			[self::REL_ONE, self::REL_TWO, self::AUTHOR, self::TAG_ONE, self::TAG_TWO],
			(new RenderedObjectUuids())->inRendered(rendered: $rendered)
		);
	}

	public function testTheObjectsOwnIdentifiersAreNotCounted(): void {
		$rendered = ['id' => self::OWN, '_id' => self::OWN, '@self' => ['id' => self::OWN], 'author' => self::AUTHOR];

		$this->assertSame([self::AUTHOR], (new RenderedObjectUuids())->inRendered(rendered: $rendered));
	}

	public function testNestedObjectsAreReadButTheirOwnIdsAreSkipped(): void {
		$rendered = [
			'lines' => [
				['id' => self::OWN, 'product' => self::NESTED, 'meta' => ['ref' => self::TAG_ONE]],
			],
		];

		$this->assertSame([self::NESTED, self::TAG_ONE], (new RenderedObjectUuids())->inRendered(rendered: $rendered));
	}

	public function testTheObjectUnderSelfIsReadInsteadOfTheTopLevel(): void {
		$rendered = [
			'@self'  => ['object' => ['author' => self::AUTHOR]],
			'ignored' => self::TAG_ONE,
		];

		$this->assertSame([self::AUTHOR], (new RenderedObjectUuids())->inRendered(rendered: $rendered));
	}

	public function testOnlyCanonicalUuidStringsCount(): void {
		$rendered = [
			'upper'    => strtoupper(self::AUTHOR) . 'x',
			'short'    => '1234',
			'number'   => 42,
			'nothing'  => null,
			'relation' => self::AUTHOR,
		];

		$this->assertSame([self::AUTHOR], (new RenderedObjectUuids())->inRendered(rendered: $rendered));
	}

	public function testRelationsThatAreNotAListAreIgnored(): void {
		$rendered = ['@self' => ['relations' => 'oops'], 'author' => self::AUTHOR];

		$this->assertSame([self::AUTHOR], (new RenderedObjectUuids())->inRendered(rendered: $rendered));
	}

	public function testAnEmptyObjectHasNoUuids(): void {
		$this->assertSame([], (new RenderedObjectUuids())->inRendered(rendered: []));
	}
}
