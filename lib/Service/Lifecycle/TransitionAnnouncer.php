<?php

/**
 * OpenRegister TransitionAnnouncer
 *
 * Dispatches ObjectTransitionedEvent for a committed move, without letting a
 * listener undo it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Dispatches ObjectTransitionedEvent for a committed move.
 *
 * One place for the engine and for a plain save that moved the object along a
 * declared transition, so both announce a move the same way: the same scope,
 * the same actor and the same rule that a listener which throws is logged and
 * never undoes the committed write.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionAnnouncer {

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher        $eventDispatcher Dispatches the event.
	 * @param IUserSession            $userSession     Names the acting user.
	 * @param LifecycleWriteBoundary  $writeBoundary   Says which automatic transition is being applied.
	 * @param RegisterMapperInterface $registerMapper  Resolves the register's slug.
	 * @param SchemaMapperInterface   $schemaMapper    Resolves the schema's slug.
	 * @param IAppConfig              $appConfig       The slug-contract opt-in.
	 * @param LoggerInterface         $logger          Logs a listener that throws.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly IEventDispatcher $eventDispatcher,
		private readonly IUserSession $userSession,
		private readonly LifecycleWriteBoundary $writeBoundary,
		private readonly RegisterMapperInterface $registerMapper,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Dispatch `ObjectTransitionedEvent` without letting a listener undo the write.
	 *
	 * `ObjectTransitionedEvent` is a POST event: by the time it is dispatched the
	 * lifecycle mutation has been saved. A listener's exception would report
	 * failure for work that succeeded (and a retry would then be refused as "not
	 * allowed from the current state"), so it is logged at ERROR with the
	 * exception attached and not rethrown. The pre-event (`*ing`) family is not
	 * touched: a veto belongs there.
	 *
	 * The acting user is read from the session. `automatic` is read from the
	 * pass's ambient frame, never from a parameter: a caller that could pass it
	 * could claim a move a person asked for was made by a rule.
	 *
	 * @param ObjectEntity   $object The saved object, in its post-transition state.
	 * @param TransitionMove $move   The action applied and the states it moved between.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function announce(ObjectEntity $object, TransitionMove $move): void {
		$scope = $this->scopeOf(object: $object);
		$applying = $this->writeBoundary->applyingAction();

		try {
			$this->eventDispatcher->dispatchTyped(
				new ObjectTransitionedEvent(
					object: $object,
					move: $move,
					scope: $scope,
					actor: new TransitionActor(
						userId: $this->userSession->getUser()?->getUID(),
						automatic: ($applying !== null && $applying === $move->action)
					)
				)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'[TransitionEngine] A listener threw on ObjectTransitionedEvent. '
				. 'The transition itself is COMMITTED; the listener\'s side effect did not run.',
				[
					'app' => 'openregister',
					'uuid' => $object->getUuid(),
					'register' => $scope->register,
					'schema' => $scope->schema,
					'action' => $move->action,
					'from' => $move->from,
					'to' => $move->to,
					'exception' => $e,
				]
			);
		}//end try
	}//end announce()

	/**
	 * The register/schema pair to advertise on the event.
	 *
	 * The event documents both as SLUGS, but the engine has always passed the
	 * numeric ids, and honouring the slug contract wakes listeners that never
	 * ran. So the slug contract ships disabled and is opted into per instance;
	 * see `docs/transition-event-slug-contract.md`. A slug that does not resolve
	 * falls back to the id: a move must not fail because a lookup missed.
	 *
	 * @param ObjectEntity $object The moved object.
	 *
	 * @return RegisterSchemaRef
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function scopeOf(ObjectEntity $object): RegisterSchemaRef {
		$registerRef = (string)$object->getRegister();
		$schemaRef = (string)$object->getSchema();

		if ($this->appConfig->getValueString('openregister', TransitionEngine::SLUG_CONTRACT_FLAG, 'no') !== 'yes') {
			return new RegisterSchemaRef(register: $registerRef, schema: $schemaRef);
		}

		return new RegisterSchemaRef(
			register: $this->slugOrId(kind: 'Register', ref: $registerRef, find: fn () => $this->registerMapper->find($registerRef)->getSlug()),
			schema: $this->slugOrId(kind: 'Schema', ref: $schemaRef, find: fn () => $this->schemaMapper->find($schemaRef, _multitenancy: false)->getSlug())
		);
	}//end scopeOf()

	/**
	 * A register's or schema's slug, or the id it was given when the slug does not resolve.
	 *
	 * @param string                 $kind 'Register' or 'Schema', for the debug line.
	 * @param string                 $ref  The id.
	 * @param callable(): ?string    $find Reads the slug; may throw.
	 *
	 * @return string The slug, or the id.
	 */
	private function slugOrId(string $kind, string $ref, callable $find): string {
		try {
			$slug = $find();
		} catch (Throwable $e) {
			$this->logger->debug(
				message: sprintf('[TransitionEngine] %s slug not resolved, keeping the id', $kind),
				context: [
					strtolower($kind) => $ref,
					'exception' => $e->getMessage(),
				]
			);
			return $ref;
		}

		if ($slug !== null && $slug !== '') {
			return $slug;
		}

		return $ref;
	}//end slugOrId()
}//end class
