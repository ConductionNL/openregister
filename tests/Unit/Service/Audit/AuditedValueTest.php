<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AuditedValue;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
class AuditedValueTest extends TestCase {

	public function testCredentialKeysAreMaskedAtAnyDepth(): void {
		$stored = (new AuditedValue())->stored(value: ['a' => ['Password' => 'x', 'ok' => 1]]);
		$this->assertSame(['a' => ['Password' => AuditedValue::MASK, 'ok' => 1]], $stored);
	}

	public function testALongValueIsKeptAsHashAndLength(): void {
		$stored = (new AuditedValue())->stored(value: str_repeat('a', AuditedValue::MAX_BYTES + 10));
		$this->assertArrayHasKey('sha256', $stored);
		$this->assertSame(AuditedValue::MAX_BYTES + 12, $stored['length']);
	}

	public function testAPathNamesACredentialBySegment(): void {
		$values = new AuditedValue();
		$this->assertTrue($values->namesCredential(path: 'configuration.apiKey'));
		$this->assertFalse($values->namesCredential(path: 'configuration.title'));
	}

	public function testMaskIfPresentKeepsAbsenceVisible(): void {
		$values = new AuditedValue();
		$this->assertNull($values->maskIfPresent(value: null));
		$this->assertSame(AuditedValue::MASK, $values->maskIfPresent(value: 'x'));
	}
}
