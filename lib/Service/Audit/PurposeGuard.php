<?php

/**
 * Binds a read of personal data to a declared, administered purpose.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
use OCA\OpenRegister\Db\AuditTrail\PurposeRefusal;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Exception\PurposeRefusedException;

/**
 * Decides whether a read needs a purpose, and refuses the ones that do not
 * carry one.
 *
 * The declaration lives on the schema, with the register as the fallback, in
 * the same shape and the same place as `x-openregister-processing-activity`
 * already uses. That is deliberate: the two annotations answer the two halves
 * of the same question, and an administrator who has found one has found the
 * other.
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */
class PurposeGuard implements PurposeGuardInterface {
	/**
	 * The schema and register annotation that turns doelbinding on.
	 *
	 * @var string
	 */
	public const ANNOTATION = 'x-openregister-purpose-required';

	/**
	 * Constructor.
	 *
	 * @param PurposeRegistry        $registry The administered purpose list.
	 * @param PurposeContext         $context  The purpose this request declared.
	 * @param AuditRecorderInterface $audit    Records the refusal.
	 * @param LoggerInterface        $logger   PSR-3 logger.
	 */
	public function __construct(
		private readonly PurposeRegistry $registry,
		private readonly PurposeContext $context,
		private readonly AuditRecorderInterface $audit,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a read of this schema has to name a purpose.
	 *
	 * BOTH halves are required: the schema (or its register) asks for
	 * doelbinding, AND the instance administers at least one purpose. The
	 * second half is not a loophole, it is the only way the first half can be
	 * satisfiable — an annotation with an empty purpose list would refuse every
	 * read of that schema with no value a caller could possibly name. It is
	 * logged as a warning so the gap is visible rather than silently permissive.
	 *
	 * @param Register|null $register The register being read.
	 * @param Schema|null   $schema   The schema being read.
	 *
	 * @return bool True when the read must name a purpose.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function isRequired(?Register $register, ?Schema $schema): bool {
		if ($this->annotated(register: $register, schema: $schema) === false) {
			return false;
		}

		if ($this->registry->hasAdministeredPurposes() === true) {
			return true;
		}

		$this->warnUnbound(register: $register, schema: $schema);

		return false;
	}//end isRequired()

	/**
	 * Warn that an annotated read runs unbound because the instance administers no purpose.
	 *
	 * @param Register|null $register The register read.
	 * @param Schema|null   $schema   The schema read.
	 *
	 * @return void
	 */
	private function warnUnbound(?Register $register, ?Schema $schema): void {
		$this->logger->warning(
			message: '[Doelbinding] A schema asks for a declared purpose and the instance administers none, '
				. 'so the read runs unbound. Administer a purpose to close this.',
			context: [
				'schema' => $schema?->getId(),
				'register' => $register?->getId(),
			]
		);
	}//end warnUnbound()

	/**
	 * Enforce doelbinding on a read, and remember the purpose it ran under.
	 *
	 * Returns null when the read needs no purpose, which is every read on an
	 * instance that has not turned doelbinding on. That null is the
	 * backwards-compatibility promise, and it is the only path that existed
	 * before this change.
	 *
	 * @param Register|null $register The register being read.
	 * @param Schema|null   $schema   The schema being read.
	 *
	 * @return string|null The accepted purpose code, or null when none was needed.
	 *
	 * @throws PurposeRefusedException When a purpose is needed and none is usable.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function enforce(?Register $register, ?Schema $schema): ?string {
		if ($this->isRequired(register: $register, schema: $schema) === false) {
			return null;
		}

		try {
			return $this->acceptDeclared();
		} catch (PurposeRefusedException $refusal) {
			$this->recordRefusal(refusal: $refusal, scope: new PurposeReadScope(register: $register, schema: $schema));
			throw $refusal;
		}
	}//end enforce()

	/**
	 * Whether a read of this table may run, without recording a refusal.
	 *
	 * For a search that spans tables and leaves out the ones it may not read,
	 * rather than refusing the whole search.
	 *
	 * @param Register|null $register The register being read.
	 * @param Schema|null   $schema   The schema being read.
	 *
	 * @return bool True when no purpose is needed or the declared one is accepted.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function allows(?Register $register, ?Schema $schema): bool {
		if ($this->isRequired(register: $register, schema: $schema) === false) {
			return true;
		}

		try {
			$this->acceptDeclared();
		} catch (PurposeRefusedException $refusal) {
			return false;
		}

		return true;
	}//end allows()

	/**
	 * Accept the purpose this request declared, and remember it.
	 *
	 * @return string The accepted purpose code.
	 *
	 * @throws PurposeRefusedException When no usable purpose was declared.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function acceptDeclared(): string {
		$resolved = $this->registry->requirePurpose(code: $this->context->declared());
		$this->context->accept(purpose: $resolved['purpose'], activity: $resolved['activity']);

		return $resolved['purpose']->getCode();
	}//end acceptDeclared()

	/**
	 * Record the refusal on the trail.
	 *
	 * A refused read is the interesting event. "Who tried to read the BRP
	 * without naming a grondslag" is a question a functionaris
	 * gegevensbescherming asks, and a refusal that leaves no trace answers it
	 * with silence.
	 *
	 * Fail-soft: a refusal that cannot be recorded is still a refusal. The
	 * read does not become permitted because the bookkeeping failed.
	 *
	 * @param PurposeRefusedException $refusal The refusal to record.
	 * @param PurposeReadScope        $scope   The register and schema being read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function recordRefusal(PurposeRefusedException $refusal, PurposeReadScope $scope): void {
		try {
			$target = new AuditedObject(register: $scope->register?->getId(), schema: $scope->schema?->getId());
			$this->audit->recordPurposeRefusal(
				refusal: new PurposeRefusal(rule: $refusal->getRule(), purpose: $refusal->getPurpose(), target: $target)
			);
		} catch (Throwable $e) {
			$this->logUnrecordedRefusal(refusal: $refusal, error: $e);
		}
	}//end recordRefusal()

	/**
	 * Log a refusal that could not be recorded on the trail.
	 *
	 * @param PurposeRefusedException $refusal The refusal.
	 * @param Throwable               $error   Why recording it failed.
	 *
	 * @return void
	 */
	private function logUnrecordedRefusal(PurposeRefusedException $refusal, Throwable $error): void {
		$this->logger->error(
			message: '[Doelbinding] The refusal could not be recorded on the trail.',
			context: [
				'rule' => $refusal->getRule(),
				'error' => $error->getMessage(),
			]
		);
	}//end logUnrecordedRefusal()

	/**
	 * Whether the schema, or failing that its register, asks for doelbinding.
	 *
	 * @param Register|null $register The register being read.
	 * @param Schema|null   $schema   The schema being read.
	 *
	 * @return bool True when either carries the annotation.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function annotated(?Register $register, ?Schema $schema): bool {
		if ($schema !== null && $this->readsTrue(configuration: $schema->getConfiguration()) === true) {
			return true;
		}

		if ($register !== null && $this->readsTrue(configuration: $register->getConfiguration()) === true) {
			return true;
		}

		return false;
	}//end annotated()

	/**
	 * Read the annotation out of a configuration array.
	 *
	 * Accepts the boolean and the string forms. JSON configuration written by
	 * hand carries `"true"` as often as `true`, and an annotation that silently
	 * means nothing because somebody quoted it is the failure mode this whole
	 * change exists to prevent elsewhere.
	 *
	 * @param mixed $configuration The entity's configuration column.
	 *
	 * @return bool True when the annotation is present and affirmative.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function readsTrue(mixed $configuration): bool {
		if (is_array($configuration) === false) {
			return false;
		}

		return $this->isTruthy(value: ($configuration[self::ANNOTATION] ?? null));
	}//end readsTrue()

	/**
	 * Whether an annotation value reads as true: true, 1, or "true" / "1" / "yes" in any case.
	 *
	 * @param mixed $value The annotation value.
	 *
	 * @return bool True when it reads as true.
	 */
	private function isTruthy(mixed $value): bool {
		if (is_bool($value) === true) {
			return $value;
		}

		if (is_string($value) === true) {
			return in_array(strtolower(trim($value)), ['true', '1', 'yes'], true);
		}

		return $value === 1;
	}//end isTruthy()
}//end class
