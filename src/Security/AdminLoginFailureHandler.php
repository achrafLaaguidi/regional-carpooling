<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\{RedirectResponse, Request, Response};
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\{AuthenticationException, BadCredentialsException};
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

final class AdminLoginFailureHandler implements AuthenticationFailureHandlerInterface
{
    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $request->getSession()->set(SecurityRequestAttributes::AUTHENTICATION_ERROR, new BadCredentialsException());

        return new RedirectResponse($this->urls->generate('admin_login'));
    }
}
