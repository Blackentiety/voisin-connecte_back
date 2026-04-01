<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Proposal;
use App\Entity\Service;
use App\Repository\ServiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/api/proposals')]
class ProposalController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        private readonly ServiceRepository $serviceRepository
    ) {}

    #[Route('', name: 'api_proposal_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->getUser();
        $data = json_decode($request->getContent(), true);

        if (!isset($data['service_id'])) {
            return $this->json(['message' => 'Service ID manquant'], Response::HTTP_BAD_REQUEST);
        }

        $service = $this->serviceRepository->find($data['service_id']);

        if (!$service) {
            return $this->json(['message' => 'Service introuvable'], Response::HTTP_NOT_FOUND);
        }

        if ($service->getStatus() !== 'PENDING') {
            return $this->json(['message' => 'Ce service n\'accepte plus de propositions'], Response::HTTP_BAD_REQUEST);
        }

        if ($service->getAuthor() === $user) {
            return $this->json(['message' => 'Action interdite sur votre propre service'], Response::HTTP_FORBIDDEN);
        }

        $proposal = $this->serializer->deserialize($request->getContent(), Proposal::class, 'json', [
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

    #[Route('/{id}/accept', name: 'api_proposal_accept', methods: ['PATCH'])]
    public function accept(Proposal $proposal): JsonResponse
    {
        $user = $this->getUser();
        $service = $proposal->getService();

        if ($service->getAuthor() !== $user) {
            return $this->json(['message' => 'Interdit : Vous n\'êtes pas l\'auteur de cette annonce'], Response::HTTP_FORBIDDEN);
        }

        if ($service->getStatus() !== 'PENDING') {
            return $this->json(['message' => 'Ce service a déjà un intervenant'], Response::HTTP_BAD_REQUEST);
        }

        $proposal->setIsAccepted(true);
        $service->setStatus('IN_PROGRESS');

        $this->entityManager->flush();

        return $this->json($proposal, Response::HTTP_OK, [], ['groups' => 'proposal:read']);
    }

    #[Route('/{id}', name: 'api_proposal_delete', methods: ['DELETE'])]
    public function delete(Proposal $proposal): JsonResponse
    {
        $user = $this->getUser();
        $service = $proposal->getService();

        $isApplicant = $user === $proposal->getApplicant();
        $isAuthor = $user === $service->getAuthor();

        if (!$isApplicant && !$isAuthor) {
            return $this->json(['message' => 'Action interdite'], Response::HTTP_FORBIDDEN);
        }

        if ($proposal->isAccepted()) {
            $service->setStatus('PENDING');
        }

        $this->entityManager->remove($proposal);
        $this->entityManager->flush();

        return $this->json(['message' => 'Proposition supprimée avec succès.'], Response::HTTP_OK);
    }
}
