<?php

/**
 * Unit test for RecordImportInput.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RecordImportControllerServices;
use OCA\OpenRegister\Controller\Support\RecordImportInput;
use OCA\OpenRegister\Controller\Support\RecordImportOutcome;
use OCA\OpenRegister\Controller\Support\RecordImportReading;
use OCA\OpenRegister\Controller\Support\RecordImportTargets;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Import\RecordImport\ColumnMapper;
use OCA\OpenRegister\Service\Import\RecordImport\FailedRowExport;
use OCA\OpenRegister\Service\Import\RecordImport\ImportProgress;
use OCA\OpenRegister\Service\Import\RecordImport\RecordFileReader;
use OCA\OpenRegister\Service\Import\RecordImport\RecordImportService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\ICacheFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * What the record import endpoints read from their request: the file, the column decisions, the identifier and the progress key.
 */
#[CoversClass(RecordImportInput::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RecordImportControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RecordImportOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RecordImportReading::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RecordImportTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\ColumnMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\FailedRowExport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\ImportProgress::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\RecordImport\RecordFileReader::class)]
final class RecordImportInputTest extends TestCase {

	/**
	 * The input of a request with `$params` and `$upload` as its `file`, by user `$uid`.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 * @param mixed                $upload The uploaded `file`.
	 * @param string|null          $uid    The signed-in user.
	 *
	 * @return RecordImportInput
	 */
	private function input(array $params=[], mixed $upload=null, ?string $uid='anna'): RecordImportInput {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default));
		$request->method('getUploadedFile')->with('file')->willReturn($upload);

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$cache = $this->createMock(ICacheFactory::class);
		$cache->method('isAvailable')->willReturn(false);
		$reader   = new RecordFileReader();
		$services = new RecordImportControllerServices(
			new RecordImportTargets($this->createMock(RegisterMapperInterface::class), $this->createMock(SchemaMapperInterface::class)),
			new RecordImportReading($reader, new ColumnMapper()),
			new RecordImportOutcome($this->createMock(RecordImportService::class), new FailedRowExport($reader), new ImportProgress($cache)),
			$session
		);

		return new RecordImportInput($request, $services);
	}//end input()

	public function testAnUploadedRecordFileIsAnsweredWithItsPathAndFormat(): void {
		$upload = ['name' => 'Inwoners.XLSX', 'tmp_name' => '/tmp/php123', 'error' => UPLOAD_ERR_OK];

		$this->assertSame(['path' => '/tmp/php123', 'format' => RecordFileReader::XLSX], $this->input(upload: $upload)->uploadedFile());
	}

	public function testAMissingOrBrokenUploadIsRefused(): void {
		$uploads = [
			null,
			'file',
			['name' => 'a.csv', 'error' => UPLOAD_ERR_PARTIAL, 'tmp_name' => '/tmp/x'],
			['name' => 'a.csv', 'error' => UPLOAD_ERR_OK, 'tmp_name' => ''],
		];
		foreach ($uploads as $upload) {
			$answer = $this->input(upload: $upload)->uploadedFile();

			$this->assertInstanceOf(JSONResponse::class, $answer);
			$this->assertSame(400, $answer->getStatus());
			$this->assertSame(['error' => 'Upload the record file as "file".'], $answer->getData());
		}
	}

	public function testAFileThatIsNotARecordFileIsRefusedNamingIt(): void {
		$answer = $this->input(upload: ['name' => 'notes.pdf', 'tmp_name' => '/tmp/php9', 'error' => UPLOAD_ERR_OK])->uploadedFile();

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(400, $answer->getStatus());
		$this->assertStringContainsString('"notes.pdf" is not a record file', $answer->getData()['error']);
	}

	public function testColumnDecisionsAreReadAsAMapOrAsJson(): void {
		$this->assertSame(['Naam' => 'name', 'Opmerking' => null], $this->input(['decisions' => ['Naam' => 'name', 'Opmerking' => null]])->decisions());
		$this->assertSame(['Naam' => 'name'], $this->input(['decisions' => '{"Naam":"name"}'])->decisions());
		$this->assertSame([], $this->input()->decisions(), 'no decisions is an empty map');
	}

	public function testMalformedDecisionsAreNull(): void {
		$this->assertNull($this->input(['decisions' => 'not json'])->decisions());
		$this->assertNull($this->input(['decisions' => ['Naam' => ['name']]])->decisions());
		$this->assertNull($this->input(['decisions' => ['Leeftijd' => 42]])->decisions());
	}

	public function testTheIdentifierIsTrimmedAndBlankIsNone(): void {
		$this->assertSame('bsn', $this->input(['identifier' => '  bsn '])->identifier());
		$this->assertNull($this->input(['identifier' => '   '])->identifier());
		$this->assertNull($this->input(['identifier' => ['bsn']])->identifier());
		$this->assertNull($this->input()->identifier());
	}

	public function testTheProgressKeyBindsTheTokenToTheSignedInUser(): void {
		$this->assertSame(hash('sha256', 'anna').':import-0001', $this->input(['progress' => 'import-0001'])->progressKey());
		$this->assertNull($this->input(['progress' => 'import-0001'], uid: null)->progressKey(), 'nobody signed in has no progress');
		$this->assertNull($this->input(['progress' => 'bad token!'])->progressKey());
		$this->assertNull($this->input()->progressKey());
	}

	public function testTheUserIdIsTheSignedInUsersOrEmpty(): void {
		$this->assertSame('anna', $this->input()->userId());
		$this->assertSame('', $this->input(uid: null)->userId());
	}
}//end class
