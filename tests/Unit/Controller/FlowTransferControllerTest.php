<?php

/**
 * Tests for FlowTransferController: request shapes, statuses and the admin-only posture.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\FlowTransferController;
use OCA\OpenRegister\Service\Flow\FlowPortability;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The transfer endpoints hand the request to FlowPortability and map its refusals.
 */
class FlowTransferControllerTest extends TestCase {

	/**
	 * A controller over a request with the given parameters.
	 *
	 * @param array<string, mixed> $params      The request parameters.
	 * @param FlowPortability      $portability The service double.
	 *
	 * @return FlowTransferController
	 */
	private function controller(array $params, FlowPortability $portability): FlowTransferController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);

		return new FlowTransferController(appName: 'openregister', request: $request, portability: $portability);
	}//end controller()

	/**
	 * No action is reachable by a non-administrator: none carries NoAdminRequired or PublicPage.
	 *
	 * @return void
	 */
	public function testEveryActionIsAdminOnly(): void {
		foreach (['export', 'preview', 'import'] as $method) {
			$attributes = array_map(
				static fn ($attribute): string => $attribute->getName(),
				(new ReflectionClass(FlowTransferController::class))->getMethod($method)->getAttributes()
			);
			$this->assertNotContains('OCP\AppFramework\Http\Attribute\NoAdminRequired', $attributes, $method);
			$this->assertNotContains('OCP\AppFramework\Http\Attribute\PublicPage', $attributes, $method);
			$this->assertNotContains('OCP\AppFramework\Http\Attribute\NoCSRFRequired', $attributes, $method);
		}
	}//end testEveryActionIsAdminOnly()

	/**
	 * Export takes a comma-separated id list and a configuration.
	 *
	 * @return void
	 */
	public function testExportPassesIdsAndConfiguration(): void {
		$portability = $this->createMock(FlowPortability::class);
		$portability->expects($this->once())->method('export')
			->with(['a', 'b'], 'pkg')
			->willReturn(['type' => 'openregister.flows', 'flows' => []]);

		$response = $this->controller(['ids' => 'a, b,,a', 'configuration' => ' pkg '], $portability)->export();

		$this->assertSame(200, $response->getStatus());
	}//end testExportPassesIdsAndConfiguration()

	/**
	 * Export answers 400 for nothing named and 404 for a flow that is not the caller's.
	 *
	 * @return void
	 */
	public function testExportRefusals(): void {
		$nothing = $this->createMock(FlowPortability::class);
		$nothing->method('export')->willThrowException(new InvalidArgumentException('Name the flows'));
		$this->assertSame(400, $this->controller([], $nothing)->export()->getStatus());

		$missing = $this->createMock(FlowPortability::class);
		$missing->method('export')->willThrowException(new DoesNotExistException('No such flow'));
		$this->assertSame(404, $this->controller(['ids' => ['x']], $missing)->export()->getStatus());
	}//end testExportRefusals()

	/**
	 * Preview and import read `document` (object or JSON text) or a bare `flows` list.
	 *
	 * @return void
	 */
	public function testPreviewAndImportReadTheDocument(): void {
		$document = ['type' => 'openregister.flows', 'flows' => [['name' => 'x']]];
		$portability = $this->createMock(FlowPortability::class);
		$portability->expects($this->once())->method('preview')->with($document, null)->willReturn(['flows' => [], 'summary' => []]);
		$portability->expects($this->once())->method('import')->with(['flows' => [['name' => 'y']]], 'pkg')->willReturn(['flows' => [], 'summary' => []]);

		$this->assertSame(200, $this->controller(['document' => json_encode($document)], $portability)->preview()->getStatus());
		$this->assertSame(200, $this->controller(['flows' => [['name' => 'y']], 'configuration' => 'pkg'], $portability)->import()->getStatus());
	}//end testPreviewAndImportReadTheDocument()

	/**
	 * A document that is not one answers 400 with the reason.
	 *
	 * @return void
	 */
	public function testABadDocumentIs400(): void {
		$portability = $this->createMock(FlowPortability::class);
		$portability->method('import')->willThrowException(new InvalidArgumentException('The import is not a flow document.'));

		$response = $this->controller([], $portability)->import();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('The import is not a flow document.', $response->getData()['error']);
	}//end testABadDocumentIs400()
}//end class
