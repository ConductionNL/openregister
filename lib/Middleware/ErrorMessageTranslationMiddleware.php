<?php

/**
 * Translates the message of an OpenRegister client-error response into the
 * caller's language.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Middleware;
use OCP\IL10N;
use Throwable;

/**
 * Services and listeners refuse a request with an English exception message
 * that a controller hands to the caller as `message` or `error` (openregister#1904).
 * This middleware passes those members of a 4xx JSON response through the
 * app's backend catalogue (`l10n/<lang>.json`), so a Dutch caller reads Dutch.
 *
 * A message the catalogue does not hold stays as it is, so an untranslated
 * refusal reads exactly as before. A message with a `%` is never handed to t()
 * as a key: it was built with sprintf, and t() would run it through vsprintf.
 * A refusal with a value concatenated in matches one of TEMPLATES and is
 * translated with that value as the template's `%s`. Registered right after the problem-details renderer, so
 * (afterController running in reverse order) it acts just before that renderer
 * copies the message into `detail`.
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */
class ErrorMessageTranslationMiddleware extends Middleware {

	/**
	 * The response members that carry a sentence for the caller.
	 *
	 * @var list<string>
	 */
	private const MESSAGE_MEMBERS = ['message', 'error', 'detail'];

	/**
	 * Refusals thrown with values spliced into a fixed sentence. Each is a
	 * catalogue key whose `%s` stand where the values were concatenated in, in
	 * order; a message that matches one is translated with the values it carried.
	 * A sentence built with `%d` is listed with `%s`, which matches the digits.
	 *
	 * @var array<int, string>
	 */
	public const TEMPLATES = [
		'Schema "%s" does not offer emergency access',
		'Party "%s" cannot be its own parent',
		'A draft key is lower-case letters and digits joined by single hyphens, at most %s characters.',
		'Object "%s" is not a party: its schema declares no party model',
		'The conversation with UUID %s does not exist',
		'The agent with UUID %s does not exist',
		'You do not hold the special right %s in this organisation',
		'Calendar %s not found for user',
		'Object with id %s not found',
		'Object with id %s is deleted',
		'No such flow: %s',
		'No such node: %s',
		'No schema %s',
		'No decision table: %s',
		'No engaged halt %s',
		'Migration pack "%s" not found',
		'Destruction list is not in reviewable status: %s',
		'Object "%s" is not a party',
		'Unknown setup action: %s',
		'Unknown translation provider: %s',
		'User does not have permission to bulk-write objects on schema %s',
		'File upload error: %s',
		'Parameter `%s` must be a string',
		'Parameter `%s` must be an array',
		'Only a previewed job can be committed. This one is %s.',
		'Only a finished run can be retried; this one is %s.',
		'No API version "%s" is declared on this instance.',
		'Malformed counts entry at index %s: register and schema are required scalars and filter must be an object',
		'Unknown capability: %s',
		'You do not have the "%s" right.',
		'Identifier "%s" matches more than one object in this register and schema',
		'Manifest not found for app "%s".',
		'"%s" resolves to no account you may ask.',
		'The schema has no property "%s"',
		'source "%s" is not valid for this channel',
		'"%s" follows no bundle',
		'No register named "%s".',
		'Action "%s" is not offered on a selection.',
		'Register "%s" not found.',
		'API version %s has been withdrawn. Use version %s.',
		'Preview year must be between %s and %s.',
		'You may not perform "%s" on this object.',
		"'%s' does not name a schema to read options from.",
		'No transition allows moving "%s" from "%s" to "%s".',
		'You are not authorized to perform transition "%s" on "%s".',
		'Lifecycle field "%s" must be a non-empty string.',
		'A new object starts in "%s"; "%s" cannot be set when it is created.',
		'"%s" is a generated identifier and cannot be changed. It was issued as "%s".',
		'A change to this record is already waiting for approval (%s).',
		'Approval chain "%s" declares a change gate that is not usable.',
		'Object %s not found',
		'Register not found: %s',
		'Object "%s" has no registry subscription.',
		'Status "%s" is not one an object can be given here.',
		'No external row matches id %s',
		'Object %s has no case plan.',
		'Approval chain "%s" is declared but not provisioned.',
		'Field "%s" cannot be written in state "%s".',
		'Missing required parameter: %s',
		'No such user: %s',
		'No such group: %s',
		'Tag not found: %s',
		'Schema not found with ID: %s',
		'Unknown assignee: %s',
		'This object already has a draft with the key "%s".',
		'View is not a kanban view (viewType is "%s")',
		'View is not a calendar view (viewType is "%s")',
		'The filter on %s has an exact value and a range',
		'No organisation "%s" exists to halt.',
		'No backend is called "%s".',
		'NocoDB has no base "%s" this token can read.',
		'NocoDB refused the token for base "%s".',
		'The NocoDB base "%s" holds no tables.',
		'NocoDB at %s could not be reached.',
		'The import run "%s" a retry names does not exist.',
		'The source format could not be determined from "%s". Pass format as one of: %s.',
		'Register "%s" was not found.',
		'Schema "%s" was not found.',
		'Column mapping "%s" maps onto a property the schema does not have: %s.',
		'Column mapping "%s" maps onto properties the schema does not have: %s.',
		'Column mapping "%s" was not found.',
		'The NocoDB base "%s" holds more than %s rows; import it from its export instead.',
		'NocoDB answered %s while the base "%s" was read.',
		'The Baserow database "%s" holds no tables.',
		'The Baserow export "%s" cannot be read.',
		'The Baserow export holds %s databases (%s); export the one base to import.',
		'Unknown source format "%s". Use one of: %s.',
		'The source file could not be read: %s',
		'Unknown action: %s',
		'Invalid share scope: %s',
		'Unknown verb: %s',
		'Invalid permissions: %s',
		'Unknown integration: %s',
		'Integration not available: %s',
		'Unknown agent: %s',
		'Version %s cannot succeed itself.',
		'The special right %s is never given to everybody',
		'Presentation %s must be a list of property names',
		'The deny of "%s" must be a list of principals',
		'The deny of "%s" names a principal that is not a name',
		'The base holds two tables named "%s".',
		'"%s" cannot be "%s" while "%s" is "%s". Allowed: %s.',
		'Required when %s',
		'Register or schema not found: %s',
		'Invalid method; expected one of: %s',
		'This object can still be restored until %s. Destroying it before then requires the window to be waived explicitly.',
		'Upload refused: archive member "%s" could not be scanned (%s)',
		'Upload refused: malware found in "%s" (%s)',
		'No %s token provided',
		'Invalid export format: %s',
		'Failed to import configuration: %s',
		'Unknown link kind: %s.',
		'direction must be one of: %s',
		'Failed to export register: %s',
		'Failed to generate import template: %s',
		'URL is not allowed: %s',
		'The view cannot be shared this way: %s',
		'You may not change these fields on this view: %s',
		'Failed to do a GET api-call on url: %s %s',
		'Cannot delete schema: %s objects are still attached.',
		'Field not editable: %s',
		'Invalid capacity: must be one of %s',
		'Invalid decision: must be one of %s',
		'The uuid of a new object is written in lower case: use "%s".',
		'A file with name "%s" already exists for this object',
		'Cannot remove this schema: magic table %s holds rows of a register that no longer exists, '
			.'so they cannot be checked for a freeze, an archive or a lock.',
		'The selectielijst category "%s" matches no selectielijst row.',
		'The selectielijst category in "%s" must be text.',
		'File is locked by %s',
		'Object is locked by %s',
		'Only a job that has stopped can be undone. This one is %s. Cancel it first, then undo what it managed to write.',
		'The action %s is not reversible, so this job recorded nothing to go back to. Nothing was undone.',
		'This job is already being undone by job %s. Read that one rather than starting a second reversal over the same objects.',
		'Only a running job can be paused. This one is %s.',
		'Only a paused job can be resumed. This one is %s.',
		'Only a job that has stopped can be retried. This one is %s.',
		'This instance allows at most %s objects in one bulk job, and this selection holds %s. '
			.'Narrow the selection, or ask an administrator to raise the ceiling.',
		'This instance stores at most %s bytes of undo data per bulk job, and this one would store more. '
			.'Narrow the selection, write fewer properties, or ask an administrator to raise the ceiling.',
		'The action %s can be undone for %s seconds after it runs, and that window closed on %s.',
		'The action %s cannot be committed without a written reason. Nothing was modified.',
		'The action %s refuses a selection spanning more than one schema version. This selection holds %s.',
		'This selection holds more than %s objects, the most one reindex may take. Rebuild the whole index instead.',
		'Property not owned by the registry: %s',
		"'_registry' does not know '%s'; it takes 'state' and 'updatedBefore'.",
		"'_registry[state]' takes %s.",
		"'_element[%s]' must name the fields one of its elements carries.",
		"'_element' block %s must name the fields one element carries.",
		'A cron expression has five space-separated fields (minute hour day month weekday); "%s" has %s.',
		'A schedule trigger\'s timezone must be a timezone identifier like "Europe/Amsterdam"; "%s" is not one.',
		'A webhook response may not set the "%s" header.',
		'Cannot verify that "%s" may schedule runs as "%s": the delegation store is unavailable. The trigger has not been saved.',
		'The calendar trigger\'s "dateProperty" names "%s", which is not a date. It accepts a property with the format %s.',
		'The calendar trigger\'s "offset" must be an ISO 8601 duration such as "-P30D" or "P1W"; "%s" is not.',
		'The calendar trigger\'s "runAs" names "%s", which is not an existing user account.',
		'The calendar trigger\'s schema "%s" cannot be found.',
		'The incoming-webhook trigger\'s "authentication" is "%s"; it must be one of %s.',
		'The incoming-webhook trigger\'s "runAs" names "%s", which is not an existing user account.',
		'The schedule trigger\'s "runAs" names "%s", which is not an existing user account. '
			.'A run that cannot resolve its acting identity is refused rather than started.',
		'The schema "%s" has no property "%s".',
		'The webhook trigger "%s" declares a response, but the flow runs asynchronously, so the caller would never receive it. '
			.'Set the flow\'s execution mode to "sync", or remove the response.',
		'"%s" filters %s only; this trigger names "%s".',
		'"%s" holds only non-blank names.',
		'"%s" must be a non-empty list of names. Leave it out to match every value.',
		'A "transition" filter has no "%s" list; it holds: %s.',
		'An object trigger must name an "event" — one of: %s',
		'An object trigger must name one "%s". A trigger with no %s either matches nothing and never fires, or matches everything — and both are silent.',
		'Unknown trigger event "%s". The engine fires: %s.',
		'Invalid chartType — expected one of: %s',
		'Invalid visibility — expected one of: %s',
		"'%s' is not a feed scope: use %s.",
		"Verb '%s' denied: no acting identity.",
		"Verb '%s' denied: role '%s' cannot be resolved because no group backend is available.",
		"Verb '%s' denied: role '%s' does not resolve to any group.",
		"Verb '%s' denied: the caller holds none of the item's authorizations.",
		"Verb '%s' denied: no authorization is declared for this item or its plan, so only an administrator may perform it.",
		"Item key '%s' already exists in this plan.",
		"Result '%s' is not in the case's allowed set [%s].",
		"The case cannot finish while required item '%s' is '%s'.",
		"Plan item '%s' was moved concurrently out of '%s'; this transition was not applied.",
		"'%s' is not a plan-item state.",
		"No stage '%s' exists in this plan.",
		"'%s' is not a stage; an ad-hoc item is attached to a stage or to the plan root.",
		"Plan item '%s' is not enableable: it must be discretionary, available, under an active parent, with its entry criteria satisfied.",
		"Stage '%s' is not active; an ad-hoc item is attached to a live stage.",
		"'%s' exists as a %s on this object; it cannot be ensured as a %s.",
		"'%s' (%s) cannot carry state '%s'; its lifecycle reaches %s.",
		"The plan on this object is anchored to register %s schema %s, not register %s schema %s.",
		"'%s' is not a date: %s",
		"%s ('%s') has type '%s'; expected one of %s.",
		"'%s' is a milestone and cannot be discretionary: a milestone is never enabled.",
		"'%s' is a %s and cannot contain children; only a stage nests.",
		"'%s' is a %s and cannot bind a flow; only a stage or a process task is realised by a run.",
		"'%s' is a process task and names no flow; a process task without a flow would be work nobody does.",
		"'%s'.children must be a list.",
		"'%s' binds a flow and cannot also contain children.",
		"%s must be an object.",
		"%s needs a `key` of letters, digits, `_`, `.` or `-` (max 128).",
		"%s repeats item key '%s'; keys are unique within a plan.",
		"'%s'.repetition must be {\"max\": N} with N >= 1.",
		"%s must be a list of group ids, `user:<uid>` or `role:<name>` entries.",
		"%s criteria must be a list of sentries.",
		"%s has an if-part that is not a valid expression.",
		"%s must be an object with an on-part and/or an if-part.",
		"%s has neither an on-part nor an if-part.",
		"%s has an on-part without an event.",
		"%s names plan-item event '%s' without naming the item.",
		"%s names event '%s', which is not in the event catalog.",
		"%s names item '%s', which the definition does not declare.",
		"%s has from-state '%s' and to-state '%s'; both must be plan-item states.",
		"%s has an unreadable moment; `at` must be an ISO 8601 date-time.",
		"'%s' is not an app id; a system caller names its app in lower case letters, digits and `_`.",
		'Case-plan evaluation of object %s did not settle within %s passes (MAX_CASCADE_DEPTH); '
			.'the plan was rolled back to its state before evaluation.',
		'_cursor pages by UUID and cannot be combined with %s',
		'"%s" is referenced from more than %s places. Merge it with a bulk job instead.',
		'This merge touches properties you may not read: %s.',
		'A decision must name "from" or "into"; these did not: %s.',
		'The decision map names properties this merge does not offer: %s.',
		'The decision map omits properties this merge offers: %s.',
		'Object "%s" was not found.',
		'This flow already belongs to "%s". Adoption is not a takeover.',
		'Only "%s" or an administrator may answer a request to act as them; "%s" may not.',
		'Only "%s" or an administrator may withdraw a grant over them.',
		'no draft set "%s"',
		'draft set "%s" holds no pending value to approve',
		'this instance requires an approver other than the author, and "%s" wrote this set',
		'No installed app offers the seed "%s".',
		'deployment "%s" changed no value, so there is nothing to restore',
		'no deployment "%s"',
		'draft set "%s" would change nothing',
		'"%s" already follows the bundle "%s"; unbind it before binding it to "%s"',
		'this instance requires an approver other than the author, and "%s" is both',
		'Schema not found: %s',
		"Invalid linked entity type '%s'. Valid types: %s",
		'This import is in state "%s". Only a completed preview can be committed.',
		'Run #%s has already been rolled back.',
		'An active run (#%s) already exists for schema %s.',
		'An object with identifier "%s" already exists.',
		"This object matches %s existing object(s) on the schema's duplicate rules and cannot be created.",
		'The identifier "%s" is held by a deleted object. Restore it, or destroy it from the trash to free the identifier; '
			.'a claim that must be taken again is deleted with permanent: true.',
		'No importer registered for dialect "%s". Available: %s.',
		\OCA\OpenRegister\Exception\SchemaImportException::UNKNOWN_REFERENCE_TEMPLATE,
		\OCA\OpenRegister\Exception\SchemaImportException::UNDETECTABLE_DIALECT_TEMPLATE,
		'changeNotice may be at most %s characters.',
		'%s must be a whole number from %s to %s.',
		'Schema "%s" does not declare x-openregister-lifecycle.',
		'Transition "%s" is not declared on this schema.',
		'Transition "%s" is not allowed from current state "%s".',
		'Transition "%s" is not allowed from the current state.',
		'You do not have permission to transition object "%s".',
		'You do not have permission to read object "%s".',
		'Transition "%s" does not accept input field(s): %s.',
		'Transition "%s" is missing required input field(s): %s.',
		'Parameter "from" is too early: a window spans at most %s days.',
		'Parameter "%s" is not a date: %s',
		'Share entry %s is not an object.',
		'Share entry %s: id must be a non-empty name without commas.',
		'Share entry %s: type must be "user" or "group".',
		'Share entry %s: permission must be "read" or "run".',
		'More than one decision table has the key "%s" (%s); the key must name exactly one.',
		'A decision table with the key "%s" already exists; change the decision id or update that table.',
		'A user "%s" already exists.',
		'The user "%s" could not be created.',
		'The owner group "%s" does not exist.',
		'"%s" is not a generated identifier.',
		'The previous format is not usable: %s',
		'Schema %s has no property "%s".',
		'Unknown text search configuration for %s. Known: %s.',
		'The deny of "%s" must be a list of principals',
		'The deny of "%s" names a principal that is not a name',
		'The deny of "%s" reaches the owner through "%s": a record keeps the person who manages it. Deny the groups or accounts to keep out instead.',
		'What crosses must be a list of: %s',
		'Unknown part of an object to share; known parts are: %s',
		'Name a policy (move, copy or drop) for the schemas the transfer reaches: %s',
		'These objects belong to another organisation than the one the transfer leaves and cannot be moved; copy or drop them: %s',
		'The transfer reaches an object you may not read: %s',
		'Organisation not found: %s',
		'The policy for schema %s must be move, copy or drop',
		'Property "%s" is not a column of the external table.',
		'Property "%s" must be a scalar value.',
		'Composite-key inserts must supply every key column; "%s" is missing.',
		'The key needs a value for: %s.',
		'category must be "%s" or "%s"',
		'Trying a code step needs the right %s.',
		'items must be a list of at most %s objects.',
		'classification must be one of: %s.',
		'A "reference" identifying the %s type/objecttype to import is required.',
		'counts must be a list of at most %s inbox queries',
		'status must be one of: %s',
		'durationMinutes must be a whole number from %s to %s',
		"File at %s contains script shebang. Script files are blocked for security reasons.",
		"File at %s contains PHP code. PHP files are blocked for security reasons.",
		"File at %s has invalid type '%s'. Allowed types: %s",
		"File at %s exceeds maximum size (%s bytes). File size: %s bytes",
		'File at %s is an executable file (.%s). Executable files are blocked for security reasons. '
			. 'Allowed formats: documents, images, archives, data files.',
		"File at %s has executable MIME type '%s'. Executable files are blocked for security reasons.",
		"File at %s contains executable code (%s). Executable files are blocked for security reasons.",
		"File property '%s' only accepts files in the object's folder",
		"Property '%s' is configured as array but received non-array value",
		"Unsupported file input type for property '%s'",
		"File object for property '%s' has no downloadable URL",
		'Unable to fetch file from URL: %s',
		"Failed to read uploaded file for field '%s'",
		\OCA\OpenRegister\Exception\ObjectStateWriteException::ARCHIVED_TEMPLATE,
		\OCA\OpenRegister\Exception\ObjectStateWriteException::FROZEN_ON_STATE_TEMPLATE,
		\OCA\OpenRegister\Exception\ObjectStateWriteException::FROZEN_TEMPLATE,
		...self::LOCATED_TEMPLATES,
	];

	/**
	 * Refusals of the schema authorization validator. Each unquoted `%s` but a
	 * trailing list carries a location built from LOCATIONS (`action 'read' in
	 * property 'title'`), which is translated too, so the sentence reads in one
	 * language. A quoted `'%s'` is a name (action, property, role, operator) and
	 * stays as written.
	 *
	 * @var list<string>
	 */
	public const LOCATED_TEMPLATES = [
		"Invalid authorization action '%s' in %s. Must be one of: %s",
		'Authorization rules for %s must be an array',
		"Authorization for property '%s' must be an array",
		'Authorization rule for %s must be a string or conditional object',
		'Group ID in authorization for %s must be a non-empty string',
		"Conditional authorization 'match' for %s must be an array",
		"Conditional authorization rule for %s must have a 'group' key",
		"Conditional authorization 'group' for %s must be a non-empty string",
		"Authorization 'crossOrganisation' for %s must be true or false; set it to true only on a rule that may read other organisations' rows",
		"Authorization match for %s needs a list as the '%s' operand",
		"Authorization match for %s needs an object naming 'schema' and 'property' as the '\$memberOf' operand",
		"Authorization match for %s uses the unsupported operator '%s'; supported are %s",
		"Authorization flag '%s' in %s must be a boolean",
		"Authorization 'roles' in %s must be a map of role name to group ids",
		"Authorization 'roles' in %s names a role with no name",
		"Role '%s' in %s must list at least one group id",
		"Role '%s' in %s lists a group id that is not a non-empty string",
		'Authorization scope in %s must be one of: %s',
		'Authorization key \'onUndecidable\' in %s must be "closed" or "open"',
		'Authorization key \'reveal\' in %s must be "explicit"',
	];

	/**
	 * The locations the authorization validator splices into its refusals, most
	 * specific first. The bare location `schema` is a catalogue key of its own.
	 *
	 * @var list<string>
	 */
	public const LOCATIONS = [
		"%s, property '%s'",
		"action '%s' in %s",
		"property '%s'",
	];

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The app's translator for the current request.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Translate the message members of a client-error JSON response.
	 *
	 * @param mixed    $controller The controller that ran.
	 * @param string   $methodName The method that ran.
	 * @param Response $response   The response.
	 *
	 * @return Response The same response, its messages translated where the catalogue knows them.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The Middleware contract fixes this signature.
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
	 */
	#[\Override]
	public function afterController($controller, $methodName, Response $response): Response {
		if ($response instanceof JSONResponse === false || self::isClientError(status: $response->getStatus()) === false) {
			return $response;
		}

		$data = $response->getData();
		if (is_array($data) === false) {
			return $response;
		}

		$translated = $this->translatedBody(data: $data);
		if ($translated !== $data) {
			$response->setData($translated);
		}

		return $response;
	}//end afterController()

	/**
	 * Whether a status is a client error (4xx).
	 *
	 * @param int $status The HTTP status.
	 *
	 * @return bool
	 */
	private static function isClientError(int $status): bool {
		return $status >= 400 && $status < 500;
	}//end isClientError()

	/**
	 * A refusal body with its message members and findings in the caller's language.
	 *
	 * @param array<mixed> $data The response body.
	 *
	 * @return array<mixed> The body, translated where the catalogue knows it.
	 */
	private function translatedBody(array $data): array {
		$original = $data;
		if (is_array($data['errors'] ?? null) === true) {
			$data['errors'] = $this->translatedFindings(errors: $data['errors']);
		}

		$data = $this->translatedFinding(finding: $data);

		return $this->withRebuiltSummary(data: $data, original: $original);
	}//end translatedBody()

	/**
	 * The body with a guard's joined summary rebuilt from its translated findings,
	 * wherever the original body carried that exact summary.
	 *
	 * @param array<mixed> $data     The translated body.
	 * @param array<mixed> $original The body as the controller returned it.
	 *
	 * @return array<mixed>
	 */
	private function withRebuiltSummary(array $data, array $original): array {
		$summary = $this->summaryOf(errors: ($original['errors'] ?? null));
		if ($summary === null) {
			return $data;
		}

		return $this->withSummaryReplaced(
			data: $data,
			swap: ['original' => $original, 'summary' => $summary, 'rebuilt' => $this->summaryOf(errors: ($data['errors'] ?? null))]
		);
	}//end withRebuiltSummary()

	/**
	 * The body with every message member that carried the original summary set to the rebuilt one,
	 * at the top level and inside `errors`.
	 *
	 * @param array<mixed>                                                      $data The translated body.
	 * @param array{original: array<mixed>, summary: string, rebuilt: ?string} $swap The body as the controller returned it,
	 *                                                                              the original joined summary and the summary
	 *                                                                              rebuilt from the translated findings.
	 *
	 * @return array<mixed>
	 */
	private function withSummaryReplaced(array $data, array $swap): array {
		['original' => $original, 'summary' => $summary, 'rebuilt' => $rebuilt] = $swap;
		foreach (self::MESSAGE_MEMBERS as $member) {
			if (($original[$member] ?? null) === $summary) {
				$data[$member] = $rebuilt;
			}

			if (($original['errors'][$member] ?? null) === $summary) {
				$data['errors'][$member] = $rebuilt;
			}
		}

		return $data;
	}//end withSummaryReplaced()

	/**
	 * The `errors` member with its findings' sentences in the caller's language, one level deep.
	 *
	 * A finding (`{property, code, message}`) has its message members translated.
	 * A plain string under any other key than a message member (a guard's
	 * `property => sentence` map) is translated only when it matches one of
	 * TEMPLATES, so a property name, code or uuid is never looked up as a key.
	 *
	 * @param array<mixed> $errors The errors member.
	 *
	 * @return array<mixed> The errors, their sentences translated where the catalogue knows them.
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-finding-inside-errors-answers-in-the-callers-language-too-req-i18n-be-003
	 */
	private function translatedFindings(array $errors): array {
		foreach ($errors as $key => $entry) {
			$errors[$key] = $this->translatedEntry(key: $key, entry: $entry);
		}

		return $errors;
	}//end translatedFindings()

	/**
	 * One entry of the errors member in the caller's language; anything but a list or sentence stays.
	 *
	 * @param int|string $key   The entry's key.
	 * @param mixed      $entry The entry.
	 *
	 * @return mixed
	 */
	private function translatedEntry(int|string $key, mixed $entry): mixed {
		if (is_array($entry) === true) {
			return $this->translatedArrayEntry(key: $key, entry: $entry);
		}

		if (is_string($entry) === true) {
			return $this->translatedSentence(key: $key, sentence: $entry);
		}

		return $entry;
	}//end translatedEntry()

	/**
	 * A nested findings list (a hook refusal's errors.errors[]) or one finding, translated.
	 *
	 * @param int|string   $key   The entry's key.
	 * @param array<mixed> $entry The entry.
	 *
	 * @return array<mixed>
	 */
	private function translatedArrayEntry(int|string $key, array $entry): array {
		if ($key === 'errors' && array_is_list($entry) === true) {
			// A hook refusal carries its findings one level further down (errors.errors[]).
			return $this->translatedFindings(errors: $entry);
		}

		return $this->translatedFinding(finding: $entry);
	}//end translatedArrayEntry()

	/**
	 * A plain sentence in the errors member: a message member is looked up, any
	 * other key (a property map) only when the sentence matches one of TEMPLATES.
	 *
	 * @param int|string $key      The entry's key.
	 * @param string     $sentence The sentence.
	 *
	 * @return string
	 */
	private function translatedSentence(int|string $key, string $sentence): string {
		if (in_array($key, self::MESSAGE_MEMBERS, true) === true) {
			if (self::isMachineCode(member: (string)$key, value: $sentence) === true) {
				return $sentence;
			}

			return $this->translated(message: $sentence);
		}

		return $this->fromTemplateSafely(message: $sentence);
	}//end translatedSentence()

	/**
	 * One finding (`{property, code, message}`) with its message members in the caller's language.
	 *
	 * @param array<mixed> $finding The finding.
	 *
	 * @return array<mixed>
	 */
	private function translatedFinding(array $finding): array {
		foreach (self::MESSAGE_MEMBERS as $member) {
			if (is_string($finding[$member] ?? null) === true && self::isMachineCode(member: $member, value: $finding[$member]) === false) {
				$finding[$member] = $this->translated(message: $finding[$member]);
			}
		}

		return $finding;
	}//end translatedFinding()

	/**
	 * Whether an `error` member carries a machine code (`unknown`, `four-eyes`, `not-locked`) rather than a sentence.
	 *
	 * A code is what a client branches on, so it stays as written even when the catalogue happens to hold the same
	 * word: DeploymentRefusedException answers `{"error": "unknown", "message": "..."}`, and translating the code
	 * turned a Dutch caller's 404 into `{"error": "onbekend"}` (#1904).
	 *
	 * @param string $member The message member.
	 * @param string $value  Its value.
	 *
	 * @return bool True for an all-lower-case code in `error`.
	 */
	private static function isMachineCode(string $member, string $value): bool {
		return $member === 'error' && preg_match('/^[a-z0-9]+(?:[_-][a-z0-9]+)*$/', $value) === 1;
	}//end isMachineCode()

	/**
	 * The summary a guard joins from its findings ("property: message." each, space-separated), or null.
	 *
	 * The findings are the errors member itself when it is a list, else its own
	 * `errors` list (a hook refusal). Null when there are none or one lacks a
	 * string property or message, so no other sentence is ever rebuilt.
	 *
	 * @param mixed $errors The errors member.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-finding-inside-errors-answers-in-the-callers-language-too-req-i18n-be-003
	 */
	private function summaryOf(mixed $errors): ?string {
		$findings = self::findingsOf(errors: $errors);
		if ($findings === null) {
			return null;
		}

		return self::joinedSentences(findings: $findings);
	}//end summaryOf()

	/**
	 * The findings list of an errors member: the member itself when it is a
	 * list, else its own `errors` list; null when there is no non-empty list.
	 *
	 * @param mixed $errors The errors member.
	 *
	 * @return list<mixed>|null
	 */
	private static function findingsOf(mixed $errors): ?array {
		if (is_array($errors) === false) {
			return null;
		}

		$findings = self::listOf(errors: $errors);
		if (self::isFindingList(findings: $findings) === false) {
			return null;
		}

		return $findings;
	}//end findingsOf()

	/**
	 * The findings of an errors value: the list itself, or its `errors` key.
	 *
	 * @param array<mixed> $errors The errors value.
	 *
	 * @return mixed The candidate findings.
	 */
	private static function listOf(array $errors): mixed {
		if (array_is_list($errors) === true) {
			return $errors;
		}

		return ($errors['errors'] ?? null);
	}//end listOf()

	/**
	 * Whether a value is a non-empty list.
	 *
	 * @param mixed $findings The value.
	 *
	 * @return bool
	 */
	private static function isFindingList(mixed $findings): bool {
		return is_array($findings) === true && $findings !== [] && array_is_list($findings) === true;
	}//end isFindingList()

	/**
	 * The findings joined as "property: message." each, space-separated; null
	 * when one lacks a string property or message.
	 *
	 * @param list<mixed> $findings The findings.
	 *
	 * @return string|null
	 */
	private static function joinedSentences(array $findings): ?string {
		$sentences = [];
		foreach ($findings as $finding) {
			if (is_string($finding['property'] ?? null) === false || is_string($finding['message'] ?? null) === false) {
				return null;
			}

			$sentences[] = $finding['property'] . ': ' . $finding['message'] . '.';
		}

		return implode(' ', $sentences);
	}//end joinedSentences()

	/**
	 * A message built from one of TEMPLATES, translated; the message itself when none matches or the translator fails.
	 *
	 * @param string $message The message as built.
	 *
	 * @return string
	 */
	private function fromTemplateSafely(string $message): string {
		try {
			return $this->fromTemplate(message: $message);
		} catch (Throwable) {
			return $message;
		}
	}//end fromTemplateSafely()

	/**
	 * One message in the caller's language, or the message itself when it is no catalogue key.
	 *
	 * @param string $message The message as thrown.
	 *
	 * @return string
	 */
	private function translated(string $message): string {
		if ($message === '') {
			return $message;
		}

		return ($this->catalogueTranslation(message: $message) ?? $this->fromTemplateSafely(message: $message));
	}//end translated()

	/**
	 * A message without placeholders as the catalogue translates it; null when it holds a placeholder
	 * or the catalogue has no other wording for it, so the templates are tried next.
	 *
	 * @param string $message The message as thrown.
	 *
	 * @return string|null The translation, the message itself when the translator failed, or null.
	 */
	private function catalogueTranslation(string $message): ?string {
		if (str_contains($message, '%') === true) {
			return null;
		}

		try {
			$translated = (string)$this->l10n->t($message);
		} catch (Throwable) {
			// A translator failure never turns a refusal into a server error.
			return $message;
		}

		if ($translated === $message) {
			return null;
		}

		return $translated;
	}//end catalogueTranslation()

	/**
	 * A message built from one of TEMPLATES, translated with the values it carries; else the message itself.
	 *
	 * @param string $message The message as thrown.
	 *
	 * @return string
	 */
	private function fromTemplate(string $message): string {
		foreach (self::TEMPLATES as $template) {
			$values = $this->valuesOf(template: $template, message: $message);
			if ($values !== null) {
				return $this->rendered(template: $template, values: $values);
			}
		}

		return $message;
	}//end fromTemplate()

	/**
	 * A template translated with the values read from a message, located first
	 * when the template names a location.
	 *
	 * @param string       $template The matched template.
	 * @param array<mixed> $values   The values read from the message.
	 *
	 * @return string The translated message.
	 */
	private function rendered(string $template, array $values): string {
		if (in_array($template, self::LOCATED_TEMPLATES, true) === true) {
			$values = $this->locatedValues(template: $template, values: $values, depth: 0);
		}

		return (string)$this->l10n->t($template, $values);
	}//end rendered()

	/**
	 * The values a message carries where the template has its `%s`, or null when it is not built from it.
	 *
	 * @param string $template The template.
	 * @param string $message  The message as thrown.
	 *
	 * @return list<string>|null
	 */
	private function valuesOf(string $template, string $message): ?array {
		$pattern = '/^' . str_replace('%s', '(.+?)', preg_quote($template, '/')) . '$/su';
		if (preg_match($pattern, $message, $values) !== 1) {
			return null;
		}

		return array_slice($values, 1);
	}//end valuesOf()

	/**
	 * The values of a located template with every unquoted one read as a location and translated.
	 *
	 * @param string       $template The template the values were taken from.
	 * @param list<string> $values   The values, in order.
	 * @param int          $depth    How deep in a nested location this is.
	 *
	 * @return list<string>
	 */
	private function locatedValues(string $template, array $values, int $depth): array {
		$parts = explode('%s', $template);
		foreach ($values as $index => $value) {
			$before = substr($parts[$index], -1);
			if ($before !== "'" && $before !== '"') {
				$values[$index] = $this->location(value: $value, depth: $depth);
			}
		}

		return $values;
	}//end locatedValues()

	/**
	 * A location the authorization validator spliced in, translated; anything else (a list of names) as it is.
	 *
	 * @param string $value The value.
	 * @param int    $depth How deep in a nested location this is.
	 *
	 * @return string
	 */
	private function location(string $value, int $depth): string {
		if ($value === 'schema') {
			return (string)$this->l10n->t('schema');
		}

		if ($depth >= 4) {
			return $value;
		}

		foreach (self::LOCATIONS as $location) {
			$values = $this->valuesOf(template: $location, message: $value);
			if ($values !== null) {
				return (string)$this->l10n->t($location, $this->locatedValues(template: $location, values: $values, depth: $depth + 1));
			}
		}

		return $value;
	}//end location()
}//end class
