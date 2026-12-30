<?php

/**
 * PropertyRbacHandler: a reveal that cannot be recorded does not cost the read, and state-hidden properties.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\Lifecycle\StateFieldLists;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCA\OpenRegister\Service\PropertyRevealRecorder;
use OCA\OpenRegister\Service\ProtectedPropertyRead;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\PropertyRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteOnlyRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\ProtectedPropertyRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PropertyReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRevealRecorder::class)]
final class PropertyRbacHandlerRevealAndHiddenTest extends TestCase {

	/**
	 * A handler with the given state rules, logger and reveal collector.
	 *
	 * @param StateFieldRules      $rules   The state field rules the resolver answers
	 * @param LoggerInterface      $logger  The logger
	 * @param RevealCollector|null $reveals The reveal collector
	 *
	 * @return PropertyRbacHandler
	 */
	private function handler(StateFieldRules $rules, LoggerInterface $logger, ?RevealCollector $reveals=null): PropertyRbacHandler {
		$resolver = $this->createMock(FieldRulesSourceInterface::class);
		$resolver->method('resolve')->willReturn($rules);

		return new PropertyRbacHandler(
			caller: new PropertyRbacCaller(
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			rules: new PropertyRbacRules(
				conditionMatcher: $this->getMockBuilder(ConditionMatcher::class)->disableOriginalConstructor()->getMock(),
				stateFieldRules: $resolver
			),
			logger: $logger,
			reveals: $reveals
		);
	}//end handler()

	/**
	 * A reveal the collector refuses is logged as a warning and the call returns normally.
	 *
	 * @return void
	 */
	public function testAFailedRevealRecordIsLoggedNotThrown(): void {
		$reveals = $this->createMock(RevealCollector::class);
		$reveals->method('isAudited')->willReturn(true);
		$reveals->expects($this->once())->method('recordReveal')->willThrowException(new \RuntimeException('trail full'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with(
				'[PropertyRbacHandler] Could not record a reveal; the read is unaffected',
				$this->callback(static fn (array $ctx): bool => $ctx['property'] === 'bsn' && $ctx['error'] === 'trail full')
			);

		$recorder = new PropertyRevealRecorder(userSession: $this->createMock(IUserSession::class), logger: $logger, reveals: $reveals);
		$schema   = new Schema();
		$schema->setId(3);
		$read = new ProtectedPropertyRead(
			schema: $schema,
			property: 'bsn',
			authorization: ['read' => [['group' => 'admin']]],
			object: ['id' => 'obj-1', 'bsn' => '123']
		);

		$recorder->record(read: $read);
	}//end testAFailedRevealRecordIsLoggedNotThrown()

	/**
	 * A state-hidden property is removed; one the object does not carry is passed over.
	 *
	 * @return void
	 */
	public function testStateHiddenPropertiesAreStrippedAndAbsentOnesSkipped(): void {
		$rules   = new StateFieldRules(fields: new StateFieldLists(hidden: ['absent', 'notes']));
		$handler = $this->handler(rules: $rules, logger: $this->createMock(LoggerInterface::class));

		$stripped = (new \ReflectionProperty(PropertyRbacHandler::class, 'evaluation'))
			->getValue($handler)
			->stateHidden()
			->stripped(new Schema(), ['title' => 'a', 'notes' => 'secret']);

		$this->assertSame(['title' => 'a'], $stripped);
	}//end testStateHiddenPropertiesAreStrippedAndAbsentOnesSkipped()
}//end class
