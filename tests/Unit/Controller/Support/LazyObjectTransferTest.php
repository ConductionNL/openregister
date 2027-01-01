<?php

/**
 * LazyObjectTransfer: the export and import services, built on first use.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use LogicException;
use OCA\OpenRegister\Controller\Support\LazyObjectTransfer;
use OCA\OpenRegister\Controller\Support\ObjectTransfer;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use stdClass;

/**
 * @spec openspec/specs/register-service-extensions/spec.md
 */
class LazyObjectTransferTest extends TestCase {

	private function transfer(): ObjectTransfer {
		return new ObjectTransfer(
			exportService: $this->createMock(ObjectExporterInterface::class),
			importService: $this->createMock(ObjectImporterInterface::class),
		);
	}

	public function testConstructionDoesNotResolveTheTransferServices(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		new LazyObjectTransfer(container: $container);
	}

	public function testFirstUseResolvesObjectTransferOnceFromTheContainer(): void {
		$transfer  = $this->transfer();
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with(ObjectTransfer::class)
			->willReturn($transfer);

		$lazy = new LazyObjectTransfer(container: $container);

		$this->assertSame($transfer, $lazy->get());
		$this->assertSame($transfer, $lazy->get());
	}

	public function testHoldingHandsOutTheGivenServicesWithoutAContainer(): void {
		$transfer = $this->transfer();

		$this->assertSame($transfer, LazyObjectTransfer::holding(transfer: $transfer)->get());
	}

	public function testWithoutContainerOrServicesItRefuses(): void {
		$this->expectException(LogicException::class);

		(new LazyObjectTransfer(container: null))->get();
	}

	public function testAContainerAnswerThatIsNotObjectTransferIsRefused(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new stdClass());

		$this->expectException(LogicException::class);

		(new LazyObjectTransfer(container: $container))->get();
	}
}
