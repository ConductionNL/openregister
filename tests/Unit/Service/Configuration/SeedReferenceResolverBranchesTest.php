<?php

/**
 * Characterisation tests for SeedReferenceResolver: every property and value branch at once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\SeedReferenceResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Seed reference slugs become uuids where the lookup finds them.
 */
#[CoversClass(SeedReferenceResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SeedReferenceResolverBranchesTest extends TestCase {

	private const UUID = '0b6d1c2e-3f4a-4b5c-8d6e-7f8091a2b3c4';

	/**
	 * The lookups made, as "target:slug".
	 *
	 * @var array<int, string>
	 */
	private array $lookups = [];

	/**
	 * The warnings logged.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * Scalar and array references resolve; everything that is not a reference stays.
	 *
	 * @return void
	 */
	public function testReferencesResolveAndTheRestStays(): void {
		$properties = [
			'chair'   => ['type' => 'string', '$ref' => '#/components/schemas/person'],
			'members' => ['type' => 'array', 'items' => ['$ref' => 'person/']],
			'stored'  => ['$ref' => 12],
			'plain'   => ['type' => 'string'],
			'scalar'  => 'not a property',
			'absent'  => ['$ref' => 'person'],
			'listish' => ['type' => 'array', '$ref' => 'person'],
			'noitems' => ['type' => 'array', 'items' => 'person'],
			'emptyref' => ['$ref' => '#/'],
			'zeroref' => ['$ref' => 0],
			'members2' => ['type' => 'array', 'items' => ['$ref' => 'person']],
		];
		$data = [
			'chair'   => 'anna',
			'members' => ['anna', self::UUID, '', 5, 'nobody'],
			'stored'  => 'bob',
			'plain'   => 'anna',
			'scalar'  => 'anna',
			'listish' => 'anna',
			'noitems' => ['anna'],
			'emptyref' => 'anna',
			'zeroref' => 'anna',
			'members2' => 'anna',
		];

		$out = $this->resolver()->resolve($data, $this->schema($properties, 'board'));

		$this->assertSame(
			[
				'chair'   => 'uuid-anna',
				'members' => ['uuid-anna', self::UUID, '', 5, 'nobody'],
				'stored'  => 'uuid-bob',
				'plain'   => 'anna',
				'scalar'  => 'anna',
				'listish' => 'anna',
				'noitems' => ['anna'],
				'emptyref' => 'anna',
				'zeroref' => 'anna',
				'members2' => 'anna',
			],
			$out
		);
		$this->assertSame(['person:anna', 'person:anna', 'person:nobody', '12:bob'], $this->lookups);
		$this->assertCount(1, $this->warnings);
		$this->assertStringContainsString('"nobody" on property "members" of schema "board" did not resolve to a "person"', $this->warnings[0]);
	}//end testReferencesResolveAndTheRestStays()

	/**
	 * A lookup that answers an empty string counts as unresolved.
	 *
	 * @return void
	 */
	public function testAnEmptyLookupAnswerIsUnresolved(): void {
		$out = $this->resolver()->resolve(['chair' => 'empty'], $this->schema(['chair' => ['$ref' => 'person']], 'board'));

		$this->assertSame(['chair' => 'empty'], $out);
		$this->assertCount(1, $this->warnings);
	}//end testAnEmptyLookupAnswerIsUnresolved()

	/**
	 * The resolver under test, with a lookup that knows anna and bob and answers '' for empty.
	 *
	 * @return SeedReferenceResolver The resolver.
	 */
	private function resolver(): SeedReferenceResolver {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function ($message): void {
			$this->warnings[] = (string)$message;
		});

		return new SeedReferenceResolver(
			lookup: function (string $target, string $slug): ?string {
				$this->lookups[] = $target . ':' . $slug;
				return match ($slug) {
					'anna' => 'uuid-anna',
					'bob' => 'uuid-bob',
					'empty' => '',
					default => null,
				};
			},
			logger: $logger
		);
	}//end resolver()

	/**
	 * A schema with these properties, as the importer hands it to the resolver.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 * @param string               $slug       The schema's slug.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $properties, string $slug): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		$schema->setSlug($slug);

		return $schema;
	}//end schema()
}//end class
