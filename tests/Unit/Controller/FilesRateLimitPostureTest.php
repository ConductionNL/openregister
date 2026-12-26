<?php

/**
 * Every FilesController action that limits anonymous callers also gives signed-in users their own limit.
 *
 * BUG-RATE-1 (#11361): without a #[UserRateLimit], Nextcloud applies a method's #[AnonRateLimit] to
 * signed-in users too and counts it per IP address, so every editor behind one office address shares
 * one bucket. The file-adding methods keep their unreachable user limit (FileAddingPostureTest).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\FilesController;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The rate-limit posture of FilesController for signed-in users.
 */
final class FilesRateLimitPostureTest extends TestCase {

	/**
	 * The user limit each action has on main.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function userLimits(): array {
		$limits = [];
		foreach (['index', 'show', 'downloadById', 'preview', 'listVersions'] as $read) {
			$limits[$read] = [$read, 600];
		}

		$writes = [
			'update',
			'delete',
			'rename',
			'copy',
			'move',
			'restoreVersion',
			'lock',
			'unlock',
			'batch',
			'updateMetadata',
			'saveMetadataForm',
			'updateLabels',
		];
		foreach ($writes as $write) {
			$limits[$write] = [$write, 300];
		}

		return $limits;
	}//end userLimits()

	/**
	 * Each action gives signed-in users the same limit as on main.
	 *
	 * @param string $method The controller method.
	 * @param int    $limit  The expected user limit a minute.
	 *
	 * @return void
	 */
	#[DataProvider('userLimits')]
	public function testSignedInUsersHaveTheirOwnLimit(string $method, int $limit): void {
		$limits = (new ReflectionMethod(FilesController::class, $method))->getAttributes(UserRateLimit::class);

		$this->assertCount(1, $limits, $method);
		$this->assertSame($limit, $limits[0]->newInstance()->getLimit(), $method);
		$this->assertSame(60, $limits[0]->newInstance()->getPeriod(), $method);
	}//end testSignedInUsersHaveTheirOwnLimit()

	/**
	 * No public method limits anonymous callers without also limiting signed-in users.
	 *
	 * @return void
	 */
	public function testNoActionHasOnlyAnAnonymousLimit(): void {
		$anonymousOnly = [];
		foreach ((new ReflectionClass(FilesController::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getAttributes(AnonRateLimit::class) !== []
				&& $method->getAttributes(UserRateLimit::class) === []
			) {
				$anonymousOnly[] = $method->getName();
			}
		}

		$this->assertSame([], $anonymousOnly);
	}//end testNoActionHasOnlyAnAnonymousLimit()
}//end class
