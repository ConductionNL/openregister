<?php

/**
 * Unit tests for RecordPdfDownload: the record read with the user's rights, as a PDF download.
 *
 * Pins that the record is looked up in the target's register and schema, that a
 * missing record gives null without rendering anything, and how the download's
 * file name is made from the record's name or, without one, its id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-single-record-exports-as-a-pdf
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\RecordPdfDownload;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ExportService;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(RecordPdfDownload::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
final class RecordPdfDownloadTest extends TestCase {

	/**
	 * The target the controller hands over: register 7, schema 9 and a user.
	 *
	 * @return array{register: Register, schema: Schema, user: IUser}
	 */
	private function target(): array {
		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(9);

		return ['register' => $register, 'schema' => $schema, 'user' => $this->createMock(IUser::class)];
	}

	private function record(?string $name): ObjectEntity {
		$object = new ObjectEntity();
		if ($name !== null) {
			$object->setName($name);
		}

		return $object;
	}

	public function testTheRecordIsReadInTheTargetsRegisterAndSchemaAndRenderedForTheUser(): void {
		$target = $this->target();
		$object = $this->record('Zaak 1');

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())
			->method('find')
			->with(
				'abc-1',
				$this->callback(
					static fn ($options): bool => $options instanceof ObjectFindOptions
						&& $options->register === 7
						&& $options->schema === 9
				)
			)
			->willReturn($object);

		$export = $this->createMock(ExportService::class);
		$export->expects($this->once())
			->method('recordToPdf')
			->with($object, $target['schema'], $target['user'])
			->willReturn('%PDF-1.7 body');

		$response = (new RecordPdfDownload(objectService: $objects, exportService: $export))
			->forTarget(target: $target, id: 'abc-1');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$this->assertSame('%PDF-1.7 body', $response->render());
		$this->assertSame('application/pdf', $response->getHeaders()['Content-Type']);
		$this->assertSame('attachment; filename=Zaak-1.pdf', $response->getHeaders()['Content-Disposition']);
	}

	public function testAMissingRecordGivesNullAndRendersNothing(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);
		$export = $this->createMock(ExportService::class);
		$export->expects($this->never())->method('recordToPdf');

		$response = (new RecordPdfDownload(objectService: $objects, exportService: $export))
			->forTarget(target: $this->target(), id: 'gone');

		$this->assertNull($response);
	}

	public function testALookupFailureIsNotSwallowed(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('database down'));
		$export = $this->createMock(ExportService::class);
		$export->expects($this->never())->method('recordToPdf');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('database down');

		(new RecordPdfDownload(objectService: $objects, exportService: $export))
			->forTarget(target: $this->target(), id: 'x');
	}

	/**
	 * Record names and ids with the file name each must give.
	 *
	 * @return array<string, array{0: string|null, 1: string, 2: string}>
	 */
	public static function fileNames(): array {
		return [
			'a plain name is kept'                         => ['Report_2026.v2', 'id-1', 'Report_2026.v2.pdf'],
			'unsafe runs become one hyphen'                => ['Zaak  42 / Den Haag', 'id-1', 'Zaak-42-Den-Haag.pdf'],
			'leading and trailing hyphens and dots go'     => ['..-Besluit-..', 'id-1', 'Besluit.pdf'],
			'accented letters are replaced'                => ['Ærøskøbing café', 'id-1', 'r-sk-bing-caf.pdf'],
			'no name falls back to the id'                 => [null, 'zaak 42/a', 'zaak-42-a.pdf'],
			'a name of only unsafe characters uses the id' => ['///***', 'abc-123', 'abc-123.pdf'],
		];
	}

	#[DataProvider('fileNames')]
	public function testTheFileNameIsTheNameMadeSafeElseTheId(?string $name, string $id, string $expected): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->record($name));
		$export = $this->createMock(ExportService::class);
		$export->method('recordToPdf')->willReturn('%PDF');

		$response = (new RecordPdfDownload(objectService: $objects, exportService: $export))
			->forTarget(target: $this->target(), id: $id);

		$this->assertNotNull($response);
		$this->assertSame('attachment; filename=' . $expected, $response->getHeaders()['Content-Disposition']);
	}

	public function testALongNameIsCutTo120CharactersBeforeTheExtension(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($this->record(str_repeat('a', 200)));
		$export = $this->createMock(ExportService::class);
		$export->method('recordToPdf')->willReturn('%PDF');

		$response = (new RecordPdfDownload(objectService: $objects, exportService: $export))
			->forTarget(target: $this->target(), id: 'id');

		$this->assertNotNull($response);
		$this->assertSame(
			'attachment; filename=' . str_repeat('a', 120) . '.pdf',
			$response->getHeaders()['Content-Disposition']
		);
	}
}//end class
