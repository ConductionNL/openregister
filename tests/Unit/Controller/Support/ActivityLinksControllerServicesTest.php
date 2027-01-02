<?php

/**
 * Unit tests for ActivityLinksControllerServices: reading the activity filter and options from a request.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ActivityLinksControllerServices;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ActivityFilterServiceInterface;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The activity links controller reads type, actor, after, cursor and limit from the request.
 */
final class ActivityLinksControllerServicesTest extends TestCase {

	private ActivityLinksControllerServices $services;

	protected function setUp(): void {
		parent::setUp();
		$this->services = new ActivityLinksControllerServices(
			filterService: $this->createMock(ActivityFilterServiceInterface::class),
			objectService: $this->createMock(ObjectOperationsInterface::class),
			visibility: $this->createMock(ObjectTimelineInterface::class),
		);
	}

	/**
	 * A request answering getParam() from the given map, with the caller's default for absent keys.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 */
	private function request(array $params): IRequest&MockObject {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => array_key_exists($key, $params) === true ? $params[$key] : $default
		);

		return $request;
	}

	public function testFilterReadsTrimmedStringsAndIntegers(): void {
		$filter = $this->services->filterFrom(
			request: $this->request(params: ['type' => ' create ', 'actor' => 'alice', 'after' => '1700000000', 'cursor' => '42']),
			objectUuid: 'obj-1'
		);

		$this->assertSame(
			['obj-1', 'create', 'alice', 1700000000, 42],
			[$filter->objectUuid, $filter->type, $filter->actor, $filter->after, $filter->cursor()]
		);
	}

	public function testFilterTreatsAbsentBlankAndEmptyAsNull(): void {
		$filter = $this->services->filterFrom(
			request: $this->request(params: ['type' => '   ', 'after' => '', 'cursor' => null]),
			objectUuid: 'obj-2'
		);

		$this->assertSame([null, null, null, null], [$filter->type, $filter->actor, $filter->after, $filter->cursor()]);
	}

	public function testZeroIsKeptAsAnInteger(): void {
		$filter = $this->services->filterFrom(request: $this->request(params: ['after' => '0', 'cursor' => 0]), objectUuid: 'obj-3');

		$this->assertSame([0, 0], [$filter->after, $filter->cursor()]);
	}

	public function testOptionsTakeTheLimitAndVisibility(): void {
		$options = $this->services->optionsFrom(request: $this->request(params: ['limit' => '25']), visibility: 'public');

		$this->assertSame([25, 'public'], [$options->limit, $options->visibility]);
	}

	public function testOptionsDefaultToAHundred(): void {
		$options = $this->services->optionsFrom(request: $this->request(params: []), visibility: null);

		$this->assertSame([100, null], [$options->limit, $options->visibility]);
	}
}//end class
