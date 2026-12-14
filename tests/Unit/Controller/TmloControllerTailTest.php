<?php

/**
 * Tail test for TmloController: an engine Error is not turned into a response.
 *
 * Only Exceptions are mapped to an HTTP answer; an Error raised while reading the
 * register (a programming fault, not a refusal) is rethrown unchanged, so it
 * surfaces as the fault it is rather than as a tidy 500 body.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Controller\TmloController;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Export\ExportGate;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\TmloService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\TmloControllerFactory;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(TmloController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TmloControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TmloGuards::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TmloRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolvers::class)]
final class TmloControllerTailTest extends TestCase {

	public function testAnErrorReadingTheRegisterIsRethrownUnchanged(): void {
		$fault = new Error('engine fault');
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willThrowException($fault);

		$controller = TmloControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(TmloService::class),
			$this->createMock(ObjectService::class),
			$registers,
			$this->createMock(SchemaMapper::class),
			new NullLogger(),
			$this->createMock(ExportGate::class)
		);

		try {
			$controller->summary('zaken', 'zaak');
			$this->fail('The Error was answered instead of rethrown.');
		} catch (Error $caught) {
			$this->assertSame($fault, $caught);
		}
	}
}
