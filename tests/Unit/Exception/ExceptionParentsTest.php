<?php

/**
 * The 66 exceptions that add nothing to their parent but a name, pinned to
 * the parent their callers catch them by, plus the vocabulary, pack,
 * validation and authorisation-rule details a bare subclass inherits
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

use OCA\OpenRegister\Exception\DraftAlreadyLeftException;
use OCA\OpenRegister\Exception\InvalidAuthorizationRuleException;
use OCA\OpenRegister\Exception\PackChangedException;
use OCA\OpenRegister\Exception\PropertyAlreadySetException;
use OCA\OpenRegister\Exception\RuleRefusedException;
use OCA\OpenRegister\Service\Schemas\PropertySourceException;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyException;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyException;
use OCA\OpenRegister\Service\Schemas\SemanticReferenceException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A controller answers 400 for an InvalidArgumentException and 500 for a
 * RuntimeException, and services catch a family by its parent, so moving a
 * bare exception to another parent changes what a caller answers. These
 * tests pin each one to the parent it has today.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ExceptionParentsTest extends TestCase {

	/**
	 * Every bare exception with the parent it extends directly.
	 *
	 * @return array<string, array{0: class-string<\Throwable>, 1: class-string<\Throwable>}>
	 */
	public static function bareExceptions(): array {
		return [
			'EvaluationException'                         => [\OCA\OpenRegister\Service\Calculation\EvaluationException::class, \RuntimeException::class],
			'CredentialAccessDeniedException'             => [\OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException::class, \RuntimeException::class],
			'OAuth2ClientNotConfiguredException'          => [\OCA\OpenRegister\Service\Credential\OAuth2ClientNotConfiguredException::class, \OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException::class],
			'OAuth2RegistrationFailedException'           => [\OCA\OpenRegister\Service\Credential\OAuth2RegistrationFailedException::class, \RuntimeException::class],
			'CredentialUpstreamException'                 => [\OCA\OpenRegister\Service\Credential\CredentialUpstreamException::class, \RuntimeException::class],
			'CredentialRelinkRequiredException'           => [\OCA\OpenRegister\Service\Credential\CredentialRelinkRequiredException::class, \OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException::class],
			'ForeignIdentifierConflictException'          => [\OCA\OpenRegister\Service\ForeignIdentifierConflictException::class, \RuntimeException::class],
			'DbalConnectionException'                     => [\OCA\OpenRegister\Service\Dbal\DbalConnectionException::class, \RuntimeException::class],
			'AnonymisationRefusedException'               => [\OCA\OpenRegister\Service\Archival\AnonymisationRefusedException::class, \RuntimeException::class],
			'ExampleSetException'                         => [\OCA\OpenRegister\Service\ExampleSet\ExampleSetException::class, \RuntimeException::class],
			'IdempotencyConflictException'                => [\OCA\OpenRegister\Service\Integration\IdempotencyConflictException::class, \RuntimeException::class],
			'ReindexRefusedException'                     => [\OCA\OpenRegister\Service\Operations\ReindexRefusedException::class, \InvalidArgumentException::class],
			'MatchLookupFailedException'                  => [\OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupFailedException::class, \RuntimeException::class],
			'ImportPreviewRefusedException'               => [\OCA\OpenRegister\Service\Import\ImportPreviewRefusedException::class, \RuntimeException::class],
			'ImportCancelledException'                    => [\OCA\OpenRegister\Service\Import\ImportCancelledException::class, \RuntimeException::class],
			'MaintenanceModeHeldException'                => [\OCA\OpenRegister\Middleware\MaintenanceModeHeldException::class, \Exception::class],
			'DuplicateDispatchException'                  => [\OCA\OpenRegister\Notifications\Db\DuplicateDispatchException::class, \RuntimeException::class],
			'TalkSendException'                           => [\OCA\OpenRegister\Notifications\Service\Notification\TalkSendException::class, \RuntimeException::class],
			'TimelinePermissionException'                 => [\OCA\OpenRegister\Notifications\Service\Timeline\TimelinePermissionException::class, \Exception::class],
			'TaskSubjectWriteRefusedException'            => [\OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException::class, \RuntimeException::class],
			'UploadPartSizeOutOfRangeException'           => [\OCA\OpenRegister\Exception\UploadPartSizeOutOfRangeException::class, \InvalidArgumentException::class],
			'SourcedObjectNotFoundException'              => [\OCA\OpenRegister\Exception\SourcedObjectNotFoundException::class, \RuntimeException::class],
			'FlowTimerStateException'                     => [\OCA\OpenRegister\Exception\FlowTimerStateException::class, \RuntimeException::class],
			'TaskListAccessDeniedException'               => [\OCA\OpenRegister\Exception\TaskListAccessDeniedException::class, \OCA\OpenRegister\Exception\TaskAccessDeniedException::class],
			'PackChangedException'                        => [\OCA\OpenRegister\Exception\PackChangedException::class, \OCA\OpenRegister\Exception\MigrationPackRefusedException::class],
			'ReadOnlyQueryException'                      => [\OCA\OpenRegister\Exception\ReadOnlyQueryException::class, \Exception::class],
			'AuthorizationUnresolvableException'          => [\OCA\OpenRegister\Exception\AuthorizationUnresolvableException::class, \Exception::class],
			'PortalPartyNotFoundException'                => [\OCA\OpenRegister\Exception\PortalPartyNotFoundException::class, \RuntimeException::class],
			'InvalidAuthorizationRuleException'           => [\OCA\OpenRegister\Exception\InvalidAuthorizationRuleException::class, \InvalidArgumentException::class],
			'UnknownPatternSetException'                  => [\OCA\OpenRegister\Exception\UnknownPatternSetException::class, \InvalidArgumentException::class],
			'CaseAccessDeniedException'                   => [\OCA\OpenRegister\Exception\CaseAccessDeniedException::class, \RuntimeException::class],
			'ObjectSourceQueryRefusedException'           => [\OCA\OpenRegister\Exception\ObjectSourceQueryRefusedException::class, \InvalidArgumentException::class],
			'RelatedRowFilterNotSupportedException'       => [\OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException::class, \InvalidArgumentException::class],
			'DraftAlreadyLeftException'                   => [\OCA\OpenRegister\Exception\DraftAlreadyLeftException::class, \OCA\OpenRegister\Exception\ValidationException::class],
			'ExplicitRevealQueryException'                => [\OCA\OpenRegister\Exception\ExplicitRevealQueryException::class, \InvalidArgumentException::class],
			'DecisionConflictException'                   => [\OCA\OpenRegister\Exception\DecisionConflictException::class, \RuntimeException::class],
			'ObjectFolderConflictException'               => [\OCA\OpenRegister\Exception\ObjectFolderConflictException::class, \Exception::class],
			'FlowTimerValidationException'                => [\OCA\OpenRegister\Exception\FlowTimerValidationException::class, \InvalidArgumentException::class],
			'ConfidenceThresholdOutOfRangeException'      => [\OCA\OpenRegister\Exception\ConfidenceThresholdOutOfRangeException::class, \InvalidArgumentException::class],
			'CaseTransitionException'                     => [\OCA\OpenRegister\Exception\CaseTransitionException::class, \RuntimeException::class],
			'CaseCascadeBoundException'                   => [\OCA\OpenRegister\Exception\CaseCascadeBoundException::class, \RuntimeException::class],
			'EmlParseException'                           => [\OCA\OpenRegister\Exception\EmlParseException::class, \Exception::class],
			'LifecycleProviderException'                  => [\OCA\OpenRegister\Exception\LifecycleProviderException::class, \RuntimeException::class],
			'FederatedShareNotDeliveredException'         => [\OCA\OpenRegister\Exception\FederatedShareNotDeliveredException::class, \RuntimeException::class],
			'CasePlanExistsException'                     => [\OCA\OpenRegister\Exception\CasePlanExistsException::class, \OCA\OpenRegister\Exception\CaseValidationException::class],
			'FieldDecryptionException'                    => [\OCA\OpenRegister\Exception\FieldDecryptionException::class, \Exception::class],
			'PropertyAlreadySetException'                 => [\OCA\OpenRegister\Exception\PropertyAlreadySetException::class, \OCA\OpenRegister\Exception\ValidationException::class],
			'TaskValidationException'                     => [\OCA\OpenRegister\Exception\TaskValidationException::class, \InvalidArgumentException::class],
			'RegistryLensException'                       => [\OCA\OpenRegister\Exception\RegistryLensException::class, \InvalidArgumentException::class],
			'NotImplementedException'                     => [\OCA\OpenRegister\Exception\NotImplementedException::class, \RuntimeException::class],
			'SchemaRunConcurrencyException'               => [\OCA\OpenRegister\Exception\SchemaRunConcurrencyException::class, \RuntimeException::class],
			'CaseValidationException'                     => [\OCA\OpenRegister\Exception\CaseValidationException::class, \InvalidArgumentException::class],
			'ObjectLookupFailedException'                 => [\OCA\OpenRegister\Exception\ObjectLookupFailedException::class, \RuntimeException::class],
			'CalendarDateKindException'                   => [\OCA\OpenRegister\Exception\CalendarDateKindException::class, \InvalidArgumentException::class],
			'TaskSubjectNotFoundException'                => [\OCA\OpenRegister\Exception\TaskSubjectNotFoundException::class, \RuntimeException::class],
			'SystemContextUnavailableException'           => [\OCA\OpenRegister\Exception\SystemContextUnavailableException::class, \RuntimeException::class],
			'TaskAccessDeniedException'                   => [\OCA\OpenRegister\Exception\TaskAccessDeniedException::class, \RuntimeException::class],
			'TaskSeparationOfDutiesException'             => [\OCA\OpenRegister\Exception\TaskSeparationOfDutiesException::class, \RuntimeException::class],
			'NoTabularResultException'                    => [\OCA\OpenRegister\Exception\NoTabularResultException::class, \Exception::class],
			'LifecycleSubjectNotFoundException'           => [\OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException::class, \RuntimeException::class],
			'ActionParameterTypeException'                => [\OCA\OpenRegister\Exception\ActionParameterTypeException::class, \InvalidArgumentException::class],
			'PersonRegisterPurposeMissingException'       => [\OCA\OpenRegister\Exception\PersonRegisterPurposeMissingException::class, \InvalidArgumentException::class],
			'CorrectionRefusedException'                  => [\OCA\OpenRegister\Exception\CorrectionRefusedException::class, \Exception::class],
			'UnknownMaskFormException'                    => [\OCA\OpenRegister\Exception\UnknownMaskFormException::class, \InvalidArgumentException::class],
			'ScheduleValidationException'                 => [\OCA\OpenRegister\AppHost\Scheduling\ScheduleValidationException::class, \Exception::class],
			'ObservabilityValidationException'            => [\OCA\OpenRegister\AppHost\Observability\ObservabilityValidationException::class, \InvalidArgumentException::class],
		];
	}//end bareExceptions()

	/**
	 * Each extends exactly the parent it is pinned to.
	 *
	 * @param class-string<\Throwable> $class  The exception.
	 * @param class-string<\Throwable> $parent The parent it extends.
	 *
	 * @return void
	 */
	#[DataProvider('bareExceptions')]
	public function testABareExceptionExtendsItsParent(string $class, string $parent): void {
		$this->assertSame($parent, get_parent_class($class));
	}//end testABareExceptionExtendsItsParent()

	/**
	 * Each passes the message, code and cause it is built with on unchanged.
	 *
	 * @param class-string<\Throwable> $class The exception.
	 *
	 * @return void
	 */
	#[DataProvider('bareExceptions')]
	public function testABareExceptionPassesMessageCodeAndCauseOn(string $class, string $parent): void {
		$cause     = new RuntimeException('cause');
		$exception = new $class('Something was refused.', 12, $cause);

		$this->assertSame('Something was refused.', $exception->getMessage());
		$this->assertSame(12, $exception->getCode());
		$this->assertSame($cause, $exception->getPrevious());
	}//end testABareExceptionPassesMessageCodeAndCauseOn()

	/**
	 * The three bare vocabulary refusals keep the error list they are given,
	 * and carry none without one.
	 *
	 * @return void
	 */
	public function testTheBareVocabularyRefusalsKeepTheirErrors(): void {
		$errors = [['code' => 'x', 'key' => 'y', 'path' => 'z', 'message' => 'Broken.']];
		foreach ([ScopedPropertyException::class, SemanticReferenceException::class, PropertySourceException::class] as $class) {
			$this->assertSame(PropertyVocabularyException::class, get_parent_class($class));
			$this->assertSame($errors, (new $class('Broken.', $errors))->getErrors());
			$this->assertSame([], (new $class('Broken.'))->getErrors());
		}
	}//end testTheBareVocabularyRefusalsKeepTheirErrors()

	/**
	 * A changed pack has no itemised reasons, and the bare validation
	 * refusals carry no validator errors unless given.
	 *
	 * @return void
	 */
	public function testInheritedDetailsDefaultToEmpty(): void {
		$this->assertSame([], (new PackChangedException('The pack changed.'))->getErrors());
		$this->assertNull((new DraftAlreadyLeftException('Left.'))->getErrors());
		$this->assertNull((new PropertyAlreadySetException('Set.'))->getErrors());
	}//end testInheritedDetailsDefaultToEmpty()

	/**
	 * An invalid authorisation rule is answered with 400.
	 *
	 * @return void
	 */
	public function testAnInvalidAuthorisationRuleIsA400(): void {
		$this->assertSame(400, InvalidAuthorizationRuleException::HTTP_STATUS);
	}//end testAnInvalidAuthorisationRuleIsA400()
	/**
	 * The abstract rule refusal answers 403 by default, and its body puts the
	 * subclass's labels first, then rule and message, then the context.
	 *
	 * @return void
	 */
	public function testARuleRefusalDefaultsTo403AndOrdersItsBody(): void {
		$refusal = new class('rule-x', 'Not allowed.', context: ['object' => 'o-1']) extends RuleRefusedException {
			/**
			 * The labels this refusal publishes.
			 *
			 * @return array<string, string> The labels.
			 */
			protected function responseLabels(): array {
				return ['error' => 'X_REFUSED'];
			}//end responseLabels()
		};

		$this->assertSame(403, $refusal->getStatusCode());
		$this->assertSame(403, $refusal->getCode());
		$this->assertSame('rule-x', $refusal->getRule());
		$this->assertSame(
			['error' => 'X_REFUSED', 'rule' => 'rule-x', 'message' => 'Not allowed.', 'object' => 'o-1'],
			$refusal->toResponseBody()
		);
	}//end testARuleRefusalDefaultsTo403AndOrdersItsBody()
}//end class
