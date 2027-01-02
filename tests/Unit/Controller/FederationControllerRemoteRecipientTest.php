<?php

/**
 * The serve and write paths ask the recipient gate (REQ-PCF-001, design D-1).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/federation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\FederationController;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Federation\RecipientAct;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FederationControllerFactory;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Controller\FederationController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FederationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Federation\ShareCrosses::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesTrait(\OCA\OpenRegister\Db\OrganisationFieldTrait::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedObjectChanges::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedObjectCreates::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedSharePage::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareReach::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedShareVisibility::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederatedWriteTargets::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareLimits::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationSharePrincipals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationShareStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\FederationShares::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Federation\RecipientAct::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Federation\ShareFields::class)]
final class FederationControllerRemoteRecipientTest extends TestCase {

	/**
	 * The verbs the gate was asked about, as `uuid|verb`.
	 *
	 * @var array<int, string>
	 */
	public array $asked = [];

	private function controller(array $refused): FederationController {
		$test = $this;
		$gate = new class ($refused, $test) extends RemoteRecipientGate {
			public function __construct(private readonly array $refused, private readonly FederationControllerRemoteRecipientTest $test) {
			}

			public function refuses(FederatedShare $share, RecipientAct $act): bool {
				$object = $act->object;
				$verb   = $act->verb;
				$this->test->asked[] = $object->getUuid() . '|' . $verb;
				return in_array($object->getUuid() . '|' . $verb, $this->refused, true);
			}
		};

		return FederationControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			shareMapper: $this->createMock(FederatedShareMapper::class),
			objectService: $this->createMock(ObjectService::class),
			shareService: $this->createMock(FederationShareService::class),
			throttler: $this->createMock(IThrottler::class),
			logger: $this->createMock(LoggerInterface::class),
			remoteRecipients: $gate
		);
	}

	private static function share(): FederatedShare {
		$share = new FederatedShare();
		$share->setScope('object');
		$share->setSharedWith('alice@other.example');
		return $share;
	}

	private static function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['title' => $uuid]);
		return $object;
	}

	public function testAnObjectDeniedToTheRecipientIsNotServed(): void {
		$controller = $this->controller(refused: ['o-2|read']);

		$m = new ReflectionMethod(FederationController::class, 'applyShareVisibility');
		$visible = $m->invoke($controller, [self::object('o-1'), self::object('o-2'), self::object('o-3')], self::share());

		$this->assertSame(['o-1', 'o-3'], array_map(static fn (array $o): string => $o['id'] ?? $o['@self']['id'], $visible));
		$this->assertSame(['o-1|read', 'o-2|read', 'o-3|read'], $this->asked);
	}

	public function testNothingDeniedServesEverything(): void {
		$controller = $this->controller(refused: []);

		$m = new ReflectionMethod(FederationController::class, 'applyShareVisibility');
		$visible = $m->invoke($controller, [self::object('o-1'), self::object('o-2')], self::share());

		$this->assertCount(2, $visible);
	}
}
