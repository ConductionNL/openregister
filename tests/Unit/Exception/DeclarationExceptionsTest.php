<?php

/**
 * The four schema-declaration refusals that join their errors into one
 * sentence, and three small refusals that keep a code or a probe
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Exception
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

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Exception\ConsistencyCheckWouldWriteException;
use OCA\OpenRegister\Exception\PortalSubjectException;
use OCA\OpenRegister\Service\BulkJob\ReversibilityDeclarationException;
use OCA\OpenRegister\Service\Consent\ConsentDeclarationException;
use OCA\OpenRegister\Service\Relation\RelationDeclarationException;
use OCA\OpenRegister\Service\Resolver\Exception\PropertyNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigException;
use OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey;
use OCA\OpenRegister\Service\Rules\DependentValueDeclarationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A declaration refusal keeps its errors as given and joins their messages
 * behind its own prefix, with the error code in brackets where the
 * declaration has codes.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class DeclarationExceptionsTest extends TestCase {

	/**
	 * Each declaration refusal with its prefix and whether it brackets codes.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: bool}>
	 */
	public static function declarationRefusals(): array {
		return [
			'relation'        => [RelationDeclarationException::class, 'Invalid relation declaration: ', false],
			'reversibility'   => [ReversibilityDeclarationException::class, 'Invalid reversibility declaration: ', false],
			'dependent value' => [DependentValueDeclarationException::class, 'Invalid dependent value table: ', true],
			'consent'         => [ConsentDeclarationException::class, 'Invalid x-openregister-consent declaration: ', true],
		];
	}//end declarationRefusals()

	/**
	 * Two errors become one sentence after the prefix, in order, joined by
	 * a space; the errors come back as given.
	 *
	 * @param class-string $class  The refusal.
	 * @param string       $prefix Its prefix.
	 * @param bool         $coded  Whether each message carries its code.
	 *
	 * @return void
	 */
	#[DataProvider('declarationRefusals')]
	public function testTheErrorsJoinBehindThePrefix(string $class, string $prefix, bool $coded): void {
		$errors = [
			['code' => 'unknown-property', 'message' => 'Property "x" is not declared.'],
			['code' => 'missing-target', 'message' => 'No target schema.'],
		];

		$exception = new $class($errors);
		$expected  = $prefix.'Property "x" is not declared. No target schema.';
		if ($coded === true) {
			$expected = $prefix.'[unknown-property] Property "x" is not declared. [missing-target] No target schema.';
		}

		$this->assertSame($expected, $exception->getMessage());
		$this->assertSame($errors, $exception->getErrors());
	}//end testTheErrorsJoinBehindThePrefix()

	/**
	 * With no errors the sentence is the prefix alone, trailing space and all.
	 *
	 * @param class-string $class  The refusal.
	 * @param string       $prefix Its prefix.
	 *
	 * @return void
	 */
	#[DataProvider('declarationRefusals')]
	public function testNoErrorsLeaveThePrefixAlone(string $class, string $prefix, bool $coded): void {
		$this->assertSame($prefix, (new $class([]))->getMessage());
	}//end testNoErrorsLeaveThePrefixAlone()

	/**
	 * The uncoded refusals read a missing message as empty instead of failing.
	 *
	 * @return void
	 */
	public function testAnUncodedRefusalToleratesAMissingMessage(): void {
		$this->assertSame('Invalid relation declaration:  Second.', (new RelationDeclarationException([['code' => 'x'], ['message' => 'Second.']]))->getMessage());
		$this->assertSame('Invalid reversibility declaration: ', (new ReversibilityDeclarationException([[]]))->getMessage());
	}//end testAnUncodedRefusalToleratesAMissingMessage()

	/**
	 * A portal-subject refusal keeps its code apart from its sentence.
	 *
	 * @return void
	 */
	public function testAPortalSubjectRefusalKeepsItsCode(): void {
		$exception = new PortalSubjectException(PortalSubjectException::CODE_EXPIRED, 'Your session expired; sign in again.');

		$this->assertSame('portal-subject-expired', $exception->refusal());
		$this->assertSame('Your session expired; sign in again.', $exception->getMessage());
	}//end testAPortalSubjectRefusalKeepsItsCode()

	/**
	 * A consistency check that would write names the probe that would.
	 *
	 * @return void
	 */
	public function testAWritingConsistencyCheckNamesItsProbe(): void {
		$exception = new ConsistencyCheckWouldWriteException('The check would write to oc_openregister_objects.', 'orphaned-files');

		$this->assertSame('orphaned-files', $exception->getProbe());
		$this->assertSame('The check would write to oc_openregister_objects.', $exception->getMessage());
	}//end testAWritingConsistencyCheckNamesItsProbe()

	/**
	 * Every resolver refusal names the app and config key it came from.
	 *
	 * @return void
	 */
	public function testAResolverRefusalNamesAppAndConfigKey(): void {
		$exception = new PropertyNotFoundException(new ResolverConfigKey('pipelinq', 'lead_schema'), 'naam', 'lead');

		$this->assertInstanceOf(ResolverConfigException::class, $exception);
		$this->assertSame('pipelinq', $exception->getAppId());
		$this->assertSame('lead_schema', $exception->getConfigKey());
	}//end testAResolverRefusalNamesAppAndConfigKey()
}//end class
