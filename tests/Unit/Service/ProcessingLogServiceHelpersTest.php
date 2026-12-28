<?php

/**
 * ProcessingLogService helpers: the background channel, absent schema/register ids and non-array values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ProcessingLogMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Service\ProcessingLogService;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\ProcessingLogService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ProcessingLogReadScope::class)]
final class ProcessingLogServiceHelpersTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var ProcessingLogService
	 */
	private ProcessingLogService $service;

	/**
	 * Build the service; the catalog must never be asked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->expects($this->never())->method('schemas');
		$catalog->expects($this->never())->method('registers');

		$this->service = new ProcessingLogService(
			$this->createMock(ProcessingLogMapperInterface::class),
			$this->createMock(VerwerkingsactiviteitMapperInterface::class),
			$catalog,
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * Invoke a private method.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args=[]): mixed {
		return (new \ReflectionMethod(ProcessingLogService::class, $method))->invokeArgs($this->service, $args);
	}//end call()

	/**
	 * Running from the command line is the background channel.
	 *
	 * @return void
	 */
	public function testTheCommandLineIsTheBackgroundChannel(): void {
		$previous = \OC::$CLI;
		\OC::$CLI = true;
		try {
			$this->assertSame('background', $this->call('detectChannel'));
		} finally {
			\OC::$CLI = $previous;
		}
	}//end testTheCommandLineIsTheBackgroundChannel()

	/**
	 * No schema or register id loads no configuration and reads nothing.
	 *
	 * @return void
	 */
	public function testAbsentIdsLoadNoConfiguration(): void {
		foreach ([null, '', 0] as $id) {
			$this->assertNull($this->call('loadSchemaConfig', [$id]));
			$this->assertNull($this->call('loadRegisterConfig', [$id]));
		}
	}//end testAbsentIdsLoadNoConfiguration()

	/**
	 * A value that is no array coerces to an empty array; an array stays itself.
	 *
	 * @return void
	 */
	public function testAsArrayCoercion(): void {
		$this->assertSame([], $this->call('asArray', ['text']));
		$this->assertSame([], $this->call('asArray', [null]));
		$this->assertSame(['a' => 1], $this->call('asArray', [['a' => 1]]));
	}//end testAsArrayCoercion()
}//end class
