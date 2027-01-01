<?php

/**
 * Compliance binds its audit ports for the higher areas to the classes that do the work today.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/compliance.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ComplianceMapperBindings;
use OCA\OpenRegister\Kernel\Contracts\CallingTokenInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingReadLogInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TokenAttributionContextInterface;
use OCA\OpenRegister\Service\Audit\AuditSettings;
use OCA\OpenRegister\Service\Audit\TokenContext;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\ProcessingLogService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversNothing]
final class ComplianceAuditPortsBindingTest extends TestCase {

	public function testTheAuditEventsPortIsTheSameMapperInstanceAsTheMapperInterface(): void {
		$this->assertSame(AuditTrailMapper::class, ComplianceMapperBindings::BINDINGS[AuditEventsInterface::class] ?? null);
		$this->assertSame(
			ComplianceMapperBindings::BINDINGS[AuditTrailMapperInterface::class] ?? null,
			ComplianceMapperBindings::BINDINGS[AuditEventsInterface::class] ?? null
		);
	}//end testTheAuditEventsPortIsTheSameMapperInstanceAsTheMapperInterface()

	public function testTheTokenPortIsTheSameContextAsTheCallingTokenContract(): void {
		$this->assertSame(TokenContext::class, ComplianceServiceBindings::BINDINGS[TokenAttributionContextInterface::class] ?? null);
		$this->assertSame(
			ComplianceServiceBindings::BINDINGS[CallingTokenInterface::class] ?? null,
			ComplianceServiceBindings::BINDINGS[TokenAttributionContextInterface::class] ?? null
		);
	}//end testTheTokenPortIsTheSameContextAsTheCallingTokenContract()

	public function testTheProcessingAndSettingsPortsAreBoundInComplianceServiceMap(): void {
		$this->assertSame(ProcessingLogService::class, ComplianceServiceBindings::BINDINGS[ProcessingReadLogInterface::class] ?? null);
		$this->assertSame(AuditSettings::class, ComplianceServiceBindings::BINDINGS[AuditSettingsInterface::class] ?? null);
	}//end testTheProcessingAndSettingsPortsAreBoundInComplianceServiceMap()

	/**
	 * @return array<string, array{class-string, class-string, list<string>}>
	 */
	public static function ports(): array {
		return [
			'audit events' => [
				AuditEventsInterface::class,
				AuditTrailMapper::class,
				['insertRow', 'recordExport', 'recordPartyQueryRefusal', 'recordRead', 'recordToolInvocation'],
			],
			'processing reads' => [ProcessingReadLogInterface::class, ProcessingLogService::class, ['flush', 'recordRead', 'recordReadList']],
			'token attribution' => [TokenAttributionContextInterface::class, TokenContext::class, ['claim']],
			'audit settings' => [AuditSettingsInterface::class, AuditSettings::class, ['announce', 'assertDomainFloorAllowed', 'domainFloor', 'isSecret', 'label', 'readEventGroups', 'snapshot', 'storeDomainFloor']],
		];
	}//end ports()

	/**
	 * Each port is implemented by its class and carries only the calls the higher callers make.
	 *
	 * @param class-string $port    The port.
	 * @param class-string $class   The class bound to it.
	 * @param list<string> $methods The port's methods, sorted.
	 *
	 * @return void
	 */
	#[DataProvider('ports')]
	public function testEachPortIsImplementedAndStaysNarrow(string $port, string $class, array $methods): void {
		$this->assertTrue(is_subclass_of($class, $port), $class . ' implements ' . $port);

		$names = array_map(static fn (ReflectionMethod $method): string => $method->getName(), (new ReflectionClass($port))->getMethods());
		sort($names);
		$this->assertSame($methods, $names);
	}//end testEachPortIsImplementedAndStaysNarrow()
}//end class
