<?php

/**
 * Unit tests for PropertyRbacRules, the rule collaborators of PropertyRbacHandler.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\PropertyRbacRules;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The bundled collaborators, and the write-only rules built and cached per logger.
 *
 * @covers \OCA\OpenRegister\Service\PropertyRbacRules
 * @uses   \OCA\OpenRegister\Service\PropertyWriteOnlyRules
 * @uses   \OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker
 * @uses   \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization
 * @uses   \OCA\OpenRegister\Db\Schema
 */
final class PropertyRbacRulesTest extends TestCase {

	/**
	 * The constructor exposes the injected collaborators and its own authorization reader.
	 *
	 * @return void
	 */
	public function testConstructorExposesCollaborators(): void {
		$matcher = $this->createMock(originalClassName: ConditionMatcher::class);
		$states  = $this->createMock(originalClassName: FieldRulesSourceInterface::class);

		$rules = new PropertyRbacRules(conditionMatcher: $matcher, stateFieldRules: $states);

		$this->assertSame(expected: $matcher, actual: $rules->conditionMatcher);
		$this->assertSame(expected: $states, actual: $rules->stateFieldRules);
		$this->assertInstanceOf(expected: PropertyAuthorization::class, actual: $rules->authorizations);
	}

	/**
	 * Asking twice with the same logger returns the same write-only rules.
	 *
	 * @return void
	 */
	public function testWriteOnlyIsCachedForTheSameLogger(): void {
		$rules  = $this->rules();
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->assertSame(expected: $rules->writeOnly(logger: $logger), actual: $rules->writeOnly(logger: $logger));
	}

	/**
	 * A different logger gets freshly built rules, and the cache then follows that logger.
	 *
	 * @return void
	 */
	public function testWriteOnlyIsRebuiltForAnotherLogger(): void {
		$rules  = $this->rules();
		$first  = $this->createMock(originalClassName: LoggerInterface::class);
		$second = $this->createMock(originalClassName: LoggerInterface::class);

		$forFirst  = $rules->writeOnly(logger: $first);
		$forSecond = $rules->writeOnly(logger: $second);

		$this->assertNotSame(expected: $forFirst, actual: $forSecond);
		$this->assertSame(expected: $forSecond, actual: $rules->writeOnly(logger: $second));
		$this->assertNotSame(expected: $forFirst, actual: $rules->writeOnly(logger: $first));
	}

	/**
	 * The returned rules strip write-only properties and paths from outgoing data.
	 *
	 * @return void
	 */
	public function testWriteOnlyRulesStripDeclaredProperties(): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'name'  => ['type' => 'string'],
				'token' => ['type' => 'string', 'writeOnly' => true],
				'cfg'   => ['type' => 'object', 'properties' => ['secret' => ['type' => 'string']]],
			]
		);
		$schema->setConfiguration([Schema::WRITEONLY_PATHS_ANNOTATION => ['cfg.secret']]);

		$stripped = $this->rules()->writeOnly(logger: $this->createMock(originalClassName: LoggerInterface::class))->strip(
			schema: $schema,
			object: ['name' => 'Ada', 'token' => 'abc', 'cfg' => ['secret' => 's3', 'keep' => 1]]
		);

		$this->assertSame(expected: ['name' => 'Ada', 'cfg' => ['keep' => 1]], actual: $stripped);
	}

	/**
	 * A rules bundle with mocked collaborators.
	 *
	 * @return PropertyRbacRules
	 */
	private function rules(): PropertyRbacRules {
		return new PropertyRbacRules(
			conditionMatcher: $this->createMock(originalClassName: ConditionMatcher::class),
			stateFieldRules: $this->createMock(originalClassName: FieldRulesSourceInterface::class)
		);
	}
}
