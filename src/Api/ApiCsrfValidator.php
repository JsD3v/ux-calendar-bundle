<?php

namespace JeanSebastienChristophe\CalendarBundle\Api;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * CSRF protection for the JSON write endpoints.
 *
 * The API uses a single token, sent in the `X-CSRF-Token` header, rather than
 * the per-form hidden field the Twig UI relies on: a JSON client has no form to
 * read a token from, and one uniform contract beats a different rule per
 * endpoint. The read endpoint hands the current token out under `csrfToken`, so
 * a front-end is self-sufficient.
 *
 * Only relevant when the session cookie is what authenticates the request. An
 * application on a stateless firewall (bearer token in `Authorization`) is not
 * exposed to CSRF and should set `calendar.api.csrf` to false.
 */
class ApiCsrfValidator
{
    public const TOKEN_ID = 'calendar_api';
    public const HEADER = 'X-CSRF-Token';

    public function __construct(
        private readonly ?CsrfTokenManagerInterface $tokenManager = null,
        private readonly bool $enabled = true,
    ) {
        if ($this->enabled && $this->tokenManager === null) {
            throw new \LogicException(
                "calendar.api.csrf is true but no CSRF token manager is available.\n" .
                "Enable it with: framework.csrf_protection: true (composer require symfony/security-csrf)\n" .
                "Or set calendar.api.csrf to false if your API is authenticated by a stateless firewall."
            );
        }
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * The token a client must send back, or null when protection is disabled.
     */
    public function currentToken(): ?string
    {
        if (!$this->enabled || $this->tokenManager === null) {
            return null;
        }

        return $this->tokenManager->getToken(self::TOKEN_ID)->getValue();
    }

    public function isValid(Request $request): bool
    {
        if (!$this->enabled || $this->tokenManager === null) {
            return true;
        }

        return $this->tokenManager->isTokenValid(
            new CsrfToken(self::TOKEN_ID, $request->headers->get(self::HEADER, ''))
        );
    }
}
