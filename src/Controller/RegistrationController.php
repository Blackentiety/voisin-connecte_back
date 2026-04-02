<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $entityManager,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        #[Autowire('%kernel.project_dir%/public/uploads/avatars')]
        private readonly string $avatarDirectory,
    ) {}

    #[Route('/api/register', name: 'api_register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        $isMultipart = str_contains((string) $request->headers->get('Content-Type'), 'multipart/form-data');

        if ($isMultipart) {
            $data = $request->request->all();
            $user = $this->serializer->denormalize($data, User::class, 'array');
        } else {
            $user = $this->serializer->deserialize($request->getContent(), User::class, 'json');
        }

        if (!$user instanceof User) {
            return $this->json(['message' => 'Données invalides.'], Response::HTTP_BAD_REQUEST);
        }

        if (!$user->getProfilePicture()) {
            $user->setProfilePicture('/uploads/avatars/default.png');
        }

        if ($isMultipart) {
            $avatar = $request->files->get('avatar');
            if (!$avatar instanceof UploadedFile) {
                return $this->json([
                    'message' => 'La photo de profil est obligatoire.'
                ], Response::HTTP_BAD_REQUEST);
            }

            $violations = $this->validator->validate($avatar, [
                new Assert\Image([
                    'maxSize' => '2M',
                    'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp'],
                ])
            ]);

            if (count($violations) > 0) {
                return $this->json([
                    'message' => 'Image de profil invalide.',
                    'errors' => (string) $violations
                ], Response::HTTP_BAD_REQUEST);
            }

            $newFilename = bin2hex(random_bytes(8)) . '-' . uniqid() . '.' . $avatar->guessExtension();
            $avatar->move($this->avatarDirectory, $newFilename);
            $user->setProfilePicture('/uploads/avatars/' . $newFilename);
        }

        if (empty($user->getRoles())) {
            $user->setRoles(['ROLE_USER']);
        }

        $errors = $this->validator->validate($user);
        if (count($errors) > 0) {
            return $this->json([
                'message' => 'Erreur de validation des données.',
                'errors' => (string) $errors //
            ], Response::HTTP_BAD_REQUEST);
        }

        $hashedPassword = $this->passwordHasher->hashPassword($user, $user->getPassword());
        $user->setPassword($hashedPassword);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $this->json([
            'message' => 'Voisin inscrit avec succès !',
            'user_email' => $user->getEmail()
        ], Response::HTTP_CREATED);
    }
}
