<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Rbac\SpecialRightEntryScope;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * A plain entry reaches every record; a narrowed one only the register and schemas it names.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
#[CoversClass(SpecialRightEntryScope::class)]
final class SpecialRightEntryScopeTest extends TestCase {

	private function scope(?LoggerInterface $logger = null, bool $loads = true): SpecialRightEntryScope {
		$registers = $this->createMock(RegisterMapper::class);
		$schemas   = $this->createMock(SchemaMapper::class);
		if ($loads === false) {
			$registers->method('find')->willThrowException(new DoesNotExistException('gone'));
			$schemas->method('find')->willThrowException(new DoesNotExistException('gone'));
		} else {
			$register = new Register();
			$register->setSlug('dossiq');
			$register->setUuid('register-uuid');
			$registers->method('find')->with('7', false, false)->willReturn($register);
			$schema = new Schema();
			$schema->setSlug('reviewBatch');
			$schema->setUuid('schema-uuid');
			$schemas->method('find')->with('12', [], false, false)->willReturn($schema);
		}

		return new SpecialRightEntryScope($registers, $schemas, ($logger ?? new NullLogger()));
	}//end scope()

	private static function record(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister('7');
		$object->setSchema('12');

		return $object;
	}//end record()

	public static function entries(): array {
		return [
			'plain group'                   => ['reviewers', true],
			'narrowed, nothing named'       => [['group' => 'reviewers'], true],
			'register by slug'              => [['group' => 'g', 'register' => 'dossiq'], true],
			'register by uuid'              => [['group' => 'g', 'register' => 'register-uuid'], true],
			'register by id as int'         => [['group' => 'g', 'register' => 7], true],
			'other register'                => [['group' => 'g', 'register' => 'other'], false],
			'empty register reference'      => [['group' => 'g', 'register' => ''], false],
			'schema in the list'            => [['group' => 'g', 'schemas' => ['x', 'reviewBatch']], true],
			'schema by id string'           => [['group' => 'g', 'schemas' => ['12']], true],
			'schema not in the list'        => [['group' => 'g', 'schemas' => ['x']], false],
			'empty schema list'             => [['group' => 'g', 'schemas' => []], false],
			'schemas not a list'            => [['group' => 'g', 'schemas' => 'reviewBatch'], false],
			'register and schema both'      => [['group' => 'g', 'register' => 'dossiq', 'schemas' => ['schema-uuid']], true],
			'register right, schema wrong'  => [['group' => 'g', 'register' => 'dossiq', 'schemas' => ['x']], false],
		];
	}//end entries()

	#[DataProvider('entries')]
	public function testAnEntryCoversTheRecordsItNames(mixed $entry, bool $covers): void {
		$this->assertSame($covers, $this->scope()->covers($entry, self::record()));
	}//end testAnEntryCoversTheRecordsItNames()

	public function testAnUnloadableRegisterIsLoggedAndMatchesNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('a narrowed entry admits nobody'));

		$this->assertFalse($this->scope(logger: $logger, loads: false)->covers(['group' => 'g', 'register' => '7'], self::record()));
	}//end testAnUnloadableRegisterIsLoggedAndMatchesNothing()

	public function testARecordWithoutARegisterIsNotReachedByANarrowedEntry(): void {
		$record = self::record();
		$record->setRegister(null);

		$this->assertFalse($this->scope()->covers(['group' => 'g', 'register' => 'dossiq'], $record));
		$this->assertTrue($this->scope()->covers('reviewers', $record));
	}//end testARecordWithoutARegisterIsNotReachedByANarrowedEntry()
}//end class
