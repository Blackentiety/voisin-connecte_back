<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Service;
use App\Entity\Category;
use App\Repository\ServiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[Route('/api/services')]
class ServiceController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        private readonly ServiceRepository $serviceRepository,
        #[Autowire('%kernel.project_dir%/public/uploads/services')]
        private readonly string $serviceImageDirectory,
    ) {}

    #[Route('', name: 'api_service_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $categoryId = $request->query->get('category');
        $status = $request->query->get('status');
        $myServices = $request->query->get('my');

        // Si ?my=true, retourner seulement les services de l'utilisateur connecté
        if ($myServices === 'true') {
            $user = $this->getUser();
            if (!$user) {
                return $this->json(['message' => 'Authentification requise'], Response::HTTP_UNAUTHORIZED);
            }
            $services = $this->serviceRepository->findBy(['author' => $user], ['createdAt' => 'DESC']);
            return $this->json($services, Response::HTTP_OK, [], ['groups' => 'service:read']);
        }

        $criteria = [];
        if ($categoryId !== null && $categoryId !== '') {
            $criteria['category'] = $categoryId;
        }
        if ($status !== null && $status !== '') {
            $criteria['status'] = strtoupper($status);
        }

        $services = empty($criteria)
            ? $this->serviceRepository->findAll()
            : $this->serviceRepository->findBy($criteria, ['createdAt' => 'DESC']);

        return $this->json($services, Response::HTTP_OK, [], ['groups' => 'service:read']);
    }

    #[Route('/{id}', name: 'api_service_show', methods: ['GET'])]
    public function show(Service $service): JsonResponse
    {
        return $this->json($service, Response::HTTP_OK, [], ['groups' => 'service:read']);
    }

    #[Route('', name: 'api_service_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->getUser();
        $data = json_decode($request->getContent(), true);

        $service = $this->serializer->deserialize($request->getContent(), Service::class, 'json', [
            'groups' => 'service:write'
        ]);

        if (isset($data['category'])) {
            // On cherche l'objet Category complet en BDD via l'ID reçu
            $category = $this->entityManager->getRepository(Category::class)->find($data['category']);

            if (!$category) {
                return $this->json(['message' => 'La catégorie ID ' . $data['category'] . ' n\'existe pas.'], Response::HTTP_BAD_REQUEST);
            }

            $service->setCategory($category);
        }

        $service->setAuthor($user);

        $errors = $this->validator->validate($service);
        if (count($errors) > 0) return $this->json($errors, Response::HTTP_BAD_REQUEST);

        $this->entityManager->persist($service);
        $this->entityManager->flush();

        return $this->json($service, Response::HTTP_CREATED, [], ['groups' => 'service:read']);
    }

    #[Route('/{id}/image', name: 'api_service_image', methods: ['POST'])]
    public function uploadImage(Service $service, Request $request): JsonResponse
    {
        if ($service->getAuthor() !== $this->getUser()) {
            return $this->json(['message' => 'Forbidden'], Response::HTTP_FORBIDDEN);
        }

        $file = $request->files->get('image');
        if (!$file instanceof UploadedFile) {
            return $this->json(['message' => 'Image missing'], Response::HTTP_BAD_REQUEST);
        }

        $violations = $this->validator->validate($file, [
            new Assert\Image(['maxSize' => '2M', 'mimeTypes' => ['image/jpeg', 'image/png']])
        ]);

        if (count($violations) > 0) return $this->json($violations, Response::HTTP_BAD_REQUEST);

        $newFilename = bin2hex(random_bytes(8)) . '-' . uniqid() . '.' . $file->guessExtension();
        $file->move($this->serviceImageDirectory, $newFilename);

        $service->setImage('/uploads/services/' . $newFilename);
        $this->entityManager->flush();

        return $this->json($service, Response::HTTP_OK, [], ['groups' => 'service:read']);
    }

    #[Route('/{id}', name: 'api_service_update', methods: ['PUT'])]
    public function update(Service $service, Request $request): JsonResponse
    {
        if ($service->getAuthor() !== $this->getUser()) {
            return $this->json(['message' => 'Interdit : Vous n\'êtes pas l\'auteur'], Response::HTTP_FORBIDDEN);
        }

        $this->serializer->deserialize(
            $request->getContent(),
            Service::class,
            'json',
            [
                'object_to_populate' => $service,
                'groups' => ['service:write']
            ]
        );

        $data = json_decode($request->getContent(), true);
        if (isset($data['category'])) {
            $category = $this->entityManager->getRepository(Category::class)->find($data['category']);
            if ($category) {
                $service->setCategory($category);
            }
        }

        $errors = $this->validator->validate($service);
        if (count($errors) > 0) return $this->json($errors, Response::HTTP_BAD_REQUEST);

        $this->entityManager->flush();

        return $this->json($service, Response::HTTP_OK, [], ['groups' => 'service:read']);
    }

    #[Route('/{id}', name: 'api_service_delete', methods: ['DELETE'])]
    public function delete(Service $service): JsonResponse
    {
        if ($service->getAuthor() !== $this->getUser()) {
            return $this->json(['message' => 'Interdit : Vous n\'êtes pas l\'auteur'], Response::HTTP_FORBIDDEN);
        }

        $this->entityManager->remove($service);
        $this->entityManager->flush();

        return $this->json(['message' => 'Annonce supprimée avec succès.'], Response::HTTP_OK);
    }

    #[Route('/{id}/complete', name: 'api_service_complete', methods: ['PATCH'])]
    public function complete(Service $service): JsonResponse
    {
        if ($service->getAuthor() !== $this->getUser()) {
            return $this->json(['message' => 'Interdit : Vous n\'êtes pas l\'auteur'], Response::HTTP_FORBIDDEN);
        }

        if ($service->getStatus() !== 'IN_PROGRESS') {
            return $this->json(['message' => 'Le service doit être en cours pour être terminé'], Response::HTTP_BAD_REQUEST);
        }

        $service->setStatus('COMPLETED');

        $this->entityManager->flush();

        return $this->json($service, Response::HTTP_OK, [], ['groups' => 'service:read']);
    }

    #[Route('/{id}/archive', name: 'api_service_archive', methods: ['PATCH'])]
    public function archive(Service $service): JsonResponse
    {
        if ($service->getAuthor() !== $this->getUser()) {
            return $this->json(['message' => 'Interdit : Vous n\'êtes pas l\'auteur'], Response::HTTP_FORBIDDEN);
        }

        if ($service->getStatus() !== 'COMPLETED') {
            return $this->json(['message' => 'Le service doit être terminé pour être archivé'], Response::HTTP_BAD_REQUEST);
        }

        $service->setStatus('DONE');

        $this->entityManager->flush();

        return $this->json($service, Response::HTTP_OK, [], ['groups' => 'service:read']);
    }

    #[Route('/{id}/proposals', name: 'api_service_create_proposal', methods: ['POST'])]
    public function createProposal(Service $service, Request $request): JsonResponse
    {
        $user = $this->getUser();

        if (!$user) {
            return $this->json(['message' => 'Authentification requise'], Response::HTTP_UNAUTHORIZED);
        }

        if ($service->getStatus() !== 'PENDING') {
            return $this->json(['message' => 'Ce service n\'accepte plus de propositions'], Response::HTTP_BAD_REQUEST);
        }

        if ($service->getAuthor() === $user) {
            return $this->json(['message' => 'Vous ne pouvez pas postuler sur votre propre service'], Response::HTTP_FORBIDDEN);
        }

        $proposal = $this->serializer->deserialize($request->getContent(), \App\Entity\Proposal::class, 'json', [
            'groups' => 'proposal:write'
        ]);

        $proposal->setApplicant($user);
        $proposal->setService($service);

        $errors = $this->validator->validate($proposal);
        if (count($errors) > 0) {
            return $this->json($errors, Response::HTTP_BAD_REQUEST);
        }

        $this->entityManager->persist($proposal);
        $this->entityManager->flush();

        return $this->json($proposal, Response::HTTP_CREATED, [], ['groups' => 'proposal:read']);
    }
}
