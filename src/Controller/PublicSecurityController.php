<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\RegistrationType;
use App\Service\AccountRegistrar;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class PublicSecurityController extends AbstractController
{
    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    #[Cache(noStore: true)]
    public function register(
        Request $request,
        AccountRegistrar $registrar,
        #[Autowire(service: 'limiter.public_registration')] RateLimiterFactory $attempts,
    ): Response {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_account');
        }

        $form = $this->createForm(RegistrationType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $limit = $attempts->create($request->getClientIp() ?? 'unknown')->consume();
            if (!$limit->isAccepted()) {
                return $this->render('security/register.html.twig', ['form' => $form, 'limited' => true], new Response(
                    status: Response::HTTP_TOO_MANY_REQUESTS,
                    headers: ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())],
                ));
            }

            $data = $form->getData();
            try {
                $registrar->register($data['firstName'], $data['lastName'], $data['email'], $data['password']);
            } catch (UniqueConstraintViolationException) {
                // Same response for a duplicate, including when the unique insert loses a race.
            }
            $this->addFlash('notice', 'Si le compte a été créé, vous pouvez vous connecter.');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/register.html.twig', ['form' => $form]);
    }

    #[Route('/connexion', name: 'app_login', methods: ['GET', 'POST'])]
    #[Cache(noStore: true)]
    public function login(AuthenticationUtils $authentication): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_account');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authentication->getLastUsername(),
            'failed' => $authentication->getLastAuthenticationError() !== null,
        ]);
    }

    #[Route('/deconnexion', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Symfony Security intercepts this route.');
    }
}
