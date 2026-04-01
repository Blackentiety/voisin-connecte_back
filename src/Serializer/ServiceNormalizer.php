<?php

declare(strict_types=1);

namespace App\Serializer;

use App\Entity\Service;
use App\Entity\User;
use App\Repository\ProposalRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class ServiceNormalizer implements NormalizerInterface
{
    public function __construct(
        #[Autowire(service: 'serializer.normalizer.object')]
        private NormalizerInterface $normalizer,
        private Security $security,
        private ProposalRepository $proposalRepository
    ) {}

    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = $this->normalizer->normalize($object, $format, $context);

        if ($object instanceof Service && isset($data['author'])) {
            $currentUser = $this->security->getUser();
            $showPhone = false;

            if ($currentUser instanceof User) {
                if ($object->getAuthor() === $currentUser) {
                    $showPhone = true;
                }

                if ($object->getStatus() === 'IN_PROGRESS') {
                    $acceptedProposal = $this->proposalRepository->findOneBy([
                        'service' => $object,
                        'is_accepted' => true,
                        'applicant' => $currentUser
                    ]);

                    if ($acceptedProposal) {
                        $showPhone = true;
                    }
                }
            }

            if (!$showPhone) {
                unset($data['author']['phone_number']);
            }
        }

        return $data;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Service && !isset($context['service_normalizer_already_called']);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [Service::class => false];
    }
}