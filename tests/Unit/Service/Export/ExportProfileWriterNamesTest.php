<?php

/**
 * A rendered export names the related objects a list field points at, and falls back to the uuid when names cannot be read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ExportProfileWriter;
use OCA\OpenRegister\Service\Export\ExportValueRenderer;
use OCA\OpenRegister\Service\Export\ProfileProjection;
use OCA\OpenRegister\Service\Object\CacheHandler;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ExportProfileWriterNamesTest extends TestCase {
	private const FIRST = '2f1c1b2e-6a0a-4b8e-9f1a-1d2c3b4a5e6f';

	private const SECOND = '7b3d9a10-2c4e-4f6a-8b1c-0d2e3f4a5b6c';

	private const OWN = '0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

	private function profile(array $fields): ExportProfile {
		$profile = new ExportProfile();
		$profile->setUuid('profile-uuid-2');
		$profile->setName('Betrokkenen');
		$profile->setValueMode(ExportProfile::MODE_RENDERED);
		$profile->setFormat('csv');
		$profile->setFields((string)json_encode($fields));

		return $profile;
	}//end profile()

	private function object(string $uuid, string $name, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setName($name);
		$object->setObject($data);

		return $object;
	}//end object()

	private function projection(array $fields): ProfileProjection {
		return new ProfileProjection(profile: $this->profile($fields), schema: new Schema());
	}//end projection()

	private function rowsOf(array $written): array {
		return array_slice(explode("\n", trim($written['bytes'])), 2);
	}//end rowsOf()

	public function testAListOfRelationsIsResolvedNameByName(): void {
		$cache = $this->createMock(CacheHandler::class);
		$cache->expects($this->once())->method('getMultipleObjectNames')
			->with([self::FIRST, self::SECOND])
			->willReturn([self::FIRST => 'Ayse Demir', self::SECOND => 'Bram Kok']);

		$writer  = new ExportProfileWriter($cache, new ExportValueRenderer());
		$written = $writer->write(
			projection: $this->projection(['betrokkenen']),
			objects: [$this->object('zaak-1', 'Zaak 1', ['betrokkenen' => [self::FIRST, [self::SECOND], 42]])]
		);

		$row = $this->rowsOf($written)[0];
		self::assertStringContainsString('Ayse Demir', $row);
		self::assertStringContainsString('Bram Kok', $row);
		self::assertStringNotContainsString(self::FIRST, $row);
	}//end testAListOfRelationsIsResolvedNameByName()

	public function testARelationToAnotherExportedObjectIsNamedWithoutALookup(): void {
		$cache = $this->createMock(CacheHandler::class);
		$cache->expects($this->never())->method('getMultipleObjectNames');

		$writer  = new ExportProfileWriter($cache, new ExportValueRenderer());
		$written = $writer->write(
			projection: $this->projection(['hoofdzaak']),
			objects: [
				$this->object(self::OWN, 'Hoofdzaak 7', ['hoofdzaak' => null]),
				$this->object('zaak-8', 'Deelzaak 8', ['hoofdzaak' => self::OWN]),
			]
		);

		self::assertStringContainsString('Hoofdzaak 7', $this->rowsOf($written)[1]);
	}//end testARelationToAnotherExportedObjectIsNamedWithoutALookup()

	public function testNamesThatCannotBeReadLeaveTheUuidAndTheExportGoesOn(): void {
		$cache = $this->createMock(CacheHandler::class);
		$cache->method('getMultipleObjectNames')->willThrowException(new RuntimeException('cache down'));

		$writer  = new ExportProfileWriter($cache, new ExportValueRenderer());
		$written = $writer->write(
			projection: $this->projection(['behandelaar']),
			objects: [$this->object('zaak-1', 'Zaak 1', ['behandelaar' => self::FIRST])]
		);

		self::assertSame(1, $written['rowCount']);
		self::assertStringContainsString(self::FIRST, $this->rowsOf($written)[0]);
	}//end testNamesThatCannotBeReadLeaveTheUuidAndTheExportGoesOn()

	public function testSomethingThatIsNotAnObjectIsNotARow(): void {
		$cache = $this->createMock(CacheHandler::class);
		$cache->method('getMultipleObjectNames')->willReturn([]);

		$writer  = new ExportProfileWriter($cache, new ExportValueRenderer());
		$written = $writer->write(
			projection: $this->projection(['zaaknummer']),
			objects: [['zaaknummer' => 'Z-9'], $this->object('zaak-1', 'Zaak 1', ['zaaknummer' => 'Z-1']), null]
		);

		self::assertSame(1, $written['rowCount']);
		self::assertSame(['"Z-1"'], $this->rowsOf($written));
	}//end testSomethingThatIsNotAnObjectIsNotARow()
}//end class
