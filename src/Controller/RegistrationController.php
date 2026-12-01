<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\Model\Registration;
use App\Form\RegistrationType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    /**
     * FR-60: visitors create a customer account. Staff accounts are created by an administrator.
     */
    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserRepository $users,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $entityManager,
        Security $security,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        $registration = new Registration();
        $form = $this->createForm(RegistrationType::class, $registration);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (null !== $users->findOneBy(['email' => mb_strtolower(trim($registration->email))])) {
                $form->get('email')->addError(new FormError('Un compte existe déjà avec cette adresse. Connectez-vous.'));
            } else {
                $user = new User($registration->email, $registration->firstName, $registration->lastName);
                $user->setPassword($hasher->hashPassword($user, $registration->plainPassword));
                $entityManager->persist($user);
                $entityManager->flush();

                $security->login($user, 'form_login', 'main');
                $this->addFlash('success', \sprintf('Bienvenue %s, votre compte est créé.', $user->getFirstName()));

                return $this->redirectToRoute('app_home');
            }
        }

        return $this->render('security/register.html.twig', ['form' => $form], new Response(null, $form->isSubmitted() ? 422 : 200));
    }
}
