<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\ServiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/users')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class UserController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        #[Autowire('%kernel.project_dir%/public/uploads/avatars')]
        private readonly string $avatarDirectory,
    ) {}

    #[Route('/me', name: 'api_user_me_get', methods: ['GET'])]
    public function me(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['message' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        return $this->json($user, Response::HTTP_OK, [], ['groups' => 'user:read']);
    }

    #[Route('/me', name: 'api_user_me_put', methods: ['PUT'])]
    public function updateMe(Request $request): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['message' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        $this->serializer->deserialize(
            $request->getContent(),
            $user::class,
            'json',
            [
                AbstractNormalizer::OBJECT_TO_POPULATE => $user,
                'groups' => ['user:write']
            ]
        );

        $errors = $this->validator->validate($user);

        if (count($errors) > 0) {
            return $this->json(['errors' => (string) $errors], Response::HTTP_BAD_REQUEST);
        }

        $this->entityManager->flush();

        return $this->json($user, Response::HTTP_OK, [], ['groups' => 'user:read']);
    }

    #[Route('/me', name: 'api_user_me_delete', methods: ['DELETE'])]
    public function deleteMe(): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['message' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        $user->setEmail('deleted_' . bin2hex(random_bytes(8)) . '@anonyme.local');
        $user->setFirstname('Utilisateur');
        $user->setLastname('Supprimé');
        $user->setPhoneNumber('');
        $user->setProfilePicture('/uploads/avatars/default.png');
        $user->setPassword(bin2hex(random_bytes(32)));
        $user->setRoles([]);
        $user->setBadges([]);

        $this->entityManager->flush();

        return $this->json(['message' => 'Compte anonymisé avec succès.'], Response::HTTP_OK);
    }

    #[Route('/me/avatar', name: 'api_user_me_avatar', methods: ['POST'])]
    public function uploadAvatar(Request $request): JsonResponse
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return $this->json(['message' => 'Unauthorized'], Response::HTTP_UNAUTHORIZED);
        }

        $file = $request->files->get('avatar');

        if (!$file instanceof UploadedFile) {
            return $this->json(['message' => 'Fichier manquant ou invalide.'], Response::HTTP_BAD_REQUEST);
        }

        $violations = $this->validator->validate($file, [
            new Assert\Image([
                'maxSize' => '2M',
                'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp'],
            ])
        ]);

        if (count($violations) > 0) {
            return $this->json(['errors' => (string) $violations], Response::HTTP_BAD_REQUEST);
        }

        $newFilename = bin2hex(random_bytes(8)) . '-' . uniqid() . '.' . $file->guessExtension();

        $file->move($this->avatarDirectory, $newFilename);

        $user->setProfilePicture('/uploads/avatars/' . $newFilename);
        $this->entityManager->flush();

        return $this->json($user, Response::HTTP_OK, [], ['groups' => 'user:read']);
    }

    #[Route('/me/kanban', name: 'api_user_kanban', methods: ['GET'])]
    public function kanban(ServiceRepository $serviceRepository): JsonResponse
    {
        $user = $this->getUser();

        $services = $serviceRepository->findForKanban($user);

        return $this->json($services, Response::HTTP_OK, [], [
            'groups' => 'service:read'
        ]);
    }
}