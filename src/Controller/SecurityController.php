<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

class SecurityController extends AbstractController
{
    #[Route('/api/login', name: 'api_login_check', methods: ['POST'])]
    public function login(): JsonResponse
    {
        // Ce code ne sera JAMAIS exécuté !
        // Le pare-feu "json_login" de ton security.yaml va intercepter la requête
        // juste avant qu'elle n'arrive ici pour générer le token JWT.
        // On crée cette méthode uniquement pour que le routeur de Symfony sache que l'URL existe.
        return $this->json(['message' => 'Si tu vois ça, le pare-feu n\'a pas intercepté la route.']);
    }
}