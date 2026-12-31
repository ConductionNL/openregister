<?php

/**
 * Unit tests for CredentialUpdateRequest: what an update may change, repoint, exceed and rotate.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialUpdateRequest;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The request-reading half of a credential update.
 */
final class CredentialUpdateRequestTest extends TestCase {

	/**
	 * A reader over the given request parameters.
	 *
	 * @param array<string, mixed> $params The request parameters by name.
	 *
	 * @return CredentialUpdateRequest
	 */
	private function reading(array $params): CredentialUpdateRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		return new CredentialUpdateRequest(request: $request);
	}//end reading()

	/**
	 * A sent name replaces the stored one, trimmed; allowedApps keeps only non-empty strings.
	 *
	 * @return void
	 */
	public function testApplyToWritesTheTrimmedNameAndTheCleanedAppList(): void {
		$result = $this->reading(['name' => '  Acme  ', 'allowedApps' => ['crm', '', 7, 'dossiq', null]])
			->applyTo(data: ['name' => 'Old', 'kind' => 'api-key']);

		$this->assertSame('Acme', $result['name']);
		$this->assertSame(['crm', 'dossiq'], $result['allowedApps']);
		$this->assertSame('api-key', $result['kind']);
	}//end testApplyToWritesTheTrimmedNameAndTheCleanedAppList()

	/**
	 * A blank or non-string name, and an absent allowedApps, leave the document alone.
	 *
	 * @return void
	 */
	public function testApplyToLeavesTheDocumentWhenNothingUsableIsSent(): void {
		$data = ['name' => 'Old', 'allowedApps' => ['crm']];

		$this->assertSame($data, $this->reading(['name' => '   '])->applyTo(data: $data));
		$this->assertSame($data, $this->reading(['name' => ['x']])->applyTo(data: $data));
	}//end testApplyToLeavesTheDocumentWhenNothingUsableIsSent()

	/**
	 * An allowedApps that is not a list clears the stored list rather than keeping it.
	 *
	 * @return void
	 */
	public function testApplyToClearsTheListWhenAllowedAppsIsNotAnArray(): void {
		$result = $this->reading(['allowedApps' => 'crm'])->applyTo(data: ['allowedApps' => ['crm']]);

		$this->assertSame([], $result['allowedApps']);
	}//end testApplyToClearsTheListWhenAllowedAppsIsNotAnArray()

	/**
	 * Only a different, non-blank instanceBaseUrl counts as repointing the host.
	 *
	 * @return void
	 */
	public function testWouldRepointHostOnlyForADifferentNonBlankUrl(): void {
		$stored = ['instanceBaseUrl' => 'https://a.example'];

		$this->assertTrue($this->reading(['instanceBaseUrl' => 'https://b.example'])->wouldRepointHost(data: $stored));
		$this->assertFalse($this->reading(['instanceBaseUrl' => ' https://a.example '])->wouldRepointHost(data: $stored));
		$this->assertFalse($this->reading(['instanceBaseUrl' => '  '])->wouldRepointHost(data: $stored));
		$this->assertFalse($this->reading([])->wouldRepointHost(data: $stored));
		$this->assertTrue($this->reading(['instanceBaseUrl' => 'https://a.example'])->wouldRepointHost(data: []));
	}//end testWouldRepointHostOnlyForADifferentNonBlankUrl()

	/**
	 * A name over 255 characters or an app id over 64 exceeds the bounds; the limits themselves do not.
	 *
	 * @return void
	 */
	public function testExceedsBoundsAtTheDocumentedLimits(): void {
		$reader = $this->reading([]);

		$this->assertFalse($reader->exceedsBounds(data: ['name' => str_repeat('n', 255), 'allowedApps' => [str_repeat('a', 64)]]));
		$this->assertTrue($reader->exceedsBounds(data: ['name' => str_repeat('n', 256)]));
		$this->assertTrue($reader->exceedsBounds(data: ['name' => 'ok', 'allowedApps' => ['fine', str_repeat('a', 65)]]));
		$this->assertFalse($reader->exceedsBounds(data: ['allowedApps' => 'not-a-list']));
		$this->assertFalse($reader->exceedsBounds(data: []));
	}//end testExceedsBoundsAtTheDocumentedLimits()

	/**
	 * The rotated secret is the trimmed string, or null when it is absent, blank or not a string.
	 *
	 * @return void
	 */
	public function testRotatedSecretIsTrimmedOrNull(): void {
		$this->assertSame('s3cret', $this->reading(['secret' => "  s3cret\n"])->rotatedSecret());
		$this->assertNull($this->reading(['secret' => '   '])->rotatedSecret());
		$this->assertNull($this->reading(['secret' => 12345])->rotatedSecret());
		$this->assertNull($this->reading([])->rotatedSecret());
	}//end testRotatedSecretIsTrimmedOrNull()
}//end class
