<?php

/**
 * NotificationsRegistrar: container registrations of the Notifications component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications;

use OCA\OpenRegister\Notifications\Search\TimelineEntriesProvider;
use OCA\OpenRegister\Notifications\Service\Notification\RuleReachLedger;
use OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder;
use OCA\OpenRegister\Notifications\Service\ObjectTimeline;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityServiceInterface;
use OCA\OpenRegister\Notifications\Service\Timeline\PublicTimeline;
use OCA\OpenRegister\Notifications\Service\WebPush\HexIconService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\App\IAppManager;
use OCP\Files\AppData\IAppDataFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * The wiring behind NotificationsRegistrar.
 *
 * NotificationsRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the services of the Notifications component that the container cannot
 * autowire, and binds the interfaces other components type against.
 */
final class NotificationsWiring {

	/**
	 * The file of interface => the class bound to it.
	 */
	public const MAP_FILE = __DIR__ . '/notifications-wiring-bindings.json';

	/**
	 * The decoded pairs, read once per process.
	 *
	 * @var array<class-string, class-string>|null
	 */
	private static ?array $pairs = null;

	/**
	 * The interfaces callers outside the component type against, bound to their class.
	 *
	 * Read here rather than through BindingMap, which counts to Configuration:
	 * Notifications comes before Configuration in the area order and may not use it.
	 *
	 * @return array<class-string, class-string>
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bindings(): array {
		return self::$pairs ??= json_decode((string) file_get_contents(self::MAP_FILE), true, 2, JSON_THROW_ON_ERROR);
	}//end bindings()

	/**
	 * Register the Notifications component's services.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(HexIconService::class, self::buildHexIconService(...));

		// The public half is resolved on first read: PublicTimeline reads the
		// note service, which normalises visibility through this timeline, so
		// building it eagerly loops until the stack runs out.
		$context->registerService(ObjectTimeline::class, self::buildObjectTimeline(...));

		// One recorder for the whole container, so what it counted survives
		// the dispatcher instance that counted it: the dispatcher reads it from
		// its DeliveryLedger, which the container autowires with this one
		// (a-rule-that-reaches-nobody-says-so, task 3.1).
		$context->registerService(RuleReachRecorder::class, self::buildRuleReachRecorder(...), true);

		// The entries beside the objects. A provider of its own, because a Woo
		// request asks for every mention of a subject and the answer is a
		// list of entries, each naming the case it sits on.
		$context->registerSearchProvider(TimelineEntriesProvider::class);

		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::bindings());
	}//end register()

	/**
	 * Build the HexIconService with the app's own app data folder.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return HexIconService
	 */
	private static function buildHexIconService(ContainerInterface $container): HexIconService {
		return new HexIconService(
			appManager: $container->get(IAppManager::class),
			appData: $container->get(IAppDataFactory::class)->get('openregister'),
			logger: $container->get(LoggerInterface::class)
		);
	}//end buildHexIconService()

	/**
	 * Build the ObjectTimeline with a public half it resolves on first read.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return ObjectTimeline
	 */
	private static function buildObjectTimeline(ContainerInterface $container): ObjectTimeline {
		return new ObjectTimeline(
			visibility: $container->get(TimelineVisibilityServiceInterface::class),
			container: $container
		);
	}//end buildObjectTimeline()

	/**
	 * Build the one RuleReachRecorder of this container.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return RuleReachRecorder
	 *
	 * @spec openspec/changes/a-rule-that-reaches-nobody-says-so/specs/notificatie-engine/spec.md#requirement-the-record-reaches-a-person-not-only-a-log-req-rrn-03
	 */
	private static function buildRuleReachRecorder(ContainerInterface $container): RuleReachRecorder {
		return new RuleReachRecorder(
			logger: $container->get(LoggerInterface::class),
			ledger: $container->get(RuleReachLedger::class)
		);
	}//end buildRuleReachRecorder()
}//end class
