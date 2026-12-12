<?php

/**
 * What the export right logs when a rule or a verdict cannot be read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Export
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RuleRefusedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Export\ExportRefusedException;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

#[CoversClass(ExportRightService::class)]
#[UsesClass(ExportRefusedException::class)]
#[UsesClass(RuleRefusedException::class)]
#[UsesClass(Schema::class)]
#[UsesClass(PermissionAsk::class)]
final class ExportRightServiceWarningsTest extends TestCase {

	/**
	 * The logged warnings, as [message, context] pairs.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * A service whose authorization block and permission check both throw.
	 *
	 * @return ExportRightService
	 */
	private function service(): ExportRightService {
		$this->warnings = [];
		$permissions    = $this->createMock(ObjectAccessInterface::class);
		$permissions->method('resolveAuthorization')->willThrowException(new RuntimeException('unreadable'));
		$permissions->method('hasPermission')->willThrowException(new RuntimeException('down'));

		$logger = new class($this->warnings) extends AbstractLogger {
			/**
			 * @param array<int, array{0: string, 1: array<string, mixed>}> $warnings Where the warnings go.
			 */
			public function __construct(private array &$warnings) {
			}

			/**
			 * @param mixed             $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context The context.
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->warnings[] = [(string)$message, $context];
			}
		};

		return new ExportRightService(
			permissionHandler: $permissions,
			userSession: $this->createMock(IUserSession::class),
			groupManager: $this->createMock(IGroupManager::class),
			logger: $logger
		);
	}//end service()

	/**
	 * The schema being exported.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('besluit');

		return $schema;
	}//end schema()

	/**
	 * The anonymous path says it refuses; the named path says it falls back to read, then that the check failed.
	 *
	 * @return void
	 */
	public function testEachUnreadablePathSaysWhatItDoesInstead(): void {
		$this->service()->refusalForAnonymous(schema: self::schema());
		$this->assertSame(
			[['[ExportRight] Authorization unresolvable, refusing the anonymous export', ['schema' => 7, 'error' => 'unreadable']]],
			$this->warnings
		);

		$refusal = $this->service()->refusalForUid(schema: self::schema(), userId: 'chris');
		$this->assertSame(
			[
				['[ExportRight] Authorization unresolvable, falling back to the read grant', ['schema' => 7, 'error' => 'unreadable']],
				['[ExportRight] Permission check failed, refusing the export', ['schema' => 7, 'error' => 'down']],
			],
			$this->warnings
		);
		$this->assertSame('export-right-missing', $refusal?->getRule());
		$body = $refusal?->toResponseBody();
		$this->assertSame('besluit', $body['schema'] ?? null);
		$this->assertSame('read', $body['evaluated'] ?? null);
		$this->assertStringStartsWith('User chris does not hold the export right on schema besluit.', $refusal?->getMessage());
	}//end testEachUnreadablePathSaysWhatItDoesInstead()
}//end class
