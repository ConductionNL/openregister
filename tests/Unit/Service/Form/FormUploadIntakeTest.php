<?php

/**
 * The checks an upload passes before it is held, and the refusals a redeemed token can meet.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Service\File\FilePropertyRules;
use OCA\OpenRegister\Service\Form\FormUploadIntake;
use OCA\OpenRegister\Service\Form\FormUploadTarget;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Form\FormUploadIntake::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormUploadTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FilePropertyRules::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FormSubmitRefusedException::class)]
class FormUploadIntakeTest extends TestCase {

	private FormUploadIntake $intake;

	private string $path = '';

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => $parameters === [] ? $text : vsprintf($text, $parameters)
		);

		$this->intake = new FormUploadIntake(rules: new FilePropertyRules(), l10n: $l10n);
		$this->path = (string)tempnam(sys_get_temp_dir(), 'or-form-intake');
		file_put_contents($this->path, '%PDF-1.7');
	}//end setUp()

	protected function tearDown(): void {
		if (is_file($this->path) === true) {
			unlink($this->path);
		}
	}//end tearDown()

	/**
	 * The code of the refusal a call throws.
	 *
	 * @param callable $call The call.
	 */
	private function refusalCode(callable $call): string {
		try {
			$call();
		} catch (FormSubmitRefusedException $refusal) {
			$this->assertSame(422, $refusal->getStatus());

			return $refusal->getFindings()[0]['code'];
		}

		$this->fail('No refusal.');
	}//end refusalCode()

	public function testAnAcceptedUploadReturnsItsPathAndRecord(): void {
		$accepted = $this->intake->accept(
			target: new FormUploadTarget(formId: 'f', property: 'bijlage', rule: ['type' => 'file']),
			file: ['name' => '../bewijs.pdf', 'type' => 'application/pdf', 'tmp_name' => $this->path, 'error' => UPLOAD_ERR_OK, 'size' => 8]
		);

		$this->assertSame($this->path, $accepted['path']);
		$this->assertSame(['formId' => 'f', 'property' => 'bijlage', 'name' => 'bewijs.pdf', 'type' => 'application/pdf', 'size' => 8], $accepted['meta']);
	}//end testAnAcceptedUploadReturnsItsPathAndRecord()

	public function testEachCheckRefusesWithItsOwnCode(): void {
		$file = ['name' => 'x.pdf', 'type' => 'application/pdf', 'tmp_name' => $this->path, 'error' => UPLOAD_ERR_OK, 'size' => 8];
		$accept = fn (array $rule, array $file): array => $this->intake->accept(target: new FormUploadTarget(formId: 'f', property: 'p', rule: $rule), file: $file);

		$this->assertSame('property-holds-no-files', $this->refusalCode(fn () => $accept(['type' => 'string'], $file)));
		$this->assertSame('upload-failed', $this->refusalCode(fn () => $accept(['type' => 'file'], ['error' => UPLOAD_ERR_PARTIAL] + $file)));
		$this->assertSame('file-too-large', $this->refusalCode(fn () => $accept(['type' => 'file', 'maxSize' => 4], $file)));
		$this->assertSame('file-type-not-allowed', $this->refusalCode(fn () => $accept(['type' => 'file', 'allowedTypes' => ['image/png']], $file)));
	}//end testEachCheckRefusesWithItsOwnCode()

	public function testARedeemedTokenMeetsTheTwoTokenRefusals(): void {
		$this->assertSame('upload-token-unknown', $this->intake->unknownToken()->getFindings()[0]['code']);
		$other = $this->intake->tokenForAnotherProperty(property: 'bijlage');
		$this->assertSame('bijlage', $other->getFindings()[0]['property']);
		$this->assertSame(422, $other->getStatus());
	}//end testARedeemedTokenMeetsTheTwoTokenRefusals()
}//end class
