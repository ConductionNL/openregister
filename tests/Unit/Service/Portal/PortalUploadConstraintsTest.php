<?php

/**
 * Unit tests for PortalUploadConstraints — the upload checks of a portal task completion.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Portal;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Portal\PortalUploadConstraints;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PortalUploadConstraintsTest extends TestCase {

	private function task(array $upload, string $objectUuid = 'case-7'): Task {
		$task = new Task();
		$task->setObjectUuid($objectUuid);
		$task->setMetadata(['upload' => $upload]);

		return $task;
	}

	private function refusal(Task $task, array $files): ?string {
		try {
			(new PortalUploadConstraints())->assert(task: $task, files: $files);
		} catch (TaskValidationException $e) {
			return $e->getMessage();
		}

		return null;
	}

	public static function admitted(): array {
		$pdf = ['name' => 'scan.pdf', 'type' => 'application/pdf', 'size' => 100];
		return [
			'no constraints, no files' => [[], []],
			'no type list admits any type' => [['maxFiles' => 2], [$pdf, $pdf]],
			'exact media type' => [['acceptedTypes' => ['application/pdf']], [$pdf]],
			'wildcard media type' => [['acceptedTypes' => ['application/*']], [$pdf]],
			'extension with a dot, any case' => [['acceptedTypes' => ['.PDF']], [$pdf]],
			'extension without a dot' => [['acceptedTypes' => ['png', 'pdf']], [$pdf]],
			'size at the limit' => [['maxSizeBytes' => 100], [$pdf]],
			'a non-numeric size limit is no limit' => [['maxSizeBytes' => 'big'], [['name' => 'a.pdf', 'size' => 999999]]],
			'maxFiles 0 is no maximum' => [['maxFiles' => 0], [$pdf, $pdf, $pdf]],
		];
	}

	#[DataProvider('admitted')]
	public function testAdmitsUploadsWithinTheConstraints(array $upload, array $files): void {
		$this->assertNull($this->refusal($this->task($upload), $files));
	}

	public static function refused(): array {
		$pdf = ['name' => 'scan.pdf', 'type' => 'application/pdf', 'size' => 100];
		return [
			'required but none sent' => [['required' => true], [], 'requires at least one file (uploadRequired)'],
			'one file by default' => [[], [$pdf, $pdf], 'At most 1 file(s) are accepted (uploadMaxFiles); 2 were sent.'],
			'a file without a name' => [[], [['name' => ' ', 'size' => 1]], 'Every uploaded file needs a name.'],
			'too large' => [['maxSizeBytes' => 99], [$pdf], "File 'scan.pdf' is 100 bytes, larger than the 99 byte limit"],
			'type not accepted' => [['acceptedTypes' => ['image/*', 'docx']], [$pdf], "has type 'application/pdf', which is not one of image/*, docx"],
			'a blank entry admits nothing' => [['acceptedTypes' => [' ', 'image/png']], [$pdf], 'not one of'],
			'a wildcard does not admit an empty type' => [['acceptedTypes' => ['image/*']], [['name' => 'x', 'type' => '']], "has type ''"],
			'an extension entry needs an extension' => [['acceptedTypes' => ['pdf']], [['name' => 'noext', 'type' => 'application/pdf']], "File 'noext'"],
		];
	}

	#[DataProvider('refused')]
	public function testRefusesNamingTheConstraint(array $upload, array $files, string $message): void {
		$this->assertStringContainsString($message, (string)$this->refusal($this->task($upload), $files));
	}

	public function testAFileNeedsACaseObjectToLandOn(): void {
		$pdf = ['name' => 'scan.pdf', 'type' => 'application/pdf', 'size' => 100];

		$this->assertStringContainsString('anchored to no case object', (string)$this->refusal($this->task([], ' '), [$pdf]));
		$this->assertNull($this->refusal($this->task([], ''), []));
	}
}
