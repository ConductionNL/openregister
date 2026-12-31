<?php

/**
 * The exception to HTTP status map HandlesExceptionsTrait reads from exception-statuses.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Trait
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Trait;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Exception\AppendOnlyException;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\DatabaseConstraintException;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotFoundException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\UnavailableServiceExceptionInterface;
use OCA\OpenRegister\Service\Resolver\Exception\MissingConfigException;
use OCA\OpenRegister\Service\Resolver\Exception\PropertyNotFoundException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the map moved out of HandlesExceptionsTrait unchanged, no capability of its own
 */
final class ExceptionStatusesFileTest extends TestCase {
	/**
	 * The map as the trait reads it.
	 *
	 * @return array<class-string, int>
	 */
	private static function statuses(): array {
		$host = new class {
			use HandlesExceptionsTrait;
		};

		return (new ReflectionMethod($host, 'exceptionStatuses'))->invoke(null);
	}

	public function testTheFileHoldsTheMapTheTraitUsedToDeclareInTheSameOrder(): void {
		$expected = [
			DoesNotExistException::class => Http::STATUS_NOT_FOUND,
			RegisterNotFoundException::class => Http::STATUS_NOT_FOUND,
			SchemaNotFoundException::class => Http::STATUS_NOT_FOUND,
			\OCA\OpenRegister\Service\Resolver\Exception\RegisterNotFoundException::class => Http::STATUS_NOT_FOUND,
			\OCA\OpenRegister\Service\Resolver\Exception\SchemaNotFoundException::class => Http::STATUS_NOT_FOUND,
			PropertyNotFoundException::class => Http::STATUS_NOT_FOUND,
			NotAuthorizedException::class => Http::STATUS_FORBIDDEN,
			FolderAccessDeniedException::class => Http::STATUS_FORBIDDEN,
			LockedException::class => Http::STATUS_LOCKED,
			ValidationException::class => Http::STATUS_UNPROCESSABLE_ENTITY,
			CustomValidationException::class => Http::STATUS_UNPROCESSABLE_ENTITY,
			InvalidArgumentException::class => Http::STATUS_BAD_REQUEST,
			MultipleObjectsReturnedException::class => Http::STATUS_CONFLICT,
			DatabaseConstraintException::class => Http::STATUS_CONFLICT,
			AppendOnlyException::class => Http::STATUS_METHOD_NOT_ALLOWED,
			ArchivalImmutableException::class => Http::STATUS_FORBIDDEN,
			UnavailableServiceExceptionInterface::class => Http::STATUS_SERVICE_UNAVAILABLE,
			MissingConfigException::class => Http::STATUS_SERVICE_UNAVAILABLE,
		];

		$this->assertSame($expected, self::statuses());
	}

	public function testEveryListedTypeExists(): void {
		foreach (array_keys(self::statuses()) as $type) {
			$this->assertTrue(class_exists($type) || interface_exists($type), $type . ' is not a class or interface');
		}
	}

	public function testNoEntryIsHiddenByAnEarlierAncestorWithAnotherStatus(): void {
		$hidden = [];
		$seen   = [];
		foreach (self::statuses() as $type => $status) {
			foreach ($seen as $earlier => $earlierStatus) {
				if (is_a($type, $earlier, true) === true && $earlierStatus !== $status) {
					$hidden[] = $type . ' is matched by the earlier ' . $earlier . ' first';
				}
			}

			$seen[$type] = $status;
		}

		$this->assertSame([], $hidden);
	}

	public function testTheFileExplainsTheMap(): void {
		$file = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Controller/Trait/exception-statuses.json'), true, 4, JSON_THROW_ON_ERROR);

		$this->assertSame(['_about', 'statuses'], array_keys($file));
		$this->assertNotEmpty($file['_about']);
	}
}
