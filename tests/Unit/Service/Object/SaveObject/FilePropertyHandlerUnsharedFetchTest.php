<?php

/**
 * FilePropertyHandler without an injected shared fetch: the guarded plain fetch and its failure.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and reflection helpers use positional args.

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyParts;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

/**
 * The address is a public IP literal, so the SEC-SVC-2 guard passes without DNS; the
 * namespaced file_get_contents() shadow stands in for the network.
 *
 * @covers \OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\FileInputReader
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\FilePropertyConfigs
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\FilePropertyFiles
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\FilePropertyLog
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\FilePropertyParts
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\FileUploadGuard
 * @uses   \OCA\OpenRegister\Service\SecurityService
 * @uses   \OCA\OpenRegister\Service\Security\SafeFetchUrl
 * @uses   \OCA\OpenRegister\Service\Security\OutboundAddressGuard
 */
class FilePropertyHandlerUnsharedFetchTest extends TestCase {

	private const URL = 'http://93.184.216.34/a.pdf';

	/**
	 * The URLs the plain fetch was asked for.
	 *
	 * @var list<string>
	 */
	private array $fetched = [];

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}

	private function fetch(string|false $answer): string {
		FunctionShadow::override(
			'file_get_contents',
			function (array $args) use ($answer): string|false {
				$this->fetched[] = $args[0];
				return $answer;
			}
		);
		$handler = new FilePropertyHandler(new FilePropertyParts(new NullLogger(), $this->createMock(ObjectFilesInterface::class)));

		return (new ReflectionMethod($handler, 'fetchFileFromUrl'))->invoke($handler, self::URL);
	}

	public function testThePlainFetchReturnsTheBody(): void {
		$this->assertSame('%PDF-1.4 bytes', $this->fetch('%PDF-1.4 bytes'));
		$this->assertSame([self::URL], $this->fetched);
	}

	public function testAFailedPlainFetchIsRefusedWithTheUrl(): void {
		try {
			$this->fetch(false);
			$this->fail('A failed fetch must throw.');
		} catch (Exception $e) {
			$this->assertSame('Unable to fetch file from URL: ' . self::URL, $e->getMessage());
		}

		$this->assertSame([self::URL], $this->fetched);
	}
}
