<?php

/**
 * The portal side of a written round's answer link (REQ-DKPORT-007): portaliq
 * forwards the member's `answerWrittenRound` action here, server to server.
 *
 * The route is `#[PublicPage]` and `#[NoCSRFRequired]` because the caller is
 * portaliq's backend, not a browser. The verified `X-Portal-Subject` assertion
 * is the only identity source: the Nextcloud account comes from its
 * `nextcloudUser` claim (portaliq's `session.nextcloudUser`, set only for a
 * session signed in with the member's own Nextcloud account), never from the
 * request body.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/written-round-answer-links/specs/portal-contribution/spec.md#requirement-a-member-answers-a-written-round-through-the-portal-req-dkport-007
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\PortalAssertionVerifierInterface;
use OCA\Decidiq\Service\WrittenRoundPortalAnswer;
use OCA\Decidiq\Service\WrittenRoundPortalLink;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Receives a member's written-round answer forwarded by the portal.
 *
 * @spec openspec/changes/written-round-answer-links/specs/portal-contribution/spec.md#requirement-a-member-answers-a-written-round-through-the-portal-req-dkport-007
 */
class WrittenRoundPortalController extends Controller {

	/**
	 * The assertion claim portaliq fills from `session.nextcloudUser`.
	 *
	 * @var string
	 */
	public const NEXTCLOUD_USER_CLAIM = 'nextcloudUser';

	/**
	 * Brute-force throttler action for refused calls.
	 *
	 * @var string
	 */
	private const THROTTLE_ACTION = 'decidiq_written_round_portal';

	/**
	 * Constructor.
	 *
	 * @param IRequest                         $request  The request.
	 * @param PortalAssertionVerifierInterface $verifier Verifies portaliq's assertion.
	 * @param WrittenRoundPortalAnswer         $answers  Checks the token against the account and stores the answer.
	 * @param IThrottler                       $throttler Counts refused calls.
	 * @param LoggerInterface                  $logger   The logger.
	 *
	 * @psalm-suppress PossiblyUnusedMethod Instantiated via Nextcloud dependency injection.
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifierInterface $verifier,
		private readonly WrittenRoundPortalAnswer $answers,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `answerWrittenRound`: store the signed-in member's answer through their own link.
	 *
	 * @return JSONResponse 200 with the stored vote and round; 401 without a valid assertion,
	 *                      403 when the link is not this account's, 400 without a round, token or answer.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/portal-contribution/spec.md#requirement-a-member-answers-a-written-round-through-the-portal-req-dkport-007
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function answer(): JSONResponse {
		$link = $this->linkOrRefusal();
		if ($link instanceof JSONResponse) {
			return $link;
		}

		$value = $this->text(name: 'value');
		if ($value === '') {
			return new JSONResponse(['error' => 'invalid_request'], Http::STATUS_BAD_REQUEST);
		}

		return $this->answerWith(link: $link, value: $value);
	}//end answer()

	/**
	 * `readWrittenRound`: the decision the signed-in member's link is for, before they answer.
	 *
	 * @return JSONResponse 200 with the projection (no other member's answer); 401 without a valid assertion,
	 *                      403 when the link is not this account's, 400 without a round or token.
	 *
	 * @spec openspec/changes/written-round-answer-links/specs/portal-contribution/spec.md#requirement-a-member-answers-a-written-round-through-the-portal-req-dkport-007
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function read(): JSONResponse {
		$link = $this->linkOrRefusal();
		if ($link instanceof JSONResponse) {
			return $link;
		}

		try {
			return new JSONResponse($this->answers->read(link: $link));
		} catch (AccessDeniedException $e) {
			$this->registerRefused();
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}//end read()

	/**
	 * The followed link bound to the asserted account, or the refusal to answer with.
	 *
	 * @return WrittenRoundPortalLink|JSONResponse The link; 401 without a valid assertion, 400 without a round or token.
	 */
	private function linkOrRefusal(): WrittenRoundPortalLink|JSONResponse {
		$claims = $this->verifier->verify($this->request->getHeader(PortalAssertionVerifierInterface::HEADER));
		if ($claims === null) {
			$this->registerRefused();
			return new JSONResponse(['error' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$link = $this->linkOf(claims: $claims);
		if ($link === null) {
			return new JSONResponse(['error' => 'invalid_request'], Http::STATUS_BAD_REQUEST);
		}

		return $link;
	}//end linkOrRefusal()

	/**
	 * Store the answer, or refuse with 403 when the link is not valid for the signed-in account.
	 *
	 * @param WrittenRoundPortalLink $link  The followed link and the asserted account.
	 * @param string                 $value The answer.
	 *
	 * @return JSONResponse 200 or 403.
	 */
	private function answerWith(WrittenRoundPortalLink $link, string $value): JSONResponse {
		try {
			return new JSONResponse($this->answers->answer(link: $link, value: $value));
		} catch (AccessDeniedException $e) {
			$this->registerRefused();
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}
	}//end answerWith()

	/**
	 * The link the member followed, bound to the account the assertion names; null without a round or token.
	 *
	 * @param array<string, mixed> $claims The verified claims.
	 *
	 * @return WrittenRoundPortalLink|null
	 */
	private function linkOf(array $claims): ?WrittenRoundPortalLink {
		$roundId = $this->text(name: 'roundId');
		$token   = $this->text(name: 'token');
		if ($roundId === '' || $token === '') {
			return null;
		}

		$account = ($claims[self::NEXTCLOUD_USER_CLAIM] ?? null);
		if (is_string($account) === false || trim($account) === '') {
			$account = null;
		}

		return new WrittenRoundPortalLink(roundId: $roundId, token: $token, nextcloudUserId: $account);
	}//end linkOf()

	/**
	 * A trimmed string parameter, or '' when absent or not a string.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string
	 */
	private function text(string $name): string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()

	/**
	 * Count a refused call with the brute-force throttler.
	 *
	 * @return void
	 */
	private function registerRefused(): void {
		try {
			$this->throttler->registerAttempt(action: self::THROTTLE_ACTION, ip: $this->request->getRemoteAddress());
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: registerAttempt failed: ' . $e->getMessage());
		}
	}//end registerRefused()
}//end class
