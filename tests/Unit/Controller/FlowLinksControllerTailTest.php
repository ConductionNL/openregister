<?php

/**
 * Tail test for FlowLinksController::available(): the search term reaches the listing as a string.
 *
 * A search sent as a number is passed on as its string form, so the operation
 * listing filters on text whatever the request decoded it as.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FlowLinksController;
use OCA\OpenRegister\Controller\Support\FlowLinksControllerServices;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Service\FlowLinkService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(FlowLinksController::class)]
#[UsesClass(FlowLinksControllerServices::class)]
#[UsesClass(LinkedSourceResponses::class)]
final class FlowLinksControllerTailTest extends TestCase {

	public function testANumericSearchReachesTheListingAsAString(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->with('search')->willReturn(42);

		$service = $this->createMock(FlowLinkService::class);
		$service->method('isFlowAvailable')->willReturn(true);
		$service->method('isCurrentUserAdmin')->willReturn(true);
		$service->expects($this->once())->method('getAvailableOperations')->with($this->identicalTo('42'))
			->willReturn([['operationId' => 7, 'operationName' => 'Probe 42']]);

		$controller = new FlowLinksController($request, new FlowLinksControllerServices($service, $this->createMock(ObjectService::class)));

		$response = $controller->available();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [['operationId' => 7, 'operationName' => 'Probe 42']], 'total' => 1], $response->getData());
	}
}
