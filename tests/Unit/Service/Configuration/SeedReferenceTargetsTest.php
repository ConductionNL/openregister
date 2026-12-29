<?php

/**
 * Unit tests for SeedReferenceTargets: which UUID a referenced seed gets, and when it gets none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Configuration\SeedReferenceIndex;
use OCA\OpenRegister\Service\Configuration\SeedReferenceTargets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Locks how SeedReferenceTargets picks a target's UUID and rewrites the `@ref:` tokens.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
#[CoversClass(SeedReferenceTargets::class)]
#[UsesClass(SeedReferenceIndex::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class SeedReferenceTargetsTest extends TestCase
{

	/** @var ObjectOperationsInterface&MockObject The object service double. */
	private ObjectOperationsInterface&MockObject $objectService;

	/** @var SeedReferenceTargets The class under test. */
	private SeedReferenceTargets $targets;

	/** @var array<int, array> The seeds the table callback was asked about, in order. */
	private array $asked = [];

	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectOperationsInterface::class);
		$this->targets = new SeedReferenceTargets(objectService: $this->objectService, logger: $this->createMock(LoggerInterface::class));
	}//end setUp()

	/**
	 * The register and schema every seed is stored under in these tests.
	 *
	 * @return RegisterSchema The table.
	 */
	private static function table(): RegisterSchema {
		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(5);
		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	/**
	 * Resolve a seed list, every seed stored under table() unless $stored says no.
	 *
	 * @param array $objects The seed objects.
	 * @param bool  $stored  Whether the table callback finds a table.
	 *
	 * @return array The resolved seed objects.
	 */
	private function resolve(array $objects, bool $stored = true): array {
		$out = $this->targets->resolve(
			data: ['components' => ['objects' => $objects]],
			tableOf: function (array $seed) use ($stored): ?RegisterSchema {
				$this->asked[] = $seed;
				return $stored === true ? self::table() : null;
			}
		);
		return $out['components']['objects'];
	}//end resolve()

	public function testDataWithoutReferencesIsReturnedUntouchedWithoutAskingForATable(): void {
		$this->objectService->expects($this->never())->method('searchObjects');
		$data = ['components' => ['objects' => [['@self' => ['slug' => 'a'], 'title' => 'plain']]]];

		$this->assertSame($data, $this->targets->resolve(data: $data, tableOf: fn (array $seed) => self::table()));
		$this->assertSame(['other' => 1], $this->targets->resolve(data: ['other' => 1], tableOf: fn (array $seed) => self::table()));
	}//end testDataWithoutReferencesIsReturnedUntouchedWithoutAskingForATable()

	public function testAStoredTargetKeepsItsStoredUuid(): void {
		$this->objectService->method('searchObjects')->willReturn([['@self' => ['id' => 'stored-uuid']]]);

		$out = $this->resolve(
			[
				['@self' => ['slug' => 'shift-1', 'id' => 'declared']],
				['@self' => ['slug' => 'drop-1'], 'shift' => '@ref:shift-1'],
			]
		);

		$this->assertSame('stored-uuid', $out[0]['@self']['id']);
		$this->assertSame('stored-uuid', $out[1]['shift']);
		$this->assertCount(1, $this->asked, 'Only the referenced seed is asked about.');
		$this->assertSame('shift-1', $this->asked[0]['@self']['slug']);
	}//end testAStoredTargetKeepsItsStoredUuid()

	public function testANewTargetKeepsItsDeclaredId(): void {
		$this->objectService->method('searchObjects')->willReturn([]);

		$out = $this->resolve(
			[
				['@self' => ['slug' => 'shift-1', 'id' => 'declared']],
				['@self' => ['slug' => 'drop-1'], 'shift' => '@ref:shift-1'],
			]
		);

		$this->assertSame('declared', $out[0]['@self']['id']);
		$this->assertSame('declared', $out[1]['shift']);
	}//end testANewTargetKeepsItsDeclaredId()

	public function testANewTargetWithoutAnIdGetsAFreshUuid(): void {
		$this->objectService->method('searchObjects')->willThrowException(new \RuntimeException('search down'));

		$out = $this->resolve(
			[
				['@self' => ['slug' => 'shift-1']],
				['@self' => ['slug' => 'drop-1'], 'shift' => '@ref:shift-1'],
			]
		);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $out[0]['@self']['id']);
		$this->assertSame($out[0]['@self']['id'], $out[1]['shift']);
	}//end testANewTargetWithoutAnIdGetsAFreshUuid()

	public function testATargetThatIsNotStoredGetsNoUuidAndTheTokenStays(): void {
		$this->objectService->expects($this->never())->method('searchObjects');

		$out = $this->resolve(
			[
				['@self' => ['slug' => 'shift-1']],
				['@self' => ['slug' => 'drop-1'], 'shift' => '@ref:shift-1'],
			],
			stored: false
		);

		$this->assertArrayNotHasKey('id', $out[0]['@self']);
		$this->assertSame('@ref:shift-1', $out[1]['shift']);
	}//end testATargetThatIsNotStoredGetsNoUuidAndTheTokenStays()

	public function testTheStoredSeedSearchIsScopedToRegisterSchemaAndSlug(): void {
		$this->objectService->expects($this->once())->method('searchObjects')->with(
			['@self' => ['register' => 4, 'schema' => 5, 'slug' => 'home'], '_limit' => 1],
			false,
			false
		)->willReturn([['id' => 'plain-id']]);

		$this->assertSame('plain-id', $this->targets->findExistingSeedUuid(table: self::table(), slug: 'home'));
	}//end testTheStoredSeedSearchIsScopedToRegisterSchemaAndSlug()

	public function testAStoredSeedWithoutAStringIdGivesNull(): void {
		$this->objectService->method('searchObjects')->willReturnOnConsecutiveCalls(
			[],
			'not-a-list',
			[['@self' => ['id' => 12]]],
			[['@self' => ['id' => '']]]
		);

		$this->assertNull(actual: $this->targets->findExistingSeedUuid(table: self::table(), slug: 'a'));
		$this->assertNull(actual: $this->targets->findExistingSeedUuid(table: self::table(), slug: 'b'));
		$this->assertNull(actual: $this->targets->findExistingSeedUuid(table: self::table(), slug: 'c'));
		$this->assertNull(actual: $this->targets->findExistingSeedUuid(table: self::table(), slug: 'd'));
	}//end testAStoredSeedWithoutAStringIdGivesNull()
}//end class
