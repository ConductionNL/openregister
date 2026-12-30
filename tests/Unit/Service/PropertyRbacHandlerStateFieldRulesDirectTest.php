<?php

/**
 * Direct tests for PropertyRbacHandler::stateFieldRulesFor.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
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
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The rules a form is shown are the resolver's reading of this schema and this object, unchanged.
 */
#[CoversClass(\OCA\OpenRegister\Service\PropertyRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteOnlyRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRevealRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker::class)]
final class PropertyRbacHandlerStateFieldRulesDirectTest extends TestCase {

	/**
	 * The schema and object the resolver was asked about, and the state it was given.
	 *
	 * @var list<array{0: Schema, 1: array, 2: string|null}>
	 */
	private array $asked = [];

	/**
	 * A handler whose state field-rule resolver answers these rules.
	 *
	 * @param StateFieldRules $rules The resolver's answer.
	 *
	 * @return PropertyRbacHandler
	 */
	private function handler(StateFieldRules $rules): PropertyRbacHandler {
		$resolver = $this->createMock(FieldRulesSourceInterface::class);
		$resolver->method('resolve')->willReturnCallback(
			function (Schema $schema, array $data, ?string $state = null) use ($rules): StateFieldRules {
				$this->asked[] = [$schema, $data, $state];
				return $rules;
			}
		);

		return new PropertyRbacHandler(
			caller: new PropertyRbacCaller(
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			rules: new PropertyRbacRules(
				conditionMatcher: $this->getMockBuilder(ConditionMatcher::class)->disableOriginalConstructor()->getMock(),
				stateFieldRules: $resolver
			),
			logger: new NullLogger()
		);
	}//end handler()

	/**
	 * The resolver's rules come back as they are, asked for this schema and the whole object, with no state forced.
	 *
	 * @return void
	 */
	public function testTheResolversReadingIsReturned(): void {
		$rules  = new StateFieldRules(
			state: 'review',
			fields: new StateFieldLists(hidden: ['notes'], readOnly: ['title'], required: ['decision']),
			messages: ['decision' => 'Give a decision']
		);
		$schema = new Schema();
		$object = ['status' => 'review', 'title' => 'Permit', 'notes' => 'internal'];

		$answer = $this->handler(rules: $rules)->stateFieldRulesFor(schema: $schema, object: $object);

		$this->assertSame($rules, $answer);
		$this->assertSame(['notes'], $answer->getHidden());
		$this->assertCount(1, $this->asked);
		$this->assertSame($schema, $this->asked[0][0]);
		$this->assertSame($object, $this->asked[0][1]);
		$this->assertNull($this->asked[0][2]);
	}//end testTheResolversReadingIsReturned()

	/**
	 * A schema without lifecycle states reads as no rules at all.
	 *
	 * @return void
	 */
	public function testNoStatesMeansNoRules(): void {
		$answer = $this->handler(rules: new StateFieldRules())->stateFieldRulesFor(schema: new Schema(), object: []);

		$this->assertNull($answer->getState());
		$this->assertSame([], $answer->getHidden());
	}//end testNoStatesMeansNoRules()
}//end class
